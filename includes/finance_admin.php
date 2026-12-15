<?php
/**
 * Admin-only finance transaction correction & removal helpers.
 * Every edit or removal requires non-empty remarks, recalculates all account
 * balances from finance_ledger_entry, and writes a full before/after entry to finance_audit_log.
 *
 * Ledger policy:
 * - Corrections (admin update) are append-only: reverse original posts, then post replacements.
 * - Hard DELETE of ledger rows is an audited emergency override (admin delete / integrity orphans).
 */

/**
 * Active (not-yet-reversed) primary ledger rows for a document reference.
 *
 * @return list<array<string,mixed>>
 */
function finance_admin_active_ledger_rows(mysqli $conn, string $refType, int $refId): array
{
    $rows = [];
    $stmt = $conn->prepare(
        "SELECT e.*
         FROM finance_ledger_entry e
         WHERE e.ref_type = ?
           AND e.ref_id = ?
           AND e.entry_type <> 'reversal'
           AND NOT EXISTS (
             SELECT 1 FROM finance_ledger_entry r WHERE r.reverses_entry_id = e.id
           )
         ORDER BY e.id ASC"
    );
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('si', $refType, $refId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/**
 * Post the opposite of one ledger row as entry_type=reversal. Returns new entry id or 0.
 */
function finance_admin_reverse_ledger_row(mysqli $conn, array $row, string $entryDate, string $description): int
{
    $opp = ((string) ($row['direction'] ?? '')) === 'in' ? 'out' : 'in';
    $account = (string) ($row['account_code'] ?? '');
    $amount = round((float) ($row['amount'] ?? 0), 2);
    $refType = (string) ($row['ref_type'] ?? '');
    $refId = (int) ($row['ref_id'] ?? 0);
    $revId = (int) ($row['id'] ?? 0);
    if ($account === '' || $amount <= 0 || $refId <= 0 || $revId <= 0) {
        return 0;
    }
    return finance_ledger_post(
        $conn,
        $account,
        $opp,
        $amount,
        'reversal',
        $description,
        $entryDate,
        $refType !== '' ? $refType : null,
        $refId,
        $revId
    );
}

/**
 * Reverse all still-active primary ledger posts for a document. Returns false on failure.
 */
function finance_admin_reverse_active_ledger(
    mysqli $conn,
    string $refType,
    int $refId,
    string $entryDate,
    string $description
): bool {
    foreach (finance_admin_active_ledger_rows($conn, $refType, $refId) as $row) {
        if (finance_admin_reverse_ledger_row($conn, $row, $entryDate, $description) <= 0) {
            return false;
        }
    }
    return true;
}

/**
 * Recompute balance_after on every finance_ledger_entry and sync finance_account.current_balance
 * for all four district finance accounts.
 */
function finance_recalculate_all_accounts(mysqli $conn): void
{
    $accounts = [];
    $res = @$conn->query('SELECT code FROM finance_account WHERE is_active = 1');
    while ($res && ($row = $res->fetch_assoc())) {
        $accounts[] = (string) $row['code'];
    }
    if ($res) {
        $res->free();
    }
    if ($accounts === []) {
        $accounts = ['cash_on_hand', 'bank', 'due_to_nhq', 'due_to_creditors'];
    }
    foreach ($accounts as $code) {
        $stmt = $conn->prepare(
            'SELECT id, direction, amount FROM finance_ledger_entry WHERE account_code = ? ORDER BY entry_date ASC, id ASC'
        );
        if (!$stmt) {
            continue;
        }
        $stmt->bind_param('s', $code);
        $stmt->execute();
        $res = $stmt->get_result();
        $running = 0.0;
        $updEntry = $conn->prepare('UPDATE finance_ledger_entry SET balance_after = ? WHERE id = ?');
        while ($res && ($row = $res->fetch_assoc())) {
            $amt = round((float) $row['amount'], 2);
            $running = ($row['direction'] === 'in')
                ? round($running + $amt, 2)
                : round($running - $amt, 2);
            if ($updEntry) {
                $eid = (int) $row['id'];
                $updEntry->bind_param('di', $running, $eid);
                $updEntry->execute();
            }
        }
        if ($updEntry) {
            $updEntry->close();
        }
        $stmt->close();

        $updAcc = $conn->prepare('UPDATE finance_account SET current_balance = ? WHERE code = ?');
        if ($updAcc) {
            $updAcc->bind_param('ds', $running, $code);
            $updAcc->execute();
            $updAcc->close();
        }
    }
}

/**
 * Admin edit of an invoice (date, payer_name, notes, and amount for non-census single-line invoices).
 */
function finance_admin_update_invoice(mysqli $conn, int $id, array $data, string $remarks): array
{
    ensure_finance_schema($conn);
    $remarks = trim($remarks);
    if ($remarks === '') {
        return ['ok' => false, 'error' => 'Remarks / reason is required for every correction.'];
    }
    $stmt = $conn->prepare('SELECT * FROM finance_invoice WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not load invoice.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $inv = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$inv) {
        return ['ok' => false, 'error' => 'Invoice not found.'];
    }

    $newDate = trim((string) ($data['invoice_date'] ?? $inv['invoice_date']));
    if (!valid_date($newDate)) {
        return ['ok' => false, 'error' => 'Invalid invoice date.'];
    }
    $newPayer = substr(trim((string) ($data['payer_name'] ?? $inv['payer_name'])), 0, 200);
    if ($newPayer === '') {
        return ['ok' => false, 'error' => 'Payer name is required.'];
    }
    $newNotes = substr(trim((string) ($data['notes'] ?? ($inv['notes'] ?? ''))), 0, 255);
    $newFy = finance_fy_label_for_date($conn, $newDate);
    finance_ensure_fy($conn, $newFy);

    // Check if invoice has any census lines
    $hasCensus = false;
    $lineCount = 0;
    $ls = $conn->prepare('SELECT line_type FROM finance_invoice_line WHERE invoice_id = ?');
    if ($ls) {
        $ls->bind_param('i', $id);
        $ls->execute();
        $lr = $ls->get_result();
        while ($lr && ($lrow = $lr->fetch_assoc())) {
            $lineCount++;
            if (in_array((string) $lrow['line_type'], ['census_scout', 'census_leader', 'census_recruit'], true)) {
                $hasCensus = true;
            }
        }
        $ls->close();
    }

    $oldAmt = round((float) $inv['total'], 2);
    $newAmt = $oldAmt;
    $canChangeAmt = !$hasCensus && $lineCount <= 1;
    if ($canChangeAmt && isset($data['total_amount']) && trim((string) $data['total_amount']) !== '') {
        $parsedAmt = round((float) $data['total_amount'], 2);
        if ($parsedAmt <= 0) {
            return ['ok' => false, 'error' => 'Amount must be greater than zero.'];
        }
        $newAmt = $parsedAmt;
    }

    $conn->begin_transaction();
    try {
        $u = $conn->prepare('UPDATE finance_invoice SET invoice_date=?, fy_label=?, payer_name=?, subtotal=?, total=?, notes=? WHERE id=?');
        $u->bind_param('sssddsi', $newDate, $newFy, $newPayer, $newAmt, $newAmt, $newNotes, $id);
        $u->execute();
        $u->close();

        if ($canChangeAmt && abs($newAmt - $oldAmt) >= 0.005) {
            $ul = $conn->prepare('UPDATE finance_invoice_line SET unit_amount=?, line_total=? WHERE invoice_id=?');
            $ul->bind_param('ddi', $newAmt, $newAmt, $id);
            $ul->execute();
            $ul->close();
        }

        if ($hasCensus && $newDate !== (string) $inv['invoice_date']) {
            $u1 = $conn->prepare('UPDATE scout_census_payment SET paid_date=? WHERE invoice_id=?');
            if ($u1) { $u1->bind_param('si', $newDate, $id); $u1->execute(); $u1->close(); }
            $u2 = $conn->prepare('UPDATE leader_census_payment SET paid_date=? WHERE invoice_id=?');
            if ($u2) { $u2->bind_param('si', $newDate, $id); $u2->execute(); $u2->close(); }
            if (table_exists($conn, 'census_recruit_payment')) {
                $u3 = $conn->prepare('UPDATE census_recruit_payment SET paid_date=? WHERE invoice_id=?');
                if ($u3) { $u3->bind_param('si', $newDate, $id); $u3->execute(); $u3->close(); }
            }
        }

        // Append-only ledger correction: reverse active posts, then re-post (skip void invoices).
        if ((string) ($inv['status'] ?? '') === 'issued') {
            $censusTotal = 0.0;
            $ls2 = $conn->prepare('SELECT line_type, line_total FROM finance_invoice_line WHERE invoice_id = ?');
            if ($ls2) {
                $ls2->bind_param('i', $id);
                $ls2->execute();
                $lr2 = $ls2->get_result();
                while ($lr2 && ($ln = $lr2->fetch_assoc())) {
                    if (in_array((string) $ln['line_type'], ['census_scout', 'census_leader', 'census_recruit'], true)) {
                        $censusTotal += round((float) $ln['line_total'], 2);
                    }
                }
                $ls2->close();
            }
            $censusTotal = round($censusTotal, 2);
            $invNo = (string) $inv['invoice_no'];
            if (!finance_admin_reverse_active_ledger(
                $conn,
                'invoice',
                $id,
                $newDate,
                'Admin correction reverse invoice ' . $invNo
            )) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not reverse existing invoice ledger posts.'];
            }
            if ($newAmt > 0.009) {
                $cashId = finance_ledger_post(
                    $conn,
                    'cash_on_hand',
                    'in',
                    $newAmt,
                    'invoice_receipt',
                    'Invoice ' . $invNo,
                    $newDate,
                    'invoice',
                    $id
                );
                if ($cashId <= 0) {
                    $conn->rollback();
                    return ['ok' => false, 'error' => 'Could not re-post cash receipt.'];
                }
            }
            if ($censusTotal > 0.009) {
                $nhqId = finance_ledger_post(
                    $conn,
                    'due_to_nhq',
                    'in',
                    $censusTotal,
                    'invoice_receipt',
                    'Census due NHQ ' . $invNo,
                    $newDate,
                    'invoice',
                    $id
                );
                if ($nhqId <= 0) {
                    $conn->rollback();
                    return ['ok' => false, 'error' => 'Could not re-post Due to NHQ.'];
                }
            }
        }

        finance_recalculate_all_accounts($conn);
        finance_audit($conn, 'admin.invoice_edit', 'invoice', $id, [
            'invoice_no' => $inv['invoice_no'],
            'remarks' => $remarks,
            'before' => [
                'invoice_date' => $inv['invoice_date'],
                'payer_name' => $inv['payer_name'],
                'total_amount' => $oldAmt,
                'notes' => $inv['notes'] ?? '',
            ],
            'after' => [
                'invoice_date' => $newDate,
                'payer_name' => $newPayer,
                'total_amount' => $newAmt,
                'notes' => $newNotes,
            ],
        ]);
        $conn->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not update invoice: ' . $e->getMessage()];
    }
}

/**
 * Admin hard-delete of an invoice (audited emergency override).
 * Prefer finance_void_invoice() for normal corrections so the number is retained.
 */
function finance_admin_delete_invoice(mysqli $conn, int $id, string $remarks): array
{
    ensure_finance_schema($conn);
    $remarks = trim($remarks);
    if ($remarks === '') {
        return ['ok' => false, 'error' => 'Remarks / reason is required to remove a transaction.'];
    }
    $stmt = $conn->prepare('SELECT * FROM finance_invoice WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not load invoice.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $inv = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$inv) {
        return ['ok' => false, 'error' => 'Invoice not found.'];
    }

    $conn->begin_transaction();
    try {
        foreach ([
            "DELETE FROM finance_ledger_entry WHERE ref_type='invoice' AND ref_id=?",
            'DELETE FROM scout_census_payment WHERE invoice_id=?',
            'DELETE FROM leader_census_payment WHERE invoice_id=?',
            'DELETE FROM finance_invoice_line WHERE invoice_id=?',
            'DELETE FROM finance_invoice WHERE id=?',
        ] as $sql) {
            $d = $conn->prepare($sql);
            if ($d) {
                $d->bind_param('i', $id);
                $d->execute();
                $d->close();
            }
        }
        finance_recalculate_all_accounts($conn);
        finance_audit($conn, 'admin.invoice_delete', 'invoice', $id, [
            'remarks' => $remarks,
            'hard_delete_override' => true,
            'deleted' => [
                'invoice_no' => $inv['invoice_no'],
                'invoice_date' => $inv['invoice_date'],
                'payer_name' => $inv['payer_name'],
                'total_amount' => (float) $inv['total'],
                'status' => $inv['status'],
            ],
        ]);
        $conn->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not remove invoice: ' . $e->getMessage()];
    }
}

/**
 * Admin edit of a staff credit note.
 */
function finance_admin_update_credit_note(mysqli $conn, int $id, array $data, string $remarks): array
{
    ensure_finance_schema($conn);
    $remarks = trim($remarks);
    if ($remarks === '') {
        return ['ok' => false, 'error' => 'Remarks / reason is required for every correction.'];
    }
    $stmt = $conn->prepare('SELECT * FROM finance_credit_note WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not load credit note.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $cn = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$cn) {
        return ['ok' => false, 'error' => 'Credit note not found.'];
    }

    $newDate = trim((string) ($data['note_date'] ?? $cn['credit_date']));
    if (!valid_date($newDate)) {
        return ['ok' => false, 'error' => 'Invalid credit note date.'];
    }
    $newCreditor = substr(trim((string) ($data['creditor_name'] ?? $cn['creditor_name'])), 0, 200);
    if ($newCreditor === '') {
        return ['ok' => false, 'error' => 'Creditor name is required.'];
    }
    $newPurpose = substr(trim((string) ($data['purpose'] ?? $cn['purpose'])), 0, 255);
    $newAmt = round((float) ($data['amount'] ?? $cn['amount']), 2);
    if ($newAmt <= 0) {
        return ['ok' => false, 'error' => 'Amount must be greater than zero.'];
    }
    $settled = round(max(0.0, (float) $cn['amount'] - (float) ($cn['amount_outstanding'] ?? 0)), 2);
    if ($newAmt + 0.005 < $settled) {
        return ['ok' => false, 'error' => 'Amount cannot be less than already settled amount (' . finance_lkr($settled) . '). Edit or remove the settlement voucher first.'];
    }
    $newStatus = (string) $cn['status'];
    if ($newStatus !== 'void') {
        $newOutPreview = round(max(0.0, $newAmt - $settled), 2);
        if ($newOutPreview <= 0.009) {
            $newStatus = 'settled';
        } elseif ($settled > 0.009) {
            $newStatus = 'partially_settled';
        } else {
            $newStatus = 'open';
        }
    }
    $newFy = finance_fy_label_for_date($conn, $newDate);
    finance_ensure_fy($conn, $newFy);

    $conn->begin_transaction();
    try {
        $newOut = round(max(0.0, $newAmt - $settled), 2);
        $u = $conn->prepare('UPDATE finance_credit_note SET credit_date=?, fy_label=?, creditor_name=?, amount=?, amount_outstanding=?, purpose=?, status=? WHERE id=?');
        $u->bind_param('sssddssi', $newDate, $newFy, $newCreditor, $newAmt, $newOut, $newPurpose, $newStatus, $id);
        $u->execute();
        $u->close();

        if ($newStatus !== 'void') {
            $cnNo = (string) $cn['credit_no'];
            if (!finance_admin_reverse_active_ledger(
                $conn,
                'credit_note',
                $id,
                $newDate,
                'Admin correction reverse credit note ' . $cnNo
            )) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not reverse existing credit note ledger posts.'];
            }
            $descCash = 'Staff credit ' . $cnNo . ' (' . $newCreditor . ')';
            $descCred = 'Due to ' . $newCreditor . ' ' . $cnNo;
            $cashId = finance_ledger_post($conn, 'cash_on_hand', 'in', $newAmt, 'staff_credit', $descCash, $newDate, 'credit_note', $id);
            $liabId = finance_ledger_post($conn, 'due_to_creditors', 'in', $newAmt, 'staff_credit', $descCred, $newDate, 'credit_note', $id);
            if ($cashId <= 0 || $liabId <= 0) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not re-post credit note ledger entries.'];
            }
        }

        finance_recalculate_all_accounts($conn);
        finance_audit($conn, 'admin.credit_note_edit', 'credit_note', $id, [
            'note_no' => $cn['credit_no'],
            'remarks' => $remarks,
            'before' => [
                'note_date' => $cn['credit_date'],
                'creditor_name' => $cn['creditor_name'],
                'amount' => (float) $cn['amount'],
                'purpose' => $cn['purpose'],
            ],
            'after' => [
                'note_date' => $newDate,
                'creditor_name' => $newCreditor,
                'amount' => $newAmt,
                'purpose' => $newPurpose,
            ],
        ]);
        $conn->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not update credit note: ' . $e->getMessage()];
    }
}

