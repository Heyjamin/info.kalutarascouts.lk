# District census and professional finance module

**Status:** Implemented in application code (`includes/finance.php`, `includes/census.php`, Finance pages). Schema is created by `ensure_finance_schema()` on first Finance page load.  
**Product:** Kalutara Scouts Data Portal (`info.kalutarascouts.lk`)  
**Database:** `kalutar1_info` (writes); `kalutar1_wdb` read-only for leaders  
**Operator guide:** [`USER_GUIDE.md`](USER_GUIDE.md) §13 (Finance module)  
**Updated:** 6 December 2026  

## Overview

Professional district finance module covering:

- Census fees for **scouts** and **leaders** (separate ledgers and fee schedules)
- Numbered **invoices** / receipts (individual and bulk) with print-to-PDF
- **Cash on hand** and **district bank** kept separate
- Census funds tracked as **Due to NHQ** (custodial liability) until remitted
- **Staff credit notes** when officers advance personal cash into the till (**Due to creditors**)
- Collect / credit → spend from cash via dual-approved **payment voucher**; deposit or draw between cash and bank
- Monthly **bank reconciliation**, immutable ledger (corrections by reversing entries only), dual-control approvals
- Financial year open/close, annual and current-status reports/exports
- Integrity sync of scout `membership_year` from paid census
- Dedicated **Finance** area under Administration — **not** on the common dashboard

## Research basis (trusted sources)

The controls below are adapted for a small district Scout association from public guidance used by charities and public bodies. They fill gaps that a simple “cash + bank + invoices” design would leave open.

| Practice | Why it matters here | Sources |
|----------|---------------------|---------|
| **Segregation of duties** — no one person handles a transaction end-to-end | Collector issues invoices/credits; different person authorizes payouts; DC approves; reconciler matches the bank | Oregon DOJ / NCN internal controls; HeadStart cash disbursement controls |
| **Prenumbered receipts / invoices / credit notes**; deposit promptly | Prevents skimming; undeposited cash and creditor advances stay visible | Oregon DOJ; NCN / NAO financial management |
| **Disbursements need prior authorization, supporting docs, dual control** | Authorize → DC approve → voucher from **cash on hand** | Oregon DOJ; HeadStart.gov; Georgia SAO payment process |
| **Payment voucher examination** | Formal voucher register + print layout + payee audit + Received by payee | US State Dept 4 FAM 420; CRS ICS accounting guides |
| **Staff advances / amounts owed to others** | Personal cash into the till is a **liability** until reimbursed | Nonprofit fiduciary / payable concepts (CompassPoint NFP finance) |
| **Agency / amounts held for others** — census cash is not unrestricted income | **Due to NHQ** until remitted | CompassPoint / PwC NFP purpose resources (applied as custodial liability) |
| **Complete audit trail; payments only from approved vouchers** | Immutable ledger + finance_audit_log + void-with-reason | CRS ICS record-keeping |

## Gaps filled (defaults)

- **Financial year (FY):** admin sets **year-end month** (default **December**). Opening/closing cash, bank, and due-to-NHQ balances stored per FY.
- **Accounting model (simple fund split):**
  - Assets: `cash_on_hand`, `bank`
  - Liabilities: `due_to_nhq`, **`due_to_creditors`** (staff personal advances)
  - Census invoice: cash ↑ and due_to_nhq ↑
  - Donation / other invoice: cash ↑ only
  - Bank deposit: cash ↓, bank ↑
  - Cash draw from bank: bank ↓, cash ↑ (within bank − due_to_nhq headroom)
  - Staff credit note: cash ↑, due_to_creditors ↑ (`KS-CN-…`)
  - Payment voucher approve: cash ↓; NHQ also due_to_nhq ↓; settle credit also due_to_creditors ↓
- **Census money flow:** Collect → cash → may deposit to bank while collection **open** → finish collection → dual-approved NHQ payment from **cash** (draw from bank first if needed) + voucher.
- **Segregation:** requester ≠ authoriser ≠ DC approver on the same payment (admin override logged).
- **Document numbers:** `KS-INV-…`, `KS-PV-…`, `KS-CN-…` — unique; voids keep number.
- **Finance UI:** not on the common dashboard.

## Architecture

