-- =============================================================================
-- COA cutover PREVIEW (read-only)
-- Database: kalutar1_info
-- Does NOT modify data. Compare ops four-account balances vs COA trial balance.
-- Cutover flag finance_coa_system_of_record stays OFF until apply script + UI.
-- =============================================================================

-- 1) Ops account cached balances
SELECT code, name, current_balance
FROM finance_account
WHERE code IN ('cash_on_hand','bank','due_to_nhq','due_to_creditors')
ORDER BY code;

-- 2) Ops ledger net (should match cached)
SELECT
  a.code,
  a.current_balance AS cached,
  COALESCE(SUM(CASE WHEN e.direction = 'in' THEN e.amount ELSE -e.amount END), 0) AS ledger_net,
  ROUND(a.current_balance - COALESCE(SUM(CASE WHEN e.direction = 'in' THEN e.amount ELSE -e.amount END), 0), 2) AS difference
FROM finance_account a
LEFT JOIN finance_ledger_entry e ON e.account_code = a.code
WHERE a.code IN ('cash_on_hand','bank','due_to_nhq','due_to_creditors')
GROUP BY a.code, a.current_balance
ORDER BY a.code;

-- 3) Mapped COA balances (debit − credit) for ops-mapped accounts
SELECT
  c.code AS coa_code,
  c.name,
  c.maps_ops_code,
  ROUND(COALESCE(SUM(l.debit),0) - COALESCE(SUM(l.credit),0), 2) AS coa_balance
FROM finance_coa_account c
LEFT JOIN finance_journal_line l ON l.coa_code = c.code
LEFT JOIN finance_journal j ON j.id = l.journal_id AND j.status = 'posted'
WHERE c.maps_ops_code IS NOT NULL
GROUP BY c.code, c.name, c.maps_ops_code
ORDER BY c.code;

-- 4) Dual-write / system-of-record settings
SELECT setting_key, setting_value
FROM info_settings
WHERE setting_key IN ('finance_coa_dual_write','finance_coa_system_of_record')
ORDER BY setting_key;

-- 5) Unbalanced journals (should be empty)
SELECT j.id, j.journal_no, j.journal_date,
       ROUND(SUM(l.debit),2) AS debit,
       ROUND(SUM(l.credit),2) AS credit,
       ROUND(SUM(l.debit)-SUM(l.credit),2) AS diff
FROM finance_journal j
JOIN finance_journal_line l ON l.journal_id = j.id
WHERE j.status = 'posted'
GROUP BY j.id, j.journal_no, j.journal_date
HAVING ABS(SUM(l.debit)-SUM(l.credit)) >= 0.01
ORDER BY j.id;

-- 6) Historical ops ledger row count (archive — never truncate)
SELECT COUNT(*) AS ops_ledger_rows FROM finance_ledger_entry;