/**
 * Admin hard-delete of a staff credit note (audited emergency override).
 * Prefer finance_void_credit_note() for open unsettled notes.
 */
function finance_admin_delete_credit_note(mysqli $conn, int $id, string $remarks): array
{
    ensure_finance_schema($conn);
    $remarks = trim($remarks);
    if ($remarks === '') {
        return ['ok' => false, 'error' => 'Remarks / reason is required to remove a transaction.'];
    }
    $stmt = $conn->prepare('SELECT * FROM finance_credit_note WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not load credit note.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $cn = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$cn) {
        return ['ok' => false, 'error' => 'Credit note not found.'];
    }
    if (((float) $cn['amount'] - (float) ($cn['amount_outstanding'] ?? 0)) > 0.005) {
        return ['ok' => false, 'error' => 'This credit note has settlements recorded. Remove the linked settlement voucher first.'];
    }

    $conn->begin_transaction();
    try {
        foreach ([
            "DELETE FROM finance_ledger_entry WHERE ref_type='credit_note' AND ref_id=?",
            'DELETE FROM finance_credit_note WHERE id=?',
        ] as $sql) {
            $d = $conn->prepare($sql);
            if ($d) { $d->bind_param('i', $id); $d->execute(); $d->close(); }
        }
        finance_recalculate_all_accounts($conn);
        finance_audit($conn, 'admin.credit_note_delete', 'credit_note', $id, [
            'remarks' => $remarks,
            'hard_delete_override' => true,
            'deleted' => [
                'note_no' => $cn['credit_no'],
                'note_date' => $cn['credit_date'],
                'creditor_name' => $cn['creditor_name'],
                'amount' => (float) $cn['amount'],
                'purpose' => $cn['purpose'],
            ],
        ]);
        $conn->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not remove credit note: ' . $e->getMessage()];
    }
}

