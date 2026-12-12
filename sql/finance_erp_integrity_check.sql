-- =============================================================================
-- Finance ERP integrity CHECK (read-only) — COA / cheques / procurement / shop
-- Database: kalutar1_info
-- Safe to run anytime. Does NOT modify data.
-- =============================================================================

-- COA: unbalanced posted journals
SELECT j.id, j.journal_no,
       ROUND(SUM(l.debit),2) AS debit,
       ROUND(SUM(l.credit),2) AS credit
FROM finance_journal j
JOIN finance_journal_line l ON l.journal_id = j.id
WHERE j.status = 'posted'
GROUP BY j.id, j.journal_no
HAVING ABS(SUM(l.debit)-SUM(l.credit)) >= 0.01;

-- Cheques: issued without amount / book
SELECT c.id, c.cheque_no, c.status, c.amount, c.book_id
FROM finance_cheque c
WHERE c.status = 'issued' AND (c.amount IS NULL OR c.amount <= 0 OR c.book_id IS NULL);

-- Inventory: negative on-hand
SELECT id, sku, name, qty_on_hand
FROM finance_inventory_item
WHERE is_active = 1 AND qty_on_hand < -0.0005;

-- PO over-receive
SELECT pl.id, pl.po_id, pl.qty_ordered, pl.qty_received
FROM finance_po_line pl
WHERE pl.qty_received > pl.qty_ordered + 0.0005;

-- Open GIT older than 90 days
SELECT g.id, g.po_id, g.qty, g.shipped_on, g.status
FROM finance_git g
WHERE g.status = 'in_transit'
  AND g.shipped_on < DATE_SUB(CURDATE(), INTERVAL 90 DAY);

-- Supplier invoices posted without journal
SELECT id, doc_no, supplier_invoice_no, status, total, journal_id
FROM finance_supplier_invoice
WHERE status = 'posted' AND (journal_id IS NULL OR journal_id = 0);

-- Shop: open POS sessions (informational)
SELECT s.id, s.session_no, s.cashier_id, s.business_date, s.status
FROM shop_pos_session s
WHERE s.status = 'open';

-- Shop sales missing sale/COGS journal refs (informational)
SELECT id, bill_no, total, cogs_total, tender, journal_sale_id, journal_cogs_id
FROM shop_sale
WHERE status = 'posted'
  AND (journal_sale_id IS NULL OR (cogs_total > 0.009 AND journal_cogs_id IS NULL));

-- Deliveries pending / in flight
SELECT d.id, d.order_id, d.status, o.fulfilment, o.status AS order_status
FROM shop_delivery d
JOIN shop_order o ON o.id = d.order_id
WHERE d.status IN ('pending','dispatched');
