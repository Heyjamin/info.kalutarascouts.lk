<?php
/**
 * Admin-only finance transaction correction & removal helpers.
 * Every edit or removal requires non-empty remarks, recalculates all account
 * balances from finance_ledger_entry, and writes a full before/after entry to finance_audit_log.
 */

/**
 * Recompute balance_after on every finance_ledger_entry and sync finance_account.current_balance
 * for all four district finance accounts.
 */
function finance_recalculate_all_accounts(mysqli $conn): void
{
    $accounts = ['cash_on_hand', 'bank', 'due_to_nhq', 'due_to_creditors'];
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
            if (in_array((string) $lrow['line_type'], ['census_scout', 'census_leader'], true)) {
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

            $ule = $conn->prepare("UPDATE finance_ledger_entry SET entry_date=?, fy_label=?, amount=? WHERE ref_type='invoice' AND ref_id=? AND account_code='cash_on_hand'");
            $ule->bind_param('ssdi', $newDate, $newFy, $newAmt, $id);
            $ule->execute();
            $ule->close();
        } else {
            $ule = $conn->prepare("UPDATE finance_ledger_entry SET entry_date=?, fy_label=? WHERE ref_type='invoice' AND ref_id=?");
            $ule->bind_param('ssi', $newDate, $newFy, $id);
            $ule->execute();
            $ule->close();
        }

        if ($hasCensus && $newDate !== (string) $inv['invoice_date']) {
            $u1 = $conn->prepare('UPDATE scout_census_payment SET paid_date=? WHERE invoice_id=?');
            if ($u1) { $u1->bind_param('si', $newDate, $id); $u1->execute(); $u1->close(); }
            $u2 = $conn->prepare('UPDATE leader_census_payment SET paid_date=? WHERE invoice_id=?');
            if ($u2) { $u2->bind_param('si', $newDate, $id); $u2->execute(); $u2->close(); }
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
 * Admin removal of an invoice and all linked census/ledger records.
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
        $newStatus = ($settled + 0.005 >= $newAmt) ? 'settled' : 'open';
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
            $descCash = 'Staff credit ' . $cn['credit_no'] . ' (' . $newCreditor . ')';
            $descCred = 'Due to ' . $newCreditor . ' ' . $cn['credit_no'];
            $u1 = $conn->prepare("UPDATE finance_ledger_entry SET entry_date=?, fy_label=?, amount=?, description=? WHERE ref_type='credit_note' AND ref_id=? AND account_code='cash_on_hand' AND entry_type='staff_credit'");
            if ($u1) { $u1->bind_param('ssdsi', $newDate, $newFy, $newAmt, $descCash, $id); $u1->execute(); $u1->close(); }
            $u2 = $conn->prepare("UPDATE finance_ledger_entry SET entry_date=?, fy_label=?, amount=?, description=? WHERE ref_type='credit_note' AND ref_id=? AND account_code='due_to_creditors' AND entry_type='staff_credit'");
            if ($u2) { $u2->bind_param('ssdsi', $newDate, $newFy, $newAmt, $descCred, $id); $u2->execute(); $u2->close(); }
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
 * Admin removal of a staff credit note.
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
                $newSettled = round((float) $cnRow['settled_amount'] - $oldAmt + $newAmt, 2);
                if ($newSettled < -0.005 || $newSettled > (float) $cnRow['amount'] + 0.005) {
                    $conn->rollback();
                    return ['ok' => false, 'error' => 'Adjusted amount exceeds the linked credit note balance.'];
                }
                $newSettled = max(0.0, $newSettled);
                $cnStatus = ($newSettled + 0.005 >= (float) $cnRow['amount']) ? 'settled' : 'open';
                $ucn = $conn->prepare('UPDATE finance_credit_note SET settled_amount=?, status=? WHERE id=?');
                $ucn->bind_param('dsi', $newSettled, $cnStatus, $cnId);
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
            $ur = $conn->prepare('UPDATE census_nhq_remittance SET remitted_date=?, amount=? WHERE withdrawal_id=?');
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

            $uPay = $conn->prepare(
                "UPDATE finance_ledger_entry
                 SET entry_date=?, fy_label=?, account_code=?, entry_type=?, amount=?, description=?
                 WHERE ref_type='withdrawal' AND ref_id=? AND account_code IN ('cash_on_hand','bank')"
            );
            if ($uPay) {
                $uPay->bind_param('ssssdsi', $newDate, $newFy, $newAcct, $newEntryType, $newAmt, $newDesc, $id);
                $uPay->execute();
                $uPay->close();
            }

            $uLiab = $conn->prepare(
                "UPDATE finance_ledger_entry
                 SET entry_date=?, fy_label=?, amount=?
                 WHERE ref_type='withdrawal' AND ref_id=? AND account_code IN ('due_to_nhq','due_to_creditors')"
            );
            if ($uLiab) {
                $uLiab->bind_param('ssdi', $newDate, $newFy, $newAmt, $id);
                $uLiab->execute();
                $uLiab->close();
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
 * Admin removal of a payment request / voucher.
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

        $entryIds = array_values(array_filter([
            (int) ($bt['cash_entry_id'] ?? 0),
            (int) ($bt['bank_entry_id'] ?? 0),
        ]));
        if ($entryIds) {
            $in = implode(',', $entryIds);
            $ul = $conn->prepare("UPDATE finance_ledger_entry SET entry_date=?, fy_label=?, amount=?, description=? WHERE id IN ({$in})");
            if ($ul) { $ul->bind_param('ssds', $newDate, $newFy, $newAmt, $newDesc); $ul->execute(); $ul->close(); }
        }
        $ul2 = $conn->prepare("UPDATE finance_ledger_entry SET entry_date=?, fy_label=?, amount=?, description=? WHERE ref_type='bank_transfer' AND ref_id=?");
        if ($ul2) { $ul2->bind_param('ssdsi', $newDate, $newFy, $newAmt, $newDesc, $id); $ul2->execute(); $ul2->close(); }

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
 * Admin removal of a bank transfer / charge / interest entry.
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

    $hasLedger = static function (mysqli $c, string $refType, int $refId, string $accountCode): bool {
        $s = $c->prepare('SELECT 1 FROM finance_ledger_entry WHERE ref_type = ? AND ref_id = ? AND account_code = ? LIMIT 1');
        if (!$s) return false;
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
            $cs = $conn->prepare("SELECT COALESCE(SUM(line_total), 0) FROM finance_invoice_line WHERE invoice_id = ? AND line_type IN ('census_scout','census_leader')");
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
            $storedSettled = round((float) $cn['settled_amount'], 2);
            $expectedStatus = ($actualSettled + 0.005 >= $amt) ? 'settled' : 'open';
            if (abs($actualSettled - $storedSettled) >= 0.01 || (string) $cn['status'] !== $expectedStatus) {
                $fixed = false;
                if ($apply) {
                    $u = $conn->prepare('UPDATE finance_credit_note SET settled_amount=?, status=? WHERE id=?');
                    if ($u) { $u->bind_param('dsi', $actualSettled, $expectedStatus, $id); $fixed = $u->execute(); $u->close(); }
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
                    $fixed = (bool) $conn->query('DELETE FROM finance_ledger_entry WHERE id = ' . $eid);
                    if ($fixed) $fixedCount++;
                }
                $issues[] = [
                    'category' => 'Orphan Ledger',
                    'ref' => (string) $or['entry_no'],
                    'issue' => 'Orphaned ' . $rt . ' ledger entry on ' . $or['account_code'] . ' (' . finance_lkr($or['amount']) . ')',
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