/**
 * Admin edit of a payment request / voucher.
 */
function finance_admin_update_withdrawal(mysqli $conn, int $id, array $data, string $remarks): array
{
    ensure_finance_schema($conn);
    $remarks = trim($remarks);
    if ($remarks === '') {
        return ['ok' => false, 'error' => 'Remarks / reason is required for every correction.'];
    }
    $stmt = $conn->prepare('SELECT * FROM finance_withdrawal WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not load payment record.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $w = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$w) {
        return ['ok' => false, 'error' => 'Payment record not found.'];
    }

    $newDate = trim((string) ($data['request_date'] ?? $w['request_date']));
    if (!valid_date($newDate)) {
        return ['ok' => false, 'error' => 'Invalid payment date.'];
    }
    $newPayee = substr(trim((string) ($data['payee_name'] ?? $w['payee_name'])), 0, 200);
    if ($newPayee === '') {
        return ['ok' => false, 'error' => 'Payee name is required.'];
    }
    $newDesc = substr(trim((string) ($data['description'] ?? $w['description'])), 0, 255);
    $newAmt = round((float) ($data['amount'] ?? $w['amount']), 2);
    if ($newAmt <= 0) {
        return ['ok' => false, 'error' => 'Amount must be greater than zero.'];
    }
    $newPayFrom = strtolower(trim((string) ($data['pay_from'] ?? ($w['pay_from'] ?? 'cash'))));
    if ($newPayFrom !== 'cash' && $newPayFrom !== 'bank') {
        $newPayFrom = 'cash';
    }
    $oldAmt = round((float) $w['amount'], 2);
    $oldPayFrom = (string) ($w['pay_from'] ?? 'cash');
    $newFy = finance_fy_label_for_date($conn, $newDate);
    finance_ensure_fy($conn, $newFy);

    $conn->begin_transaction();
    try {
        // Adjust linked credit note if this is an approved staff_credit_settle voucher
        if ((string) $w['status'] === 'approved' && (string) $w['purpose_type'] === 'staff_credit_settle' && (int) ($w['credit_note_id'] ?? 0) > 0) {
            $cnId = (int) $w['credit_note_id'];
            $cs = $conn->prepare('SELECT amount, amount_outstanding FROM finance_credit_note WHERE id = ? LIMIT 1');
            $cs->bind_param('i', $cnId);
            $cs->execute();
            $cnRow = $cs->get_result()->fetch_assoc();
            $cs->close();
            if ($cnRow) {
                $cnAmount = (float) $cnRow['amount'];
                $oldSettled = round(max(0.0, $cnAmount - (float) ($cnRow['amount_outstanding'] ?? 0)), 2);
                $newSettled = round($oldSettled - $oldAmt + $newAmt, 2);
                if ($newSettled < -0.005 || $newSettled > $cnAmount + 0.005) {
                    $conn->rollback();
                    return ['ok' => false, 'error' => 'Adjusted amount exceeds the linked credit note balance.'];
                }
                $newSettled = max(0.0, $newSettled);
                $newOut = round(max(0.0, $cnAmount - $newSettled), 2);
                if ($newOut <= 0.009) {
                    $cnStatus = 'settled';
                } elseif ($newSettled > 0.009) {
                    $cnStatus = 'partially_settled';
                } else {
                    $cnStatus = 'open';
                }
                $ucn = $conn->prepare('UPDATE finance_credit_note SET amount_outstanding=?, status=? WHERE id=?');
                $ucn->bind_param('dsi', $newOut, $cnStatus, $cnId);
                $ucn->execute();
                $ucn->close();
            }
        }

        $u = $conn->prepare('UPDATE finance_withdrawal SET request_date=?, amount=?, pay_from=?, payee_name=?, description=? WHERE id=?');
        $u->bind_param('sdsssi', $newDate, $newAmt, $newPayFrom, $newPayee, $newDesc, $id);
        $u->execute();
        $u->close();

        $uv = $conn->prepare('UPDATE finance_payment_voucher SET voucher_date=?, fy_label=?, payee_name=?, amount=? WHERE withdrawal_id=?');
        if ($uv) { $uv->bind_param('sssdi', $newDate, $newFy, $newPayee, $newAmt, $id); $uv->execute(); $uv->close(); }

        if ((string) $w['purpose_type'] === 'nhq_census') {
            $ur = $conn->prepare('UPDATE census_nhq_remittance SET remitted_on=?, amount=? WHERE withdrawal_id=?');
            if ($ur) { $ur->bind_param('sdi', $newDate, $newAmt, $id); $ur->execute(); $ur->close(); }
        }

        if ((string) $w['status'] === 'approved') {
            $newAcct = $newPayFrom === 'bank' ? 'bank' : 'cash_on_hand';
            $purpose = (string) $w['purpose_type'];
            $newEntryType = $purpose === 'nhq_payment' || $purpose === 'nhq_census'
                ? 'nhq_payment'
                : ($purpose === 'staff_credit_settle'
                    ? 'staff_credit_settle'
                    : ($newPayFrom === 'bank' ? 'bank_withdrawal' : 'cash_payment'));

            if (!finance_admin_reverse_active_ledger(
                $conn,
                'withdrawal',
                $id,
                $newDate,
                'Admin correction reverse payment #' . $id
            )) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not reverse existing payment ledger posts.'];
            }

            $payId = finance_ledger_post(
                $conn,
                $newAcct,
                'out',
                $newAmt,
                $newEntryType,
                $newDesc,
                $newDate,
                'withdrawal',
                $id
            );
            if ($payId <= 0) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not re-post payment ledger entry.'];
            }

            $cashEntry = $newPayFrom === 'cash' ? $payId : 0;
            $bankEntry = $newPayFrom === 'bank' ? $payId : 0;
            $nhqEntry = 0;
            $creditorEntry = 0;

            if ($purpose === 'nhq_census' || $purpose === 'nhq_payment') {
                $nhqEntry = finance_ledger_post(
                    $conn,
                    'due_to_nhq',
                    'out',
                    $newAmt,
                    'nhq_payment',
                    $newDesc,
                    $newDate,
                    'withdrawal',
                    $id
                );
                if ($nhqEntry <= 0) {
                    $conn->rollback();
                    return ['ok' => false, 'error' => 'Could not re-post Due to NHQ clearance.'];
                }
            }
            if ($purpose === 'staff_credit_settle') {
                $creditorEntry = finance_ledger_post(
                    $conn,
                    'due_to_creditors',
                    'out',
                    $newAmt,
                    'staff_credit_settle',
                    $newDesc,
                    $newDate,
                    'withdrawal',
                    $id
                );
                if ($creditorEntry <= 0) {
                    $conn->rollback();
                    return ['ok' => false, 'error' => 'Could not re-post creditor settlement.'];
                }
            }

            if (column_exists($conn, 'finance_withdrawal', 'creditor_entry_id')) {
                $uw = $conn->prepare('UPDATE finance_withdrawal SET bank_entry_id=?, cash_entry_id=?, nhq_entry_id=?, creditor_entry_id=? WHERE id=?');
                if ($uw) {
                    $uw->bind_param('iiiii', $bankEntry, $cashEntry, $nhqEntry, $creditorEntry, $id);
                    $uw->execute();
                    $uw->close();
                }
            } elseif (column_exists($conn, 'finance_withdrawal', 'cash_entry_id')) {
                $uw = $conn->prepare('UPDATE finance_withdrawal SET bank_entry_id=?, cash_entry_id=?, nhq_entry_id=? WHERE id=?');
                if ($uw) {
                    $uw->bind_param('iiii', $bankEntry, $cashEntry, $nhqEntry, $id);
                    $uw->execute();
                    $uw->close();
                }
            }
        }

        finance_recalculate_all_accounts($conn);
        finance_audit($conn, 'admin.withdrawal_edit', 'withdrawal', $id, [
            'remarks' => $remarks,
            'before' => [
                'request_date' => $w['request_date'],
                'amount' => $oldAmt,
                'pay_from' => $oldPayFrom,
                'payee_name' => $w['payee_name'],
                'description' => $w['description'],
            ],
            'after' => [
                'request_date' => $newDate,
                'amount' => $newAmt,
                'pay_from' => $newPayFrom,
                'payee_name' => $newPayee,
                'description' => $newDesc,
            ],
        ]);
        $conn->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not update payment: ' . $e->getMessage()];
    }
}

