# Chart of Accounts (GAAP)

**Product:** Kalutara Scouts Data Portal — District Finance  
**Live UI:** `/pages/FinanceCoa.php` (Finance Hub → **Accounting** → Chart of Accounts; sub-tabs also open Journals and Trial balance)  
**Seeded by:** `ensure_finance_coa_schema()` → `finance_coa_seed_chart()` in `includes/finance_coa.php`  
**Updated:** 12 December 2026

This is the district’s multi-level GAAP chart. **Header** accounts (not postable) organise the tree; **postable** accounts receive journal lines. Existing day-book activity continues on the four operational accounts (`cash_on_hand`, `bank`, `due_to_nhq`, `due_to_creditors`) and is dual-written into COA journals until cutover. Cutover flag pills and controls are shown to **administrators**; other staff use the COA as a read/browse chart.

---

## How to read the list

| Column | Meaning |
| --- | --- |
| **Code** | Stable account number |
| **Name** | Display name in journals and trial balance |
| **Type** | `asset` · `liability` · `net_assets` · `income` · `expense` |
| **Normal** | Debit or credit normal balance |
| **Post** | Yes = journal lines allowed; No = grouping header only |
| **Ops map** | Links to the legacy ops ledger account (if any) |

### Cutover flags (Finance → Accounting → Chart of Accounts)

Stored as `info_settings` keys; UI: **Cutover flags** on `/pages/FinanceCoa.php`.

| Setting | Values | Meaning |
| --- | --- | --- |
| **Dual write** (`finance_coa_dual_write`) | `1` On (default) · `0` Off | When On, ops ledger posts also create balanced **bridge journals** in COA (`finance_coa_bridge_*`). When Off, automatic bridges stop. |
| **System of record** (`finance_coa_system_of_record`) | `0` Ops ledger (default) · `1` Chart of accounts | Which book is authoritative. Keep **Ops ledger** until openings + trial balance reconcile with ops, then switch to **Chart of accounts**. |

Recommended path: Dual write **On** + System of record **Ops** while validating → preview openings → apply openings after review → set System of record to **Chart of accounts** only when ready. Historical `finance_ledger_entry` rows are never deleted. SQL helpers: `sql/finance_coa_cutover_preview.sql`, `sql/finance_coa_cutover_apply.sql` (ROLLBACK by default).

---

## Full account list with descriptions

### Assets (1000)

| Code | Name | Type | Normal | Post | Ops map | Description |
| --- | --- | --- | --- | --- | --- | --- |
| **1000** | Assets | asset | debit | No | — | Top-level asset header. |
| **1000-A** | Current assets | asset | debit | No | — | Groups cash, bank, inventory, GIT, and clearing. |
| **1010** | Cash on hand (district) | asset | debit | Yes | `cash_on_hand` | District till / undeposited cash from invoices, credit notes, and cash draws. |
| **1050** | Shop cash | asset | debit | Yes | — | Scout Shop till cash from POS cash tenders and drawer float. |
| **1110** | District bank | asset | debit | Yes | `bank` | District scout bank account (deposits, draws, charges, interest, bank vouchers). |
| **1150** | Shop bank | asset | debit | Yes | — | Shop bank / safe deposits and shop-bank POS tenders. |
| **1200** | Inventory (programme) | asset | debit | Yes | — | Non-shop consumable stock held for programme use. |
| **1250** | Shop inventory | asset | debit | Yes | — | Merchandise stock for Scout Shop sales (COGS credits this). |
| **1280** | Goods in transit | asset | debit | Yes | — | Purchased goods shipped but not yet received (GIT). |
| **1290** | GRN clearing | asset | debit | Yes | — | Temporary clearing: GRN debits inventory / credits clearing; supplier invoice clears clearing into AP. |
| **1500** | Fixed assets | asset | debit | No | — | Header for property & equipment and contra depreciation. |
| **1510** | Property & equipment | asset | debit | Yes | — | Cost of fixed assets (purchase / capitalise from PO). |
| **1590** | Accumulated depreciation | asset | credit | Yes | — | Contra-asset; credited by periodic depreciation runs. |

### Liabilities (2000)

