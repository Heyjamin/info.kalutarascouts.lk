-- =============================================================================
-- Finance credit-note RECONCILE (optional, manual)
-- Database: kalutar1_info
--
-- 1) Run the preview SELECT first and review rows.
-- 2) Only then uncomment the UPDATE block and run it in a transaction.
-- 3) Prefer FinanceIntegrity.php dry-run → apply after deploying PHP fixes.
--
-- This script NEVER truncates tables and does NOT delete ledger rows.
-- It only realigns amount_outstanding + status from approved settlements.
-- =============================================================================

START TRANSACTION;

-- Preview mismatches (run alone first if preferred)
SELECT
  cn.id,
  cn.credit_no,
  cn.amount,
  cn.amount_outstanding AS before_outstanding,
  ROUND(GREATEST(0, cn.amount - COALESCE(settled.actual_settled, 0)), 2) AS after_outstanding,
  cn.status AS before_status,
  CASE
    WHEN ROUND(GREATEST(0, cn.amount - COALESCE(settled.actual_settled, 0)), 2) <= 0.009 THEN 'settled'
    WHEN COALESCE(settled.actual_settled, 0) > 0.009 THEN 'partially_settled'
    ELSE 'open'
  END AS after_status,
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

-- ---------------------------------------------------------------------------
-- APPLY (uncomment to run). Keeps void notes untouched.
-- ---------------------------------------------------------------------------
/*
UPDATE finance_credit_note cn
LEFT JOIN (
  SELECT credit_note_id, ROUND(SUM(amount), 2) AS actual_settled
  FROM finance_withdrawal
  WHERE status = 'approved' AND purpose_type = 'staff_credit_settle' AND credit_note_id IS NOT NULL
  GROUP BY credit_note_id
) settled ON settled.credit_note_id = cn.id
SET
  cn.amount_outstanding = ROUND(GREATEST(0, cn.amount - COALESCE(settled.actual_settled, 0)), 2),
  cn.status = CASE
    WHEN ROUND(GREATEST(0, cn.amount - COALESCE(settled.actual_settled, 0)), 2) <= 0.009 THEN 'settled'
    WHEN COALESCE(settled.actual_settled, 0) > 0.009 THEN 'partially_settled'
    ELSE 'open'
  END
WHERE cn.status <> 'void'
  AND (
    ABS(cn.amount_outstanding - GREATEST(0, cn.amount - COALESCE(settled.actual_settled, 0))) >= 0.01
    OR cn.status <> CASE
      WHEN ROUND(GREATEST(0, cn.amount - COALESCE(settled.actual_settled, 0)), 2) <= 0.009 THEN 'settled'
      WHEN COALESCE(settled.actual_settled, 0) > 0.009 THEN 'partially_settled'
      ELSE 'open'
    END
  );

SELECT ROW_COUNT() AS credit_notes_updated;
*/

-- Default: roll back so a careless full-file run does not write changes.
-- After reviewing, uncomment APPLY, change to COMMIT, and re-run.
ROLLBACK;