/**
 * Admin hard-delete of a payment request / voucher (audited emergency override).
 */
function finance_admin_delete_withdrawal(mysqli $conn, int $id, string $remarks): array
{
    ensure_finance_schema($conn);
    $remarks = trim($remarks);
    if ($remarks === '') {
        return ['ok' => false, 'error' => 'Remarks / reason is required to remove a transaction.'];
    }
    $stmt = $conn->prepare('SELECT * FROM finance_withdrawal WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not load payment record.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $w = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$w) {
        return ['ok' => false, 'error' => 'Payment record not found.'];
    }

    $conn->begin_transaction();
    try {
        if ((string) $w['status'] === 'approved' && (string) $w['purpose_type'] === 'staff_credit_settle' && (int) ($w['credit_note_id'] ?? 0) > 0) {
            $cnId = (int) $w['credit_note_id'];
            $amt = round((float) $w['amount'], 2);
            $u = $conn->prepare("UPDATE finance_credit_note SET amount_outstanding = LEAST(amount, amount_outstanding + ?), status = 'open' WHERE id = ?");
            if ($u) { $u->bind_param('di', $amt, $cnId); $u->execute(); $u->close(); }
        }

        foreach ([
            "DELETE FROM finance_ledger_entry WHERE ref_type='withdrawal' AND ref_id=?",
            'DELETE FROM census_nhq_remittance WHERE withdrawal_id=?',
            'DELETE FROM finance_payment_voucher WHERE withdrawal_id=?',
            'DELETE FROM finance_withdrawal WHERE id=?',
        ] as $sql) {
            $d = $conn->prepare($sql);
            if ($d) { $d->bind_param('i', $id); $d->execute(); $d->close(); }
        }
        finance_recalculate_all_accounts($conn);
        finance_audit($conn, 'admin.withdrawal_delete', 'withdrawal', $id, [
            'remarks' => $remarks,
            'hard_delete_override' => true,
            'deleted' => [
                'request_date' => $w['request_date'],
                'purpose_type' => $w['purpose_type'],
                'pay_from' => $w['pay_from'] ?? 'cash',
                'payee_name' => $w['payee_name'],
                'amount' => (float) $w['amount'],
                'status' => $w['status'],
            ],
        ]);
        $conn->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not remove payment: ' . $e->getMessage()];
    }
}