| Code | Name | Type | Normal | Post | Ops map | Description |
| --- | --- | --- | --- | --- | --- | --- |
| **2000** | Liabilities | liability | credit | No | — | Top-level liability header. |
| **2010** | Due to NHQ (census) | liability | credit | Yes | `due_to_nhq` | Custodial census collections held for remittance to National Headquarters. |
| **2110** | Due to creditors (staff) | liability | credit | Yes | `due_to_creditors` | Staff personal cash advances (credit notes) awaiting settlement. |
| **2200** | Accounts payable (suppliers) | liability | credit | Yes | — | Amounts owed to trade suppliers after matched invoices are posted. |

### Net assets (3000)

| Code | Name | Type | Normal | Post | Ops map | Description |
| --- | --- | --- | --- | --- | --- | --- |
| **3000** | Net assets | net_assets | credit | No | — | Equity / fund balances header (non-profit). |
| **3010** | Unrestricted net assets | net_assets | credit | Yes | — | District unrestricted fund; opening plug and residual bridge counterpart. |
| **3100** | Shop net assets | net_assets | credit | Yes | — | Shop ring-fenced fund / retained shop result. |
| **3200** | Revaluation surplus | net_assets | credit | Yes | — | IFRS-style upward revaluation of eligible fixed assets. |

### Income (4000)

| Code | Name | Type | Normal | Post | Ops map | Description |
| --- | --- | --- | --- | --- | --- | --- |
| **4000** | Income | income | credit | No | — | Income header. |
| **4100** | Donations | income | credit | Yes | — | Donor / well-wisher receipts (non-census). |
| **4150** | Other deposits income | income | credit | Yes | — | Other cash deposits not classified as donation or census. |
| **4180** | Bank interest | income | credit | Yes | — | Interest credited to the district bank. |
| **4200** | Shop sales | income | credit | Yes | — | Scout Shop sales **net of discounts**. |

### Expenses (5000)

| Code | Name | Type | Normal | Post | Ops map | Description |
| --- | --- | --- | --- | --- | --- | --- |
| **5000** | Expenses | expense | debit | No | — | Expense header. |
| **5100** | Bank charges | expense | debit | Yes | — | Bank fees and service charges. |
| **5150** | Programme expenses | expense | debit | Yes | — | General district / programme spending (vouchers and related posts). |
| **5200** | Shop cost of goods sold | expense | debit | Yes | — | Cost of items sold in the Scout Shop (qty × unit cost). |
| **5210** | Shop operating expense | expense | debit | Yes | — | Non-COGS shop costs (delivery fees booked as expense, etc.). |
| **5300** | Depreciation expense | expense | debit | Yes | — | Periodic depreciation of fixed assets. |
| **5400** | Purchase price variance | expense | debit | Yes | — | Difference when supplier invoice cost ≠ GRN / PO cost (within match rules). |

---

## Typical journal patterns

| Event | Debit | Credit |
| --- | --- | --- |
| Cash → bank deposit | 1110 District bank | 1010 Cash on hand |
| Bank → cash draw | 1010 Cash on hand | 1110 District bank |
| Bank charge | 5100 Bank charges | 1110 District bank |
| Bank interest | 1110 District bank | 4180 Bank interest |
| GRN (receive stock) | 1200 / 1250 / 1510 | 1290 GRN clearing |
| Supplier invoice (matched) | 1290 GRN clearing (+ 5400 variance if any) | 2200 AP suppliers |
| Pay AP (cash/bank/cheque) | 2200 AP suppliers | 1010 / 1110 / cheque clearing path |
| Shop sale (net) | 1050 Shop cash (or 1150 / cheque) | 4200 Shop sales |
| Shop COGS | 5200 Shop COGS | 1250 Shop inventory |
| Depreciation run | 5300 Depreciation expense | 1590 Accum. depreciation |
| Asset revaluation surplus | 1510 Property & equipment | 3200 Revaluation surplus |

---

## Related screens & scripts

| Item | Path |
| --- | --- |
| Chart of Accounts + cutover flags | `/pages/FinanceCoa.php` |
| Manual journals | `/pages/FinanceJournal.php` |
| Trial balance | `/pages/FinanceTrialBalance.php` |
| Preview cutover (read-only SQL) | `sql/finance_coa_cutover_preview.sql` |
| Apply cutover (ROLLBACK by default) | `sql/finance_coa_cutover_apply.sql` |
| ERP integrity checks | `sql/finance_erp_integrity_check.sql` |
| Operator guide | [`USER_GUIDE.md`](USER_GUIDE.md) §13 |
