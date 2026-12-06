# District census and professional finance module

**Status:** Implemented in application code (`includes/finance.php`, `includes/census.php`, Finance pages). Schema is created by `ensure_finance_schema()` on first Finance page load.  
**Product:** Kalutara Scouts Data Portal (`info.kalutarascouts.lk`)  
**Database:** `kalutar1_info` (writes); `kalutar1_wdb` read-only for leaders / payee search  
**Operator guide:** [`USER_GUIDE.md`](USER_GUIDE.md) §13 (Finance module)  
**Updated:** 6 December 2026  

## Overview

Professional district finance module covering:

- Census fees for **scouts** and **leaders** (separate ledgers and fee schedules)
- Numbered **invoices** / receipts (individual and bulk) with print-to-PDF — payer types: scout, leader, well-wisher, **other deposits** (optional **Is Staff?** leader autofill)
- **Cash on hand** and **district bank** kept separate
- Census funds tracked as **Due to NHQ** (custodial liability) until remitted
- **Staff credit notes** when officers advance personal cash into the till (**Due to creditors**)
- Dual-approved **payment vouchers** that deduct **cash by default**, or **bank when the requester selects Deduct from bank**
- Bank statement posts: **deposit**, **cash draw**, **bank charge**, **bank interest**
- Monthly **bank reconciliation**, immutable ledger (corrections by reversing entries only), dual-control approvals (requester ≠ authoriser ≠ DC)
- Financial year open/close, annual and current-status reports/exports (charges/interest included)
- Integrity sync of scout `membership_year` from paid census
- Dedicated **Finance** area under Administration — **not** on the common dashboard

## Research basis (trusted sources)

The controls below are adapted for a small district Scout association from public guidance used by charities and public bodies. They fill gaps that a simple “cash + bank + invoices” design would leave open.

| Practice | Why it matters here | Sources |
|----------|---------------------|---------|
| **Segregation of duties** — no one person handles a transaction end-to-end | Collector issues invoices/credits; different person authorizes payouts; DC approves; reconciler matches the bank | Oregon DOJ / NCN internal controls; HeadStart cash disbursement controls |
| **Prenumbered receipts / invoices / credit notes**; deposit promptly | Prevents skimming; undeposited cash and creditor advances stay visible | Oregon DOJ; NCN / NAO financial management |
| **Disbursements need prior authorization, supporting docs, dual control** | Authorize → DC approve → voucher from **cash (default) or bank (if selected)** | Oregon DOJ; HeadStart.gov; Georgia SAO payment process |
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
  - Bank charge: bank ↓ only · Bank interest: bank ↑ only
  - Staff credit note: cash ↑, due_to_creditors ↑ (`KS-CN-…`)
  - Payment voucher approve: **cash ↓** (default) **or bank ↓** (when `pay_from = bank`); NHQ also due_to_nhq ↓; settle credit also due_to_creditors ↓
- **Census money flow:** Collect → cash → may deposit to bank while collection **open** → finish collection → dual-approved NHQ payment from cash (or bank if selected) + voucher.
- **Segregation:** requester ≠ authoriser ≠ DC approver on the same payment (admin override logged).
- **Document numbers:** `KS-INV-…`, `KS-PV-…`, `KS-CN-…` — unique; voids keep number.
- **Finance UI:** not on the common dashboard.

## Architecture

