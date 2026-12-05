# District census and professional finance module

**Status:** Implemented in application code (`includes/finance.php`, `includes/census.php`, Finance pages). Schema is created by `ensure_finance_schema()` on first Finance page load.  
**Product:** Kalutara Scouts Data Portal (`info.kalutarascouts.lk`)  
**Database:** `kalutar1_info` (writes); `kalutar1_wdb` read-only for leaders  
**Operator guide:** [`USER_GUIDE.md`](USER_GUIDE.md) §13 (Finance module)  
**Updated:** 5 December 2026  

## Overview

Professional district finance module covering:

- Census fees for **scouts** and **leaders** (separate ledgers and fee schedules)
- Numbered **invoices** / receipts (individual and bulk) with print-to-PDF
- **Cash on hand** and **district bank**, with census funds tracked as **due to NHQ** (custodial liability) until remitted
- Collect → deposit/hold in district bank → mark collection finished → dual-approved withdraw → **pay NHQ** with **payment voucher**
- Monthly **bank reconciliation**, immutable ledger (corrections by reversing entries only), dual-control approvals
- Financial year open/close, annual and current-status reports/exports
- Integrity sync of scout `membership_year` from paid census
- Dedicated **Finance** area under Administration — **not** on the common dashboard

## Research basis (trusted sources)

The controls below are adapted for a small district Scout association from public guidance used by charities and public bodies. They fill gaps that a simple “cash + bank + invoices” design would leave open.