/**
 * Admin edit of a bank transfer / charge / interest entry.
 */
function finance_admin_update_bank_transfer(mysqli $conn, int $id, array $data, string $remarks): array
{
    ensure_finance_schema($conn);
    $remarks = trim($remarks);
    if ($remarks === '') {
        return ['ok' => false, 'error' => 'Remarks / reason is required for every correction.'];
    }
    $stmt = $conn->prepare('SELECT * FROM finance_bank_transfer WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not load bank transaction.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $bt = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$bt) {
        return ['ok' => false, 'error' => 'Bank transaction not found.'];
    }

    $newDate = trim((string) ($data['transfer_date'] ?? $bt['transfer_date']));
    if (!valid_date($newDate)) {
        return ['ok' => false, 'error' => 'Invalid transaction date.'];
    }
    $newAmt = round((float) ($data['amount'] ?? $bt['amount']), 2);
    if ($newAmt <= 0) {
        return ['ok' => false, 'error' => 'Amount must be greater than zero.'];
    }
    $newDesc = substr(trim((string) ($data['description'] ?? $bt['description'])), 0, 255);
    if ($newDesc === '') {
        return ['ok' => false, 'error' => 'Description is required.'];
    }
    $newFy = finance_fy_label_for_date($conn, $newDate);
    finance_ensure_fy($conn, $newFy);

    $conn->begin_transaction();
    try {
        $u = $conn->prepare('UPDATE finance_bank_transfer SET transfer_date=?, amount=?, description=? WHERE id=?');
        $u->bind_param('sdsi', $newDate, $newAmt, $newDesc, $id);
        $u->execute();
        $u->close();

        $kind = (string) ($bt['transfer_kind'] ?? 'deposit');
        if (!finance_admin_reverse_active_ledger(
            $conn,
            'bank_transfer',
            $id,
            $newDate,
            'Admin correction reverse bank transfer #' . $id
        )) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not reverse existing bank transfer ledger posts.'];
        }

        $cashEntry = 0;
        $bankEntry = 0;
        if ($kind === 'deposit') {
            $cashEntry = finance_ledger_post($conn, 'cash_on_hand', 'out', $newAmt, 'bank_deposit', $newDesc, $newDate, 'bank_transfer', $id);
            $bankEntry = finance_ledger_post($conn, 'bank', 'in', $newAmt, 'bank_deposit', $newDesc, $newDate, 'bank_transfer', $id);
            if ($cashEntry <= 0 || $bankEntry <= 0) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not re-post deposit ledger entries.'];
            }
        } elseif ($kind === 'cash_draw') {
            $bankEntry = finance_ledger_post($conn, 'bank', 'out', $newAmt, 'cash_draw', $newDesc, $newDate, 'bank_transfer', $id);
            $cashEntry = finance_ledger_post($conn, 'cash_on_hand', 'in', $newAmt, 'cash_draw', $newDesc, $newDate, 'bank_transfer', $id);
            if ($cashEntry <= 0 || $bankEntry <= 0) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not re-post cash draw ledger entries.'];
            }
        } elseif ($kind === 'bank_charge') {
            $bankEntry = finance_ledger_post($conn, 'bank', 'out', $newAmt, 'bank_charge', $newDesc, $newDate, 'bank_transfer', $id);
            if ($bankEntry <= 0) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not re-post bank charge ledger entry.'];
            }
        } elseif ($kind === 'bank_interest') {
            $bankEntry = finance_ledger_post($conn, 'bank', 'in', $newAmt, 'bank_interest', $newDesc, $newDate, 'bank_transfer', $id);
            if ($bankEntry <= 0) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not re-post bank interest ledger entry.'];
            }
        } else {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Unknown bank transfer kind.'];
        }

        $ulink = $conn->prepare('UPDATE finance_bank_transfer SET cash_entry_id=?, bank_entry_id=? WHERE id=?');
        if ($ulink) {
            $ulink->bind_param('iii', $cashEntry, $bankEntry, $id);
            $ulink->execute();
            $ulink->close();
        }

        finance_recalculate_all_accounts($conn);
        finance_audit($conn, 'admin.bank_transfer_edit', 'bank_transfer', $id, [
            'transfer_kind' => $bt['transfer_kind'],
            'remarks' => $remarks,
            'before' => [
                'transfer_date' => $bt['transfer_date'],
                'amount' => (float) $bt['amount'],
                'description' => $bt['description'],
            ],
            'after' => [
                'transfer_date' => $newDate,
                'amount' => $newAmt,
                'description' => $newDesc,
            ],
        ]);
        $conn->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not update bank transaction: ' . $e->getMessage()];
    }
}