```mermaid
flowchart TB
  subgraph inflows [Inflows to cash]
    inv[Invoice]
    credit[Staff credit note]
    draw[Cash draw from bank]
  end
  subgraph bankFlow [Bank]
    deposit[Deposit cash to bank]
    bankBal[Bank]
  end
  subgraph payouts [Payments from cash]
    payReq[Payment request]
    auth[Authoriser]
    dc[DC approve]
    voucher[Payment voucher]
  end
  inv --> cashIn[Cash on hand]
  inv --> nhq[Due to NHQ]
  credit --> cashIn
  credit --> creditors[Due to creditors]
  cashIn --> deposit --> bankBal
  bankBal --> draw --> cashIn
  payReq --> auth --> dc
  dc --> cashIn
  dc --> voucher
  dc --> nhq
  dc --> creditors
```

**Posting rules (conceptual)**

| Event | Cash | Bank | Due to NHQ | Due to creditors |
|-------|------|------|------------|------------------|
| Census invoice | + | — | + | — |
| Donation / other invoice | + | — | — | — |
| Deposit cash → bank | − | + | — | — |
| Draw cash from bank | + | − | — | — |
| Staff credit note issued | + | — | — | + |
| Staff credit void (open only) | − | — | — | − |
| Approved expense / general payment | − | — | — | — |
| Approved NHQ remittance | − | — | − | — |
| Approved settle staff credit | − | — | — | − |

## Data model (`kalutar1_info`)

### Accounts and ledger

- `finance_account` — `cash_on_hand`, `bank`, `due_to_nhq`, **`due_to_creditors`**
- `finance_ledger_entry` — includes `cash_draw`, `cash_payment`, `staff_credit`, `staff_credit_settle`, …
- `finance_bank_transfer` — `transfer_kind` `deposit` | `cash_draw`
- `finance_credit_note` — credit_no, amounts, creditor identity, purpose, outstanding, status open/partially_settled/settled/void
- `finance_withdrawal` / `finance_payment_voucher` — purpose includes `staff_credit_settle`; optional `credit_note_id`

### Other tables (unchanged in role)

- Fees, collection period, invoices, census payment ledgers, NHQ remittance, FY, bank reconciliation, capabilities, audit log — as before.

## Access rules (summary)

| Action | Who |
|--------|-----|
| Settings, finish/reopen census, close FY | Administrator |
| Create / change district bank account details | **ADC Admin only** |
| Invoice, deposit, cash draw, credit note issue, payment request | District + Collector (or Admin) |
| Authorize payment / void open credit note | District + Authorizer (or Admin); **not** the requester for authorize |
| DC approve → cash + voucher | District + DC Approver (or Admin); **not** the requester |
| Prepare / review bank reconciliation | Reconciler / Authorizer rules as before |
| Reports / print | District + any finance capability (or Admin) |

## Withdrawal / payment state machine

`pending_auth` → `authorized` → `pending_dc` → `approved` (cash out + liability clears if NHQ/credit settle + **payment voucher**)  
Reject / cancel without ledger impact.

## Pages (Finance area — not dashboard)

| Page | Purpose |
|------|--------|
| `Finance.php` | Hub: cash, bank, Due to NHQ, Due to creditors, undeposited aging, pending approvals |
| `FinanceCashBank.php` | Deposit cash→bank; draw cash from bank; ledger |
| `FinanceCreditNotes.php` | Issue / list / void staff credit notes |
| `CreditNoteView.php` / `CreditNotePrint.php` | Credit note view and print |
| `FinanceWithdrawals.php` | Payment requests incl. Pay NHQ and Settle staff credit |
| `PaymentVoucherView.php` / `PaymentVoucherPrint.php` | Voucher print/sign |
| `FinanceBankAccount.php` | Bank details + officers |
| `FinanceSettings.php` / fees / collection / unpaid / invoices / recon / reports | As before |

## Operator quick reference

See **[`USER_GUIDE.md`](USER_GUIDE.md) §13** for step-by-step screens.

## Out of scope (v1)

- Payment gateway / online pay  
- Multi-bank accounts / NHQ bank API  
- Full GAAP chart of accounts / audited financial statements package  
- Interest on staff advances  
- Auto expense voucher from credit note (credit funds the till; expenses stay separate vouchers)  
- Cheque stock register / bank file import  
- Server-side PDF engine (print-to-PDF first)  
- Finance widgets on the common dashboard  
- Writes to `kalutar1_wdb` (except documented photo exception)