| Practice | Why it matters here | Sources |
|----------|---------------------|---------|
| **Segregation of duties** — no one person handles a transaction end-to-end (custody vs recording vs authorization vs independent oversight) | Collector issues invoices; different person authorizes payouts; DC approves; a fourth role reconciles the bank | [Oregon DOJ — Financial Control Recommendations for Small Nonprofits](https://www.doj.state.or.us/charitable-activities/laws-guides-for-charities/financial-control-recommendations-small-nonprofits/); [National Council of Nonprofits — Internal Controls](https://www.councilofnonprofits.org/running-nonprofit/administration-and-financial-management/internal-controls-nonprofits); [HeadStart.gov — Cash disbursement controls](https://headstart.gov/fiscal-management/article/what-internal-controls-are-needed-cash-disbursement) |
| **Prenumbered receipts / invoices**; receipt for every cash take; deposit promptly; verify deposit = collection | Prevents skimming and “cash drawer” loss; undeposited cash must be visible | Oregon DOJ; NCN / NAO financial management self-assessment (prenumbered multi-copy receipts, dual cash count) |
| **Disbursements need prior authorization, supporting docs, dual control; avoid undocumented cash payouts** | Matches our authorize → DC approve → voucher flow | Oregon DOJ; HeadStart.gov; [Georgia SAO payment process](https://sao.georgia.gov/document/document/bp-payment-process-11-15-2022/download) |
| **Payment voucher examination** — unique voucher no., correct payee/amount, support attached, prevent duplicate pay, adequate unexpended balance | Formal voucher register + print layout + link to withdrawal/NHQ remittance | [US State Dept 4 FAM 420 Voucher Examination](https://fam.state.gov/fam/04fam/04fam0420.html); New Mexico Model Accounting Practices (payment vouchers); CRS ICS accounting & record-keeping guide |
| **Monthly bank reconciliation by someone who does not issue payments**; retain reconciliations | Detects missing deposits, altered payouts, bank errors | Oregon DOJ; [CRS ICS bank reconciliation annex](https://ics.crs.org/sites/default/files/SolutionPackages/annex_4_bank_reconciliation.pdf); [SF.gov guide for small nonprofits](https://www.sf.gov/sites/default/files/2022-05/6569-Guide%20to%20financial%20controls%20and%20policies%20for%20small%20nonprofits.pdf) |
| **Agency / amounts held for others** — census cash is not unrestricted district income; track **due to NHQ** until remitted | Stops “borrowing” census money for local spend without visibility; reports show liability outstanding | Nonprofit fund / fiduciary concepts ([CompassPoint Intro to Nonprofit Finance](https://www.compasspoint.org/sites/default/files/documents/MANUAL_IntroNPFinance_SE_Nov2018.pdf); PwC NFP restricted/purpose resources) — applied here as **custodial “Due to NHQ”**, not full GAAP donor-restriction reporting |
| **Complete audit trail; payments only from approved vouchers; corrections documented** | Immutable ledger + finance_audit_log + void-with-reason | CRS ICS how-to guide on accounting and record keeping |

These sources are policy/practice guides (state charity regulators, NCN, US federal/state fiscal manuals, NGO finance toolkits). They are **not** Sri Lanka Scout Association regulations; district standing orders may tighten further.

## Implementation todos

1. ~~Schema: fees, payments, invoices, cash/bank, **due_to_nhq liability**, vouchers, NHQ remittance, collection period, FY, bank recon, roles~~
2. ~~`includes/census.php` + `includes/finance.php` (invoices, vouchers, liability postings, NHQ, approvals, recon, FY, reports)~~
3. ~~Integrity: sync scout `membership_year` from last paid census; preserve for inactive/aged-out~~
4. ~~Invoice create (individual + bulk), donations, print invoice/receipt~~
5. ~~Cash/bank deposit; withdrawal + NHQ pay after collection finished; payment voucher print; self-approval blocks~~
6. ~~Census collection open/finish; gate NHQ remittance; Due to NHQ reports~~
7. ~~Monthly bank reconciliation UI + independent reviewer~~
8. ~~Finance hub — status, annual FY, liability aging, CSV/print (not dashboard)~~
9. ~~Scout paid/unpaid filter; report/profile badges; MyProfile history~~
10. ~~Update `docs/SRS.md`, `docs/spec.md`, and operator `docs/USER_GUIDE.md`~~
11. ~~Shared form validation / LKR money inputs (`js/finance-forms.js`); opening-balance persistence on Finance settings~~
12. ~~District Official module ops vs Admin on Staff access; finance capability sync~~

## Gaps filled (defaults)

- **Financial year (FY):** admin sets **year-end month** (default **December**). Opening/closing cash, bank, and **due-to-NHQ** balances stored per FY.
- **Accounting model (simple fund split, not full double-entry COA):**
  - Assets: `cash_on_hand`, `bank`
  - Liability: `due_to_nhq` (census collections not yet remitted)
  - Unrestricted district activity: donations and other income increase cash without increasing `due_to_nhq`
  - Census invoice lines: increase cash **and** increase `due_to_nhq`
  - Bank deposit: cash ↓, bank ↑ (liability unchanged — money still owed to NHQ)
  - NHQ remittance (approved): bank ↓, `due_to_nhq` ↓; payment voucher issued
  - General withdrawal (non-NHQ): only from bank amounts **not** reserved as due to NHQ, or admin must confirm “use unrestricted / donation funds”; system warns if bank balance minus due_to_nhq would go negative
- **Census money flow:** Collect → cash → may deposit to district bank while collection **open** → admin marks collection **finished** → dual-approved NHQ payment + voucher. Donations excluded from NHQ liability.
- **Census collection status:** `open` | `finished` per year; admin finish/reopen with reason.
- **NHQ remittance:** suggested = outstanding `due_to_nhq` for that census year; partial remit OK with note; over-remit blocked.
- **Segregation (enforced in software where possible):**
  - Requester **cannot** authorize or DC-approve their own withdrawal
  - Authorizer **cannot** also be the sole DC approver on the same voucher (Admin override logged as exception)
  - Bank reconciliation preparer should be a user **without** collector deposit rights when possible; reviewer must be different from preparer
- **Prompt deposit policy:** Finance hub shows **undeposited cash** and days since oldest undeposited receipt; default soft warning after **3** business days (configurable).
- **Corrections:** never delete ledger rows; use **reversing adjustment** entries with reason (CRS / audit practice).
- **Document retention:** invoices, vouchers, remittances, bank reconciliations retained in DB indefinitely for v1 (policy note: recommend ≥ 7 years for external audit).
- **Roles:** Collector / Authorizer / DC Approver / Reconciler (flag) / Administrator — as before, via `finance_staff_capability`.
- **Invoice / voucher numbers:** `KS-INV-{YYYY}-{#####}`, `KS-PV-{YYYY}-{#####}` — unique, never reused; voids keep number (duplicate-payment prevention).
- **Payment voucher minimum content (FAM / SAO-aligned):** unique number; date; payee name; amount figures + words; purpose; supporting reference (census year, remittance id, withdrawal id); auth + DC signature blocks; statement that payment is a valid obligation; status issued/void.
- **PDF:** print CSS → browser Save as PDF.
- **Currency:** LKR `DECIMAL(12,2)`.
- **Self-dealing block + audit log** on every money event.
- **Finance UI:** not on the common dashboard.

## Architecture

```mermaid
flowchart TB
  subgraph collect [Collection]
    inv[Prenumbered invoice]
    cashIn[Cash on hand]
    liability[Due to NHQ liability]
  end
  subgraph hold [Hold while collecting]
    deposit[Deposit to district bank]
    bankBal[Bank]
  end
  subgraph remit [After collection finished]
    nhqReq[NHQ payment request]
    auth[Authorizer]
    dc[DC approve]
    voucher[Payment voucher]
    remittance[NHQ remittance]
  end
  subgraph oversight [Oversight]
    recon[Monthly bank reconciliation]
    reports[Finance reports]
  end
  inv --> cashIn
  inv --> liability
  cashIn --> deposit
  deposit --> bankBal
  nhqReq --> auth --> dc
  dc --> bankBal
  dc --> liability
  dc --> voucher
  dc --> remittance
  bankBal --> recon
  liability --> reports
  voucher --> reports
```

**Posting rules (conceptual)**

| Event | Cash | Bank | Due to NHQ |
|-------|------|------|------------|
| Census invoice collected | + | — | + |
| Donation / other invoice | + | — | — |
| Deposit cash → bank | − | + | — |
| Approved NHQ remittance | — | − | − |
| Approved general withdrawal | — | − | — (only if unrestricted headroom) |
| Reversing adjustment | ± | ± | ± | as documented |

## Data model (`kalutar1_info`)

### Settings

- `census_year`, `finance_fy_end_month`
- `finance_census_officer_wdb_user_id`, `finance_census_officer_name` (from district official), `finance_census_officer_title`
- `finance_bank_name`, `finance_bank_branch`, `finance_bank_account_name`, `finance_bank_account_no`, `finance_bank_notes`
- `finance_nhq_payee_name`, `finance_nhq_payee_details`
- `finance_undeposited_warn_days` (default 3)
- `finance_retention_note` (display-only policy text)

### Fees and collection

- `census_fee`, `census_fee_history`
- `census_collection_period` — open/finished + audit fields

### Invoices

- `finance_invoice`, `finance_invoice_line` (as before)

### Census payment ledgers

- `scout_census_payment`, `leader_census_payment` — UNIQUE per person per year; invoice links

### Accounts and ledger

- `finance_account` — codes: `cash_on_hand`, `bank`, **`due_to_nhq`** (liability; balance = amount still owed)
- `finance_fy` — opening/closing for cash, bank, due_to_nhq
- `finance_ledger_entry` — immutable; `account_code`; `direction`; `amount`; `balance_after`; `entry_type` includes `invoice_receipt`, `bank_deposit`, `bank_withdrawal`, `nhq_payment`, `opening`, **`reversal`**, `adjustment`; optional `reverses_entry_id`
- `finance_bank_transfer` — cash→bank; purpose required; optional second-person confirm flag
- `finance_withdrawal` — `purpose_type` `general`|`nhq_census`|`other_payment`; dual approval; **block same user** on request+auth or request+approve; `voucher_id` on approve

### Payment vouchers

- `finance_payment_voucher` — full payee/purpose/amount_words/approval snapshots; links withdrawal + optional remittance; issued/void

### NHQ remittance

- `census_nhq_remittance` — census_year, amount, withdrawal_id, voucher_id

### Bank reconciliation

- `finance_bank_reconciliation`
  - `id`, `period_month`, `period_year`, `statement_date`, `statement_ending_balance`
  - `book_balance`, `cleared_deposits`, `cleared_withdrawals`, `outstanding_deposits`, `outstanding_withdrawals`, `adjusted_balance`
  - `status` `draft`|`submitted`|`reviewed`
  - `prepared_by`, `prepared_at`, `reviewed_by`, `reviewed_at`, `notes`
- `finance_bank_reconciliation_line` — optional tick of ledger entries cleared on statement

### Capability and audit

- `finance_staff_capability` — `collector`, `authorizer`, `dc_approver`, **`reconciler`**
- `finance_audit_log` — append-only

## Access rules (summary)

Finance is **district staff only** (access level `district` or administrator). Group scout leaders and Badge Secretary alone cannot open Finance. Within district staff, a `finance_staff_capability` role is also required (except administrators).

| Action | Who |
|--------|-----|
| Settings, finish/reopen census, void docs, close FY | Administrator |
| Create / change district bank account details | **ADC Admin only** (password re-auth + audit log) |
| Census officer (invoice signature) | Selected from district officials with a system account; auto-granted collector |
| Invoice, bulk collect, donation, bank deposit | District + Collector (or Admin) |
| Request withdrawal / NHQ pay | District + Collector (or Admin); NHQ only if collection finished |
| Authorize | District + Authorizer (or Admin); **not** the requester |
| DC approve → bank + voucher | District + DC Approver (or Admin); **not** the requester; prefer ≠ authorizer |
| Prepare bank reconciliation | District + Reconciler (or Admin) |
| Review bank reconciliation | District + Authorizer (or Admin); **≠** preparer |
| Reports / print invoice & voucher | District + any finance capability (or Admin) |

## Integrity

Scout `membership_year` = max paid census year from `scout_census_payment`; never invent current year without payment; aged-out/inactive keep last paid. Sync on invoice issue.

## Application code

- `includes/census.php` — fees, collection period, resolve regs (`OLD_Reg_No`), unpaid, due-to-NHQ helpers
- `includes/finance.php` — FY, invoices, vouchers, postings (incl. liability), deposits, withdrawals/NHQ, self-approval guards, reversals, reconciliation, reports
- SQL in `sql/kalutar1_info.sql` + `ensure_*` schema

### Withdrawal state machine

`draft` → `pending_auth` → `authorized` → `pending_dc` → `approved` (bank + due_to_nhq if NHQ + **payment voucher**)  
Reject / cancel without ledger impact.

## Pages (Finance area — not dashboard)

| Page | Purpose |
|------|--------|
| `Finance.php` | Hub: cash, bank, **due to NHQ**, undeposited aging, collection status, pending approvals |
| `FinanceBankAccount.php` | District bank, branch, cash / authorise / approve officers |
| `FinanceSettings.php` | FY, census officer label, NHQ payee, warn days |
| `CensusFees.php` / `CensusCollection.php` | Fees; open/finish collection |
| `InvoiceCreate.php` / `CensusBulkCollect.php` | Individual + bulk CSV template download / upload |
| `InvoiceView.php` / `InvoicePrint.php` | Invoice / receipt print |
| `CensusUnpaid.php` | Unpaid scouts / leaders |
| `FinanceCashBank.php` | Cash, bank, deposit, ledger |
| `FinanceWithdrawals.php` | General + Pay NHQ queues |
| `PaymentVoucherView.php` / `PaymentVoucherPrint.php` | Professional voucher print/sign |
| `FinanceBankRecon.php` | Monthly reconciliation prepare/review |
| `FinanceReportAnnual.php` / `FinanceReportStatus.php` | Annual + current status; include liability & voucher register |
| Scout roster / MyProfile | Paid badges / history |

## Reports content

**Current status:** cash, bank, due to NHQ (by census year), unrestricted headroom (`bank − due_to_nhq` floored at 0 for warning), undeposited cash, pending vouchers/approvals, paid/unpaid census counts.

**Annual FY:** opening/closing all three balances; receipts by type; deposits; withdrawals; NHQ remittances; voucher register; reconciliation completion checklist; approval audit. CSV + print.

**Receipts & payments statement** (period): standard small-org layout for DC/board packs.

## Audit

- Every money event → `finance_audit_log`
- Vouchers retain auth/approve snapshots
- Collection finish/reopen, voids, reversals, recon review logged

## Implementation order

1. Schema + helpers + capabilities (+ due_to_nhq account)
2. Fees, FY, opening balances including liability
3. Invoices + bulk + print + census sync + integrity
4. Cash/bank deposit + undeposited aging
5. Collection finish + NHQ remittance path + unrestricted headroom checks
6. Payment vouchers on approve + print
7. Bank reconciliation
8. Finance hub + annual/status/receipts-payments reports
9. Roster/MyProfile + `docs/SRS.md` / `docs/spec.md` / `docs/USER_GUIDE.md`

## Operator quick reference

See **[`USER_GUIDE.md`](USER_GUIDE.md) §13** for step-by-step screens: fees, unpaid, invoices, bulk collect, cash/bank, withdrawals, vouchers, recon, reports, bank account, settings, and collection finish.

Amounts display as **LKR** with two decimals; money inputs reject letters and allow at most two decimal places. Opening balances on Finance settings default to the current FY label and reload after save.

## Out of scope (v1)

- Payment gateway / online pay  
- Multi-bank accounts / NHQ bank API  
- Full GAAP chart of accounts / audited financial statements package  
- Cheque stock register / bank file import  
- Server-side PDF engine (print-to-PDF first)  
- Finance widgets on the common dashboard  
- Writes to `kalutar1_wdb`