/**
 * Admin hard-delete of a bank transfer / charge / interest entry (audited emergency override).
 */
function finance_admin_delete_bank_transfer(mysqli $conn, int $id, string $remarks): array
{
    ensure_finance_schema($conn);
    $remarks = trim($remarks);
    if ($remarks === '') {
        return ['ok' => false, 'error' => 'Remarks / reason is required to remove a transaction.'];
    }
    $stmt = $conn->prepare('SELECT * FROM finance_bank_transfer WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not load bank transaction.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $bt = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$bt) {
        return ['ok' => false, 'error' => 'Bank transaction not found.'];
    }

    $conn->begin_transaction();
    try {
        $entryIds = array_values(array_filter([
            (int) ($bt['cash_entry_id'] ?? 0),
            (int) ($bt['bank_entry_id'] ?? 0),
        ]));
        if ($entryIds) {
            $in = implode(',', $entryIds);
            $conn->query("DELETE FROM finance_ledger_entry WHERE id IN ({$in})");
        }
        $d1 = $conn->prepare("DELETE FROM finance_ledger_entry WHERE ref_type='bank_transfer' AND ref_id=?");
        if ($d1) { $d1->bind_param('i', $id); $d1->execute(); $d1->close(); }
        $d2 = $conn->prepare('DELETE FROM finance_bank_transfer WHERE id=?');
        if ($d2) { $d2->bind_param('i', $id); $d2->execute(); $d2->close(); }

        finance_recalculate_all_accounts($conn);
        finance_audit($conn, 'admin.bank_transfer_delete', 'bank_transfer', $id, [
            'remarks' => $remarks,
            'hard_delete_override' => true,
            'deleted' => [
                'transfer_date' => $bt['transfer_date'],
                'transfer_kind' => $bt['transfer_kind'],
                'amount' => (float) $bt['amount'],
                'description' => $bt['description'],
            ],
        ]);
        $conn->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not remove bank transaction: ' . $e->getMessage()];
    }
}

/**
 * Scan (dry-run) or repair missing / partially posted finance transactions and recalculate balances.
 *
 * @return array{ok:bool,applied:bool,issues:list<array{category:string,ref:string,issue:string,fixed:bool}>,fixed_count:int,balances_before:array<string,float>,balances_after:array<string,float>,error:?string}
 */
