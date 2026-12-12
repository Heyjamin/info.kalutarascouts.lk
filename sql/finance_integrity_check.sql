-- =============================================================================
-- Finance integrity CHECK (read-only)
-- Database: kalutar1_info
-- Safe to run anytime. Does NOT modify data.
-- Review results, then use FinanceIntegrity.php dry-run / apply, or
-- sql/finance_reconcile_credit_notes.sql for targeted credit-note repairs.
-- =============================================================================

-- 1) Account cached balances vs ledger sums
SELECT
  a.code,
  a.name,
  a.current_balance AS cached_balance,
  COALESCE(SUM(CASE WHEN e.direction = 'in' THEN e.amount ELSE -e.amount END), 0) AS ledger_net,
  ROUND(a.current_balance - COALESCE(SUM(CASE WHEN e.direction = 'in' THEN e.amount ELSE -e.amount END), 0), 2) AS difference
FROM finance_account a
LEFT JOIN finance_ledger_entry e ON e.account_code = a.code
GROUP BY a.code, a.name, a.current_balance
ORDER BY a.code;

-- 2) Issued invoices missing cash receipt posts
SELECT i.id, i.invoice_no, i.invoice_date, i.total, i.status
FROM finance_invoice i
LEFT JOIN finance_ledger_entry e
  ON e.ref_type = 'invoice' AND e.ref_id = i.id
 AND e.account_code = 'cash_on_hand' AND e.entry_type = 'invoice_receipt'
WHERE i.status = 'issued'
  AND i.total > 0.009
  AND e.id IS NULL
ORDER BY i.id;

-- 3) Non-void credit notes missing cash or creditors posts
SELECT cn.id, cn.credit_no, cn.credit_date, cn.amount, cn.amount_outstanding, cn.status,
       COALESCE(c.cash_posts, 0) AS cash_posts,
       COALESCE(l.creditor_posts, 0) AS creditor_posts
FROM finance_credit_note cn
LEFT JOIN (
  SELECT ref_id, COUNT(*) AS cash_posts
  FROM finance_ledger_entry
  WHERE ref_type = 'credit_note' AND account_code = 'cash_on_hand' AND entry_type = 'staff_credit'
  GROUP BY ref_id
) c ON c.ref_id = cn.id
LEFT JOIN (
  SELECT ref_id, COUNT(*) AS creditor_posts
  FROM finance_ledger_entry
  WHERE ref_type = 'credit_note' AND account_code = 'due_to_creditors' AND entry_type = 'staff_credit'
  GROUP BY ref_id
) l ON l.ref_id = cn.id
WHERE cn.status IN ('open', 'partially_settled', 'settled')
  AND (COALESCE(c.cash_posts, 0) = 0 OR COALESCE(l.creditor_posts, 0) = 0)
ORDER BY cn.id;

-- 4) Credit note outstanding vs approved settlements
SELECT
  cn.id,
  cn.credit_no,
  cn.amount,
  cn.amount_outstanding AS stored_outstanding,
  ROUND(GREATEST(0, cn.amount - COALESCE(settled.actual_settled, 0)), 2) AS expected_outstanding,
  cn.status AS stored_status,
  CASE
    WHEN ROUND(GREATEST(0, cn.amount - COALESCE(settled.actual_settled, 0)), 2) <= 0.009 THEN 'settled'
    WHEN COALESCE(settled.actual_settled, 0) > 0.009 THEN 'partially_settled'
    ELSE 'open'
  END AS expected_status,
  COALESCE(settled.actual_settled, 0) AS approved_settled
FROM finance_credit_note cn
LEFT JOIN (
  SELECT credit_note_id, ROUND(SUM(amount), 2) AS actual_settled
  FROM finance_withdrawal
  WHERE status = 'approved' AND purpose_type = 'staff_credit_settle' AND credit_note_id IS NOT NULL
  GROUP BY credit_note_id
) settled ON settled.credit_note_id = cn.id
WHERE cn.status <> 'void'
  AND (
    ABS(cn.amount_outstanding - GREATEST(0, cn.amount - COALESCE(settled.actual_settled, 0))) >= 0.01
    OR cn.status <> CASE
      WHEN ROUND(GREATEST(0, cn.amount - COALESCE(settled.actual_settled, 0)), 2) <= 0.009 THEN 'settled'
      WHEN COALESCE(settled.actual_settled, 0) > 0.009 THEN 'partially_settled'
      ELSE 'open'
    END
  )
ORDER BY cn.id;

-- 5) Approved NHQ withdrawals missing remittance rows
SELECT w.id, pv.voucher_no, w.request_date, w.amount, w.census_year
FROM finance_withdrawal w
LEFT JOIN finance_payment_voucher pv ON pv.withdrawal_id = w.id
LEFT JOIN census_nhq_remittance r ON r.withdrawal_id = w.id
WHERE w.status = 'approved'
  AND w.purpose_type = 'nhq_census'
  AND r.id IS NULL
ORDER BY w.id;

-- 6) Orphan ledger rows (ref document missing)
SELECT e.id, e.entry_no, e.entry_date, e.account_code, e.entry_type, e.ref_type, e.ref_id, e.amount, e.description
FROM finance_ledger_entry e
WHERE e.ref_type = 'invoice' AND e.ref_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM finance_invoice i WHERE i.id = e.ref_id)
UNION ALL
SELECT e.id, e.entry_no, e.entry_date, e.account_code, e.entry_type, e.ref_type, e.ref_id, e.amount, e.description
FROM finance_ledger_entry e
WHERE e.ref_type = 'credit_note' AND e.ref_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM finance_credit_note cn WHERE cn.id = e.ref_id)
UNION ALL
SELECT e.id, e.entry_no, e.entry_date, e.account_code, e.entry_type, e.ref_type, e.ref_id, e.amount, e.description
FROM finance_ledger_entry e
WHERE e.ref_type = 'withdrawal' AND e.ref_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM finance_withdrawal w WHERE w.id = e.ref_id)
ORDER BY id;

-- 7) Optional additive column presence (creditors FY opening)
SELECT COLUMN_NAME, COLUMN_TYPE, COLUMN_DEFAULT
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'finance_fy'
  AND COLUMN_NAME IN ('opening_due_to_creditors', 'closing_due_to_creditors');