```mermaid
flowchart TB
  subgraph inflows [Inflows to cash]
    inv[Invoice / Other deposits]
    credit[Staff credit note]
    draw[Cash draw from bank]
  end
  subgraph bankFlow [Bank]
    deposit[Deposit cash to bank]
    bankBal[Bank]
    charge[Bank charge]
    interest[Bank interest]
  end
  subgraph payouts [Payments]
    payReq["Payment request\npay_from cash|bank"]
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
  bankBal --> charge
  interest --> bankBal
  payReq --> auth --> dc
  dc --> cashIn
  dc --> bankBal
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
| Bank charge | — | − | — | — |
| Bank interest | — | + | — | — |
| Staff credit note issued | + | — | — | + |
| Staff credit void (open only) | − | — | — | − |
| Approved expense / general (from cash) | − | — | — | — |
| Approved expense / general (from bank) | — | − | — | — |
| Approved NHQ remittance (cash or bank) | − or — | — or − | − | — |
| Approved settle staff credit (cash or bank) | − or — | — or − | — | − |

## Data model (`kalutar1_info`)

### Accounts and ledger

- `finance_account` — `cash_on_hand`, `bank`, `due_to_nhq`, **`due_to_creditors`**
- `finance_ledger_entry` — `invoice_receipt`, `bank_deposit`, `bank_withdrawal`, `nhq_payment`, `opening`, `reversal`, `adjustment`, `cash_draw`, `cash_payment`, `staff_credit`, `staff_credit_settle`, **`bank_charge`**, **`bank_interest`**
- `finance_bank_transfer` — `transfer_kind` `deposit` | `cash_draw` | **`bank_charge`** | **`bank_interest`**
- `finance_credit_note` — credit_no, amounts, creditor identity, purpose, outstanding, status open/partially_settled/settled/void
- `finance_invoice` — `payer_type` scout | leader | donor | **other**; contact columns for non-member payers
- `finance_withdrawal` / `finance_payment_voucher` — purpose includes `staff_credit_settle`; optional `credit_note_id`; **`pay_from` ENUM('cash','bank') DEFAULT 'cash'**

### Other tables (unchanged in role)

- Fees, collection period, invoices, census payment ledgers, NHQ remittance, FY, bank reconciliation, capabilities, audit log — as before.

## Access rules (summary)

| Action | Who |
|--------|-----|
| Settings, finish/reopen census, close FY | Administrator |
| Create / change district bank account details | **ADC Admin only** |
| Invoice, deposit, cash draw, bank charge/interest, credit note issue, payment request | District + Collector (or Admin) |
| Authorize payment / void open credit note | District + Authorizer (or Admin); **not** the requester for authorize |
| DC approve → source deduct + voucher | District + DC Approver (or Admin); **not** the requester; **not** the same person as authorizer |
| Prepare / review bank reconciliation | Reconciler / Authorizer rules as before |
| Reports / print | District + any finance capability (or Admin) |

## Withdrawal / payment state machine

`pending_auth` → `authorized` → `pending_dc` → `approved` (cash **or** bank out per `pay_from` + liability clears if NHQ/credit settle + **payment voucher**)  
Reject / cancel without ledger impact.

## Pages (Finance area — not dashboard)

| Page | Purpose |
|------|--------|
| `Finance.php` | Hub: cash, bank, Due to NHQ, Due to creditors, undeposited aging, pending approvals |
| `InvoiceCreate.php` | Issue invoice (scout / leader / well-wisher / other deposits + Is Staff?) |
| `InvoiceView.php` / `InvoicePrint.php` | Invoice view and print |
| `CensusBulkCollect.php` | Bulk census CSV → invoice |
| `CensusUnpaid.php` / `CensusFees.php` / `CensusCollection.php` | Unpaid list, fees, finish/reopen year |
| `FinanceCashBank.php` | Deposit, cash draw, bank charge, bank interest + ledgers |
| `FinanceCreditNotes.php` | Issue / list / void staff credit notes (+ Is Staff?) |
| `CreditNoteView.php` / `CreditNotePrint.php` | Credit note view and print |
| `FinanceWithdrawals.php` | Payment requests; `pay_from` cash\|bank; authorize / DC approve / reject |
| `PaymentVoucherView.php` / `PaymentVoucherPrint.php` | Voucher print/sign |
| `FinanceBankRecon.php` | Monthly bank reconciliation |
| `FinanceReportStatus.php` / `FinanceReportAnnual.php` | Status + annual (incl. charges/interest) |
| `FinanceBankAccount.php` | Bank details + officers |
| `FinanceSettings.php` | FY, census officer, NHQ payee, openings |
| `FinancePayerSearch.php` | AJAX search for scouts / leaders |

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