function finance_integrity_run(mysqli $conn, bool $apply = false): array
{
    ensure_finance_schema($conn);
    $before = finance_balances($conn);
    $issues = [];
    $fixedCount = 0;

    // Active posts only (append-only ledger: ignore reversals and already-reversed rows).
    $hasLedger = static function (mysqli $c, string $refType, int $refId, string $accountCode): bool {
        $s = $c->prepare(
            "SELECT 1 FROM finance_ledger_entry e
             WHERE e.ref_type = ?
               AND e.ref_id = ?
               AND e.account_code = ?
               AND e.entry_type <> 'reversal'
               AND NOT EXISTS (
                 SELECT 1 FROM finance_ledger_entry r WHERE r.reverses_entry_id = e.id
               )
             LIMIT 1"
        );
        if (!$s) {
            return false;
        }
        $s->bind_param('sis', $refType, $refId, $accountCode);
        $s->execute();
        $found = (bool) $s->get_result()->fetch_assoc();
        $s->close();
        return $found;
    };

    if ($apply) {
        $conn->begin_transaction();
    }

    try {
        // 1. Issued invoices: must have cash_on_hand IN, and due_to_nhq IN if census lines > 0
        $res = @$conn->query("SELECT id, invoice_no, invoice_date, total FROM finance_invoice WHERE status = 'issued' ORDER BY id ASC");
        while ($res && ($inv = $res->fetch_assoc())) {
            $id = (int) $inv['id'];
            $no = (string) $inv['invoice_no'];
            $date = (string) $inv['invoice_date'];
            $amt = round((float) $inv['total'], 2);
            if ($amt > 0 && !$hasLedger($conn, 'invoice', $id, 'cash_on_hand')) {
                $fixed = false;
                if ($apply) {
                    $fixed = finance_ledger_post($conn, 'cash_on_hand', 'in', $amt, 'invoice_receipt', 'Invoice ' . $no . ' (integrity repair)', $date, 'invoice', $id) > 0;
                    if ($fixed) $fixedCount++;
                }
                $issues[] = ['category' => 'Invoice', 'ref' => $no, 'issue' => 'Missing cash_on_hand receipt entry (' . finance_lkr($amt) . ')', 'fixed' => $fixed];
            }
            $cs = $conn->prepare("SELECT COALESCE(SUM(line_total), 0) FROM finance_invoice_line WHERE invoice_id = ? AND line_type IN ('census_scout','census_leader','census_recruit')");
            $censusTotal = 0.0;
            if ($cs) {
                $cs->bind_param('i', $id);
                $cs->execute();
                $cs->bind_result($censusTotal);
                $cs->fetch();
                $cs->close();
            }
            $censusTotal = round((float) $censusTotal, 2);
            if ($censusTotal > 0 && !$hasLedger($conn, 'invoice', $id, 'due_to_nhq')) {
                $fixed = false;
                if ($apply) {
                    $fixed = finance_ledger_post($conn, 'due_to_nhq', 'in', $censusTotal, 'invoice_receipt', 'Census due NHQ ' . $no . ' (integrity repair)', $date, 'invoice', $id) > 0;
                    if ($fixed) $fixedCount++;
                }
                $issues[] = ['category' => 'Invoice (Census)', 'ref' => $no, 'issue' => 'Missing due_to_nhq liability entry (' . finance_lkr($censusTotal) . ')', 'fixed' => $fixed];
            }
        }
        if ($res) $res->free();

        // 2. Staff credit notes (non-void): must have cash_on_hand IN + due_to_creditors IN + accurate amount_outstanding
        $res = @$conn->query("SELECT id, credit_no, credit_date, creditor_name, amount, amount_outstanding, status FROM finance_credit_note WHERE status <> 'void' ORDER BY id ASC");
        while ($res && ($cn = $res->fetch_assoc())) {
            $id = (int) $cn['id'];
            $no = (string) $cn['credit_no'];
            $date = (string) $cn['credit_date'];
            $amt = round((float) $cn['amount'], 2);
            $cred = (string) $cn['creditor_name'];
            if ($amt > 0 && !$hasLedger($conn, 'credit_note', $id, 'cash_on_hand')) {
                $fixed = false;
                if ($apply) {
                    $fixed = finance_ledger_post($conn, 'cash_on_hand', 'in', $amt, 'staff_credit', 'Staff credit ' . $no . ' (' . $cred . ')', $date, 'credit_note', $id) > 0;
                    if ($fixed) $fixedCount++;
                }
                $issues[] = ['category' => 'Credit Note', 'ref' => $no, 'issue' => 'Missing cash_on_hand IN entry (' . finance_lkr($amt) . ')', 'fixed' => $fixed];
            }
            if ($amt > 0 && !$hasLedger($conn, 'credit_note', $id, 'due_to_creditors')) {
                $fixed = false;
                if ($apply) {
                    $fixed = finance_ledger_post($conn, 'due_to_creditors', 'in', $amt, 'staff_credit', 'Due to ' . $cred . ' ' . $no, $date, 'credit_note', $id) > 0;
                    if ($fixed) $fixedCount++;
                }
                $issues[] = ['category' => 'Credit Note', 'ref' => $no, 'issue' => 'Missing due_to_creditors IN entry (' . finance_lkr($amt) . ')', 'fixed' => $fixed];
            }
            $ss = $conn->prepare("SELECT COALESCE(SUM(amount), 0) FROM finance_withdrawal WHERE status='approved' AND purpose_type='staff_credit_settle' AND credit_note_id=?");
            $actualSettled = 0.0;
            if ($ss) {
                $ss->bind_param('i', $id);
                $ss->execute();
                $ss->bind_result($actualSettled);
                $ss->fetch();
                $ss->close();
            }
            $actualSettled = round((float) $actualSettled, 2);
            $storedSettled = round(max(0.0, $amt - (float) ($cn['amount_outstanding'] ?? 0)), 2);
            $expectedOut = round(max(0.0, $amt - $actualSettled), 2);
            if ($expectedOut <= 0.009) {
                $expectedStatus = 'settled';
            } elseif ($actualSettled > 0.009) {
                $expectedStatus = 'partially_settled';
            } else {
                $expectedStatus = 'open';
            }
            if ((string) $cn['status'] === 'void') {
                // Void notes are left alone; settlements should not exist.
            } elseif (abs($actualSettled - $storedSettled) >= 0.01 || (string) $cn['status'] !== $expectedStatus) {
                $fixed = false;
                if ($apply) {
                    $u = $conn->prepare('UPDATE finance_credit_note SET amount_outstanding=?, status=? WHERE id=?');
                    if ($u) { $u->bind_param('dsi', $expectedOut, $expectedStatus, $id); $fixed = $u->execute(); $u->close(); }
                    if ($fixed) $fixedCount++;
                }
                $issues[] = ['category' => 'Credit Note', 'ref' => $no, 'issue' => 'Settled amount/status mismatch (stored ' . finance_lkr($storedSettled) . ' vs approved ' . finance_lkr($actualSettled) . ')', 'fixed' => $fixed];
            }
        }
        if ($res) $res->free();

        // 3. Approved payment vouchers / withdrawals
        $res = @$conn->query("SELECT w.id, pv.voucher_no, w.request_date, w.purpose_type, w.pay_from, w.census_year, w.amount, w.description FROM finance_withdrawal w LEFT JOIN finance_payment_voucher pv ON pv.withdrawal_id = w.id WHERE w.status = 'approved' ORDER BY w.id ASC");
        while ($res && ($w = $res->fetch_assoc())) {
            $id = (int) $w['id'];
            $ref = (string) ($w['voucher_no'] ?: ('WD #' . $id));
            $date = (string) $w['request_date'];
            $amt = round((float) $w['amount'], 2);
            $purpose = (string) $w['purpose_type'];
            $payFrom = ((string) ($w['pay_from'] ?? 'cash')) === 'bank' ? 'bank' : 'cash';
            $srcAcct = $payFrom === 'bank' ? 'bank' : 'cash_on_hand';
            $entryType = $purpose === 'nhq_census'
                ? 'nhq_payment'
                : ($purpose === 'staff_credit_settle'
                    ? 'staff_credit_settle'
                    : ($payFrom === 'bank' ? 'bank_withdrawal' : 'cash_payment'));

            if ($amt > 0 && !$hasLedger($conn, 'withdrawal', $id, $srcAcct)) {
                $fixed = false;
                if ($apply) {
                    $fixed = finance_ledger_post($conn, $srcAcct, 'out', $amt, $entryType, (string) ($w['description'] ?: ('Payment ' . $ref)), $date, 'withdrawal', $id) > 0;
                    if ($fixed) $fixedCount++;
                }
                $issues[] = ['category' => 'Voucher Payment', 'ref' => $ref, 'issue' => 'Missing ' . $srcAcct . ' OUT entry (' . finance_lkr($amt) . ')', 'fixed' => $fixed];
            }
            if ($purpose === 'nhq_census' && $amt > 0 && !$hasLedger($conn, 'withdrawal', $id, 'due_to_nhq')) {
                $fixed = false;
                if ($apply) {
                    $fixed = finance_ledger_post($conn, 'due_to_nhq', 'out', $amt, 'nhq_payment', 'NHQ remittance ' . (int) ($w['census_year'] ?? 0), $date, 'withdrawal', $id) > 0;
                    if ($fixed) $fixedCount++;
                }
                $issues[] = ['category' => 'Voucher Payment (NHQ)', 'ref' => $ref, 'issue' => 'Missing due_to_nhq OUT entry (' . finance_lkr($amt) . ')', 'fixed' => $fixed];
            }
            if ($purpose === 'staff_credit_settle' && $amt > 0 && !$hasLedger($conn, 'withdrawal', $id, 'due_to_creditors')) {
                $fixed = false;
                if ($apply) {
                    $fixed = finance_ledger_post($conn, 'due_to_creditors', 'out', $amt, 'staff_credit_settle', 'Settle staff credit ' . $ref, $date, 'withdrawal', $id) > 0;
                    if ($fixed) $fixedCount++;
                }
                $issues[] = ['category' => 'Voucher Payment (Credit)', 'ref' => $ref, 'issue' => 'Missing due_to_creditors OUT entry (' . finance_lkr($amt) . ')', 'fixed' => $fixed];
            }
        }
        if ($res) $res->free();

        // 4. Bank transfers / charges / interest
        $res = @$conn->query('SELECT id, transfer_date, transfer_kind, amount, description, cash_entry_id, bank_entry_id FROM finance_bank_transfer ORDER BY id ASC');
        while ($res && ($bt = $res->fetch_assoc())) {
            $id = (int) $bt['id'];
            $ref = 'BT #' . $id;
            $date = (string) $bt['transfer_date'];
            $kind = (string) $bt['transfer_kind'];
            $amt = round((float) $bt['amount'], 2);
            $desc = (string) $bt['description'];
            $needCash = in_array($kind, ['deposit', 'cash_draw'], true);
            $cashDir = $kind === 'deposit' ? 'out' : 'in';
            $bankDir = in_array($kind, ['deposit', 'bank_interest'], true) ? 'in' : 'out';
            $etype = $kind === 'deposit' ? 'bank_deposit' : $kind;

            if ($needCash && !$hasLedger($conn, 'bank_transfer', $id, 'cash_on_hand') && (int) ($bt['cash_entry_id'] ?? 0) <= 0) {
                $fixed = false;
                if ($apply) {
                    $eid = finance_ledger_post($conn, 'cash_on_hand', $cashDir, $amt, $etype, $desc, $date, 'bank_transfer', $id);
                    if ($eid > 0) {
                        $conn->query('UPDATE finance_bank_transfer SET cash_entry_id=' . $eid . ' WHERE id=' . $id);
                        $fixed = true;
                        $fixedCount++;
                    }
                }
                $issues[] = ['category' => 'Bank Transfer', 'ref' => $ref, 'issue' => 'Missing cash_on_hand (' . $cashDir . ') entry for ' . $kind, 'fixed' => $fixed];
            }
            if (!$hasLedger($conn, 'bank_transfer', $id, 'bank') && (int) ($bt['bank_entry_id'] ?? 0) <= 0) {
                $fixed = false;
                if ($apply) {
                    $eid = finance_ledger_post($conn, 'bank', $bankDir, $amt, $etype, $desc, $date, 'bank_transfer', $id);
                    if ($eid > 0) {
                        $conn->query('UPDATE finance_bank_transfer SET bank_entry_id=' . $eid . ' WHERE id=' . $id);
                        $fixed = true;
                        $fixedCount++;
                    }
                }
                $issues[] = ['category' => 'Bank Transfer', 'ref' => $ref, 'issue' => 'Missing bank (' . $bankDir . ') entry for ' . $kind, 'fixed' => $fixed];
            }
        }
        if ($res) $res->free();

        // 5. Orphaned ledger entries whose parent document no longer exists
        $orphanChecks = [
            ['ref_type' => 'invoice', 'table' => 'finance_invoice'],
            ['ref_type' => 'credit_note', 'table' => 'finance_credit_note'],
            ['ref_type' => 'withdrawal', 'table' => 'finance_withdrawal'],
            ['ref_type' => 'bank_transfer', 'table' => 'finance_bank_transfer'],
        ];
        foreach ($orphanChecks as $oc) {
            $rt = $oc['ref_type'];
            $tbl = $oc['table'];
            $sql = "SELECT e.id, e.entry_no, e.account_code, e.amount
                    FROM finance_ledger_entry e
                    LEFT JOIN `{$tbl}` p ON p.id = e.ref_id
                    WHERE e.ref_type = '{$rt}' AND e.ref_id IS NOT NULL AND p.id IS NULL";
            $res = @$conn->query($sql);
            while ($res && ($or = $res->fetch_assoc())) {
                $eid = (int) $or['id'];
                $fixed = false;
                if ($apply) {
                    // Hard-delete override for orphan rows whose parent document is already gone.
                    $fixed = (bool) $conn->query('DELETE FROM finance_ledger_entry WHERE id = ' . $eid);
                    if ($fixed) {
                        $fixedCount++;
                        finance_audit($conn, 'integrity.orphan_ledger_delete', 'ledger_entry', $eid, [
                            'hard_delete_override' => true,
                            'entry_no' => $or['entry_no'] ?? null,
                            'ref_type' => $rt,
                            'account_code' => $or['account_code'] ?? null,
                            'amount' => isset($or['amount']) ? (float) $or['amount'] : null,
                        ]);
                    }
                }
                $issues[] = [
                    'category' => 'Orphan Ledger',
                    'ref' => (string) $or['entry_no'],
                    'issue' => 'Orphaned ' . $rt . ' ledger entry on ' . $or['account_code'] . ' (' . finance_lkr($or['amount']) . ') — hard-delete override on apply',
                    'fixed' => $fixed,
                ];
            }
            if ($res) $res->free();
        }

        // 6. Check cached account balances vs ledger sum
        foreach (['cash_on_hand', 'bank', 'due_to_nhq', 'due_to_creditors'] as $code) {
            $computed = finance_account_balance_as_at($conn, $code, '9999-12-31', false);
            $cached = finance_account_balance($conn, $code);
            if (abs($computed - $cached) >= 0.01) {
                $issues[] = [
                    'category' => 'Account Balance',
                    'ref' => $code,
                    'issue' => 'Cached balance (' . finance_lkr($cached) . ') differs from ledger sum (' . finance_lkr($computed) . ')',
                    'fixed' => $apply,
                ];
                if ($apply) {
                    $fixedCount++;
                }
            }
        }

        if ($apply) {
            finance_recalculate_all_accounts($conn);
            $after = finance_balances($conn);
            finance_audit($conn, 'admin.finance_integrity', 'finance', null, [
                'issues_found' => count($issues),
                'fixed_count' => $fixedCount,
                'balances_before' => $before,
                'balances_after' => $after,
            ]);
            $conn->commit();
        } else {
            $after = $before;
        }

        return [
            'ok' => true,
            'applied' => $apply,
            'issues' => $issues,
            'fixed_count' => $fixedCount,
            'balances_before' => $before,
            'balances_after' => $after,
            'error' => null,
        ];
    } catch (Throwable $e) {
        if ($apply) {
            $conn->rollback();
        }
        return [
            'ok' => false,
            'applied' => $apply,
            'issues' => $issues,
            'fixed_count' => 0,
            'balances_before' => $before,
            'balances_after' => $before,
            'error' => 'Integrity process failed: ' . $e->getMessage(),
        ];
    }
}
