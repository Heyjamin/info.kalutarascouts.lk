# Kalutara Scouts Data Portal — User Guide

**Product:** Kalutara Scouts Data Portal (`info.kalutarascouts.lk`)  
**Audience:** District staff, Badge Secretaries, scout leaders, finance officers, and scouts with a PIN  
**Companion system:** Warrant / Leaders app (`adm.kalutarascouts.lk`)  
**Guide version:** 1.11 · **Updated:** 28 December 2026

This guide explains how to use every module in the portal. For technical requirements see [`SRS.md`](SRS.md); for architecture see [`spec.md`](spec.md). Chart of Accounts with descriptions: [`CHART_OF_ACCOUNTS.md`](CHART_OF_ACCOUNTS.md).

---

## Contents

1. [Getting started](#1-getting-started)
2. [Who can do what](#2-who-can-do-what)
3. [Dashboard](#3-dashboard)
4. [Scout records](#4-scout-records)
5. [Register and update scouts](#5-register-and-update-scouts)
6. [Awards and proficiencies](#6-awards-and-proficiencies)
7. [Award requests](#7-award-requests)
8. [Badge examiners](#8-badge-examiners)
9. [Events and attendance](#9-events-and-attendance)
10. [Progress log](#10-progress-log)
11. [Scout report](#11-scout-report)
12. [Staff access](#12-staff-access)
13. [System integrity](#13-system-integrity)
14. [System backup](#14-system-backup)
15. [Finance module](#15-finance-module)
16. [Scout self-service (PIN)](#16-scout-self-service-pin)
17. [Amounts, validation, and errors](#17-amounts-validation-and-errors)
18. [Common problems](#18-common-problems)

---

## 1. Getting started

### Sign in (staff)

1. Open **https://info.kalutarascouts.lk** → **Staff sign-in** (`/pages/Login.php`).
2. Use the **same username and password** as the Warrant DB app.
3. Accounts that are inactive or not activated cannot sign in.

Staff accounts are created and reset in the Warrant app, not in this portal.

### Sign in (scout)

1. Open **Scout sign-in** (`/pages/ScoutLogin.php`).
2. Enter registration number (current or previous) and the PIN issued by district staff.
3. Scouts only see their own profile tools. They cannot reset a PIN — ask the scout leader to contact ADC Admin.
4. An **aged-out** scout can still sign in and open their own profile. Inactive, transferred, and left records stay closed until an administrator restores them.

### Sign in (warranted scout leader — NIC)

Where enabled, a warranted leader may sign in with **NIC + warrant PIN** and is limited to their own group’s scouts, attendance, and report.

### After sign-in

- Use the **left sidebar** for modules you are allowed to open.
- Use the **profile menu** (top right) for your details and **Sign out**.
- **Theme:** sun/moon control in the mast switches light / dark mode (saved in the browser).
- **Sidebar collapse:** the mast menu button collapses the desktop sidebar to icons only (saved in the browser). On phone/tablet the same button opens or closes the drawer menu.
- In Finance Hub pages, use the **top category tabs** (Overview, Cash & Bank, Collect, …). Under Accounting, Cash & Bank, Procurement, Assets, and Shop a **second row of sub-tabs** opens sibling screens. Do not rely on old “Finance hub” shortcut buttons — they were removed as redundant.
- Destructive actions (void, reverse, dispose, remove access, close drawer, …) use an **in-app Confirm** dialog — not the browser’s native confirm box.

### Cookies and saved data

On the first visit a banner asks you to choose:

- **Accept** — remembers light/dark theme and the collapsed sidebar, keeps pages, badges, and images in this browser, and allows Google Analytics visit counts.
- **Essential only** — keeps the necessary sign-in cookie. Display settings still work in this browser session, but they are not stored as preference cookies.

The sign-in cookie is always used. Open **Cookie settings** in the footer to change the choice later.

---

## 2. Who can do what

| Role / level | Typical access |
| --- | --- |
| **Administrator (portal Admin)** | Full youth CRUD, catalogues, examiners, PIN issue, events, Staff access, System integrity, System backup, award-request review, all Finance admin settings |
| **District Official** | Sees district-wide data when access level is District. **Module and facility operations** are ticked on Staff access. Not the same as Admin |
| **Badge Secretary** | All scouts’ awards and proficiencies — assign, correct, remove. Reviews award requests. Progress log. Limited other editing |
| **Scout leader** | Own group (and section where scoped) only: list, report, attendance, bulk award request. Cannot assign awards/proficiencies directly |
| **Finance collector / authoriser / approver / reconciler** | Assigned on **Bank account & officers** and/or Staff access Finance ticks. Dual control on payment vouchers |
| **Facilities (separate ticks)** | **Suppliers** · **Purchase orders** · **GRN / GIT** · **Stock** (inventory & fixed assets) · **Shop cashier** · **Shop supervisor** — each grantable on its own under Staff access → Facilities |
| **Scout (PIN)** | Own profile, guardians, photo; view/print own report; request a badge; download own badge chits. Aged-out scouts may still sign in |

**Important:** District Officials only get Finance and Facilities if those boxes are ticked on **Staff access**. Admins always keep full rights.

---

## 3. Dashboard

**Path:** `/` (home)

Shows membership KPIs, charts, and the membership calendar (joins / awards / badges).

- **District / Admin:** full district view  
- **Scout leader:** own group dashboard only  
- Section KPI cards use section logos from `img/{Supipi|Singithi|Cub|Scout|Rover}/android-chrome-192x192.png` and link into the filtered Scout roster  

Notifications and calendar flags help spot recent activity. The Finance module is **not** mixed into this dashboard — open **Finance** from the sidebar.

---

## 4. Scout records

**Path:** `/pages/Scout.php`

Search, filter, and open scout profiles.

| Action | Notes |
| --- | --- |
| Search | Name, register number, group, section |
| Open profile | View details, photo, guardians, awards summary |
| Update | Operators/admins (and scoped leaders where allowed) use **Update** |
| Archive / restore | Administrators can archive or restore from the profile (age rules also run in System integrity) |
| Issue PIN | District-level staff — plain PIN shown **once** |

Registration numbers look like: `14/129/3042/2026/SI/M`  
(District / Group / Serial / Year / Section / Gender).

Sections: **Supipi (SU), Singithi (SI), Cub (CU), Scout (SC), Rover (RO)**.

---

## 5. Register and update scouts

### Register scout

**Path:** `/pages/CreateScout.php`

1. Enter names (saved **UPPERCASE**), gender, **date of birth**, section, Scout group (from Warrant DB).  
2. DOB is checked against the section age band on the **join date** (or today if join date is blank). Under/over age is refused with a short message such as `Under Age: 04 Y : 01 M : 30 D`.  
3. Confirm serial and registered year; the portal builds the register number.  
4. Complete address, contacts, consent, and safety notes as required.  
5. Save. The scout appears in Scout records.  
6. For many youth at once with Membership Badge, use **Bulk register** instead.

### Bulk register scouts (CSV)

**Path:** `/pages/BulkRegisterScouts.php` (also **Bulk upload** on Register scout / Scout records)

1. Download the CSV template (UTF-8, max 2 MB / 1000 rows).  
2. Fill rows for **one section only** (e.g. all Singithi). Use `firstname` + `lastname`, or a single `name` column (the system splits before/after the last space).  
3. Required columns include `gender`, `DOB`, `date_of_joined`, `date_passed_membership_badge`, `section`, and `scout_group`. Leave `reg_no` blank to auto-generate, or supply a valid register number. Use **Enable Register number rule** (checked by default) to enforce the standard format; untick it to skip format checks for provided `reg_no` values and check uniqueness only.  
4. On the upload page, choose the **Membership Badge** (active awards whose name contains “Membership”) and one **examiner** for the whole file.  
5. Upload. Valid rows create the scout **and** the Membership Badge award; bad rows are skipped.  
6. **Age checks** (section band and award catalogue min/max) use **`date_passed_membership_badge`**, not join date. Skip messages are short, e.g. `Under Age: 04 Y : 01 M : 30 D` / `Over Age: …`.  
7. After upload, open the **Upload result** table (paginated, horizontally scrollable) or **Download result CSV** for register numbers and row errors.  
8. **Upload history** lists past batches. Use **View** to reopen a batch result, or **CSV** to download that batch’s result file again. Row details are stored on the batch (`scout_import_batch`); older runs without stored rows show “No CSV”.

Assign award / proficiency also refuses under/over age using the catalogue min/max ages on the **completion (passed) date**, with the same short under/over age wording.

### Update scout

**Path:** `/pages/UpdateScout.php` (from the scout list/profile)

Correct details, guardians, consent, lifecycle, and notes. Names and addresses display and save in uppercase. Empty address default used by integrity is `TO BE CONFIRMED`. Changing section re-checks the section age band on the **join date** (same short under/over age messages as single register).

### Issue / reset PIN

**Path:** `/pages/IssuePin.php`

Staff issue or reset a scout PIN. Copy the PIN when shown — it is not shown again. Scouts cannot change their own PIN.

---

## 6. Awards and proficiencies

### Award catalogue

**Path:** `/pages/Awards.php`

Administrators maintain awards, pathway **step** order, and **Minimum Service Period**. Inactive awards are ignored on assign.

**Configure pathways** (administrators): open **Configure pathways**, set one pathway for each section, then **Save award pathways**. Step 1 is awarded first. Step 0 leaves an award off the pathway. Minimum Service Period is how many months that award must be held before the next one.

### Proficiency catalogue

**Path:** `/pages/Proficiencies.php`

Maintain proficiency badges; link examiners as needed.

### Assign award / badge

**Path:** `/pages/AssignAward.php`, `/pages/AssignProficiency.php`

1. Select the scout (scoped by your access).
2. Choose award or proficiency.
3. Choose a **registered badge examiner** (required).
4. Enter completion (passed) date; age-at-completion text is calculated from DOB on that date.
5. Catalogue min/max ages are enforced on the **passed date** (not join date). Under/over age is refused with a short message such as `Under Age: 04 Y : 01 M : 30 D`.
6. Save. Pathway rules block out-of-order awards and early service periods.

### Edit progress

**Path:** `/pages/EditProgress.php`

Badge Secretary (and Admin) can correct or remove recorded awards/proficiencies. Changes appear in the Progress log.

---

## 7. Award requests

Leaders and scouts send a request. The pass is written only after the Badge Secretary (or an administrator) approves it.

### Bulk award request (leaders)

**Path:** `/pages/AwardRequest.php`

1. Choose **Progress award** or **Proficiency badge**, and the section.
2. Add each scout, completed date, badge, and a registered examiner allowed for that badge.
3. Submit. Age, pathway, and the 7-day rule (only one award or badge of that type in any 7 days) are checked before the request is saved.
4. A leader may add only scouts in their own Scout group. An administrator may add any active scout in the chosen section.
5. Print the request sheet if you need a paper copy. If the Badge Secretary **returns** the request, open **Correct**, fix the lines, and submit again.

### Review award requests (Badge Secretary)

**Path:** `/pages/AwardRequests.php`

1. Open a waiting request.
2. Compare each stored examiner signature with the signature on the scout’s paper. Leaders and scouts do not see these signatures.
3. **Approve** to write the passes onto the scout records, or **Return** with a note so the requester can correct it.

### Badge chits

On the scout report, each passed award or proficiency has **Download badge chit**. The A5 chit shows the badge, scout, examiner signature, and Badge Secretary signature. The scout can print it, paste it in the log book, and use it as proof to buy the badge from the Scout Shop. Upload the current Badge Secretary signature on **Staff access**. Upload examiner signatures on **Badge examiners**.

---

## 8. Badge examiners

**Path:** `/pages/BadgeExaminers.php`

| Type | How to register |
| --- | --- |
| Internal (Warrant DB) | Use **Register** on the **Eligible from leaders database** table (copies name, NIC, position, warrant, group, school, contacts, and photo) |
| External | Use **Register external examiner** (name, NIC, address, contact, email, photo); links to proficiency badges only |

- **Internal examiners:** opening **Details** automatically resyncs personal details from the Warrant registry by NIC. Personal details are read-only; only **Awards** and **Proficiency badges** can be added or removed.
- **External examiners:** personal details can be edited, and an external examiner can be switched to **Internal** (typing NIC and pressing Enter/Tab or moving to another field auto-syncs matching Warrant registry fields and locks non-empty values as read-only; empty fields stay editable).
- Examiners link **many-to-many** to awards and/or proficiencies.  
- Removing a linked examiner from an award/badge list is **administrator-only**.  
- External examiners appear on Assign proficiency for linked badges, not on Assign award.
- On the examiner details form, upload a **signature image** (JPG, PNG, or WEBP). The Badge Secretary sees it when reviewing an award request, and it is printed on the badge chit.

---

## 9. Events and attendance

**Path:** `/pages/Events.php`, `/pages/EventAttendance.php`

1. Create or open an event (camp, hike, course, ceremony).
2. Mark attendance for scouts in scope.
3. Optional camping nights feed the scout report.

Scout leaders only mark attendance for their own group/section scouts.

---

## 10. Progress log

**Path:** `/pages/ProgressLog.php`

Audit trail of award and proficiency assign / change / remove: who, when, and previous values. Use this when checking Badge Secretary or Admin corrections.

---

## 11. Scout report

**Path:** `/pages/ScoutReport.php`

Staff lookup of a scout’s printable profile: personal data, awards, proficiencies, examiners, camping nights.

- Scoped by access level (leaders: own group only).  
- Use browser **Print / Save as PDF** for paper copies.  
- Scouts open their own report after PIN sign-in.
- Each passed award or proficiency has **Download badge chit** (see [Award requests](#7-award-requests)).

---

## 12. Staff access

**Path:** `/pages/StaffAccess.php` (Administrator)

Assign how each Warrant DB user uses **this** portal:

1. Choose the person (district official / leader with a system account).
2. Set access level: **District**, **Badge Secretary**, or **Scout leader** (group/section scope).
3. For **District Officials**, open **Allowed operations** and tick modules under Overview / Scouts / Programme / Audit / Finance, plus **Facilities**.
4. Save. Facility ticks sync into `finance_staff_capability` used by Procurement and Scout Shop.
5. **Bank account & officers** also grants Collect / Authorise / DC / Reconcile. Saving or removing an officer updates **both** Staff Access finance role ticks and the capability table so the two screens stay aligned.

**Facilities checklist (each is separate):**

| Tick | What they can do |
| --- | --- |
| Suppliers & supplier invoices | Maintain suppliers; create/post supplier invoices; EDI import; 3-way match |
| Purchase orders (POs) | Create and issue purchase orders |
| GRN / goods in transit | Mark GIT shipped; post goods received notes |
| Stock actions | Inventory and fixed-asset create / adjust / depreciate / revalue (**not** implied by Collect) |
| Scout Shop — cashier | POS / deliveries / drawer |
| Scout Shop — supervisor | Catalog manage + cashier admin + overrides (includes cashier rights) |

Recommended procurement bundle: tick **Suppliers**, **Purchase orders**, and **GRN** together. Stock and Shop are separate.

| Level | Effect |
| --- | --- |
| District | District-wide visibility; ops checklist controls what they can change |
| Badge Secretary | Progress editing across all scouts; reviews award requests |
| Scout leader | Group/section scope; attendance; bulk award request; no direct award/proficiency edit |

Administrators are never reduced by this page. Dark mode on this page uses readable contrast for the operations panel.

**Badge Secretary profile:** choose the person and the dates they may sign in as Badge Secretary. Upload a signature (JPG, PNG, or WEBP, up to 2 MB). That signature is printed on badge chits. Saving a new secretary closes the previous appointment.

---

## 13. System integrity

**Path:** `/pages/Integrity.php` (Administrator)

Run once when needed. The tool:

- Fills **blank** fields from data the portal already holds  
- Does **not** delete history  
- Converts a register number that does not match **District/Group/Serial/Year/Section/Gender**, keeping the previous number in **OLD_Reg_No**  
- Corrects a patterned register number whose group segment does not match the scout group name. Example: `14/30/6150/2025/SC/M` in **21st Kalutara** becomes `14/21/6150/2025/SC/M`. Serial, year, section, and gender stay the same  
- Can archive over-age members (Supipi/Singithi/Cub/Scout at 18 completed years; Rover at 26)  
- Syncs related census membership year where finance/census data exists  
- Reports what it changed  

Review the notes after each run.

---

## 14. System backup

**Path:** `/pages/SystemBackup.php` (Administrator)

Creates a full SQL dump of this portal’s database (`kalutar1_info`), including tables, views, triggers, and stored procedures. Staff logins and leader records live in the warrant database and are **not** in this dump.

1. **Create backup now**, or create this week’s / this month’s backup. A weekly or monthly backup replaces the file already stored for that period.
2. To **Download**, enter your current staff password.
3. **Delete** a file you no longer need. Manual backups stay until you delete them. The newest 8 weekly and 12 monthly files are kept.
4. Restore is done by an administrator in phpMyAdmin or the mysql client.
5. Optional cron: set `BACKUP_CRON_TOKEN` in `.env`, then schedule `php cron/backup.php weekly TOKEN` and `php cron/backup.php monthly TOKEN`.

---

## 15. Finance module

**Hub:** `/pages/Finance.php`  
Finance is under Administration — not on the common dashboard.

Currency is **LKR**. Amounts are shown right-aligned with two decimals (e.g. `LKR 1,250.00`). Money fields accept **numbers only** (optional decimals, max two places).

### 15.1 Roles in Finance

| Capability | Typical duties |
| --- | --- |
| View | Open hub, reports, unpaid lists, credit notes, COA / trial balance (read) |
| Collector | Invoices, deposits, cash draws, bank charges/interest, credit notes, payment requests, bulk census, cheques, bank import |
| Authoriser | Authorise payment / NHQ / credit-settlement requests; may void open credit notes |
| DC Approver | Final approve → payment voucher (deducts cash **or** bank as selected; settles credits / NHQ as applicable) |
| Reconciler | Prepare monthly bank reconciliation; Cash & Bank tab opens on Reconciliation when Collect is not granted |
| Procurement (facilities) | Separate Staff Access ticks — see §11. Hub **Procurement** opens **Suppliers** first |
| Shop cashier | Check-in, POS login, open drawer, sell, fulfil orders (registered cashiers only) |
| Shop supervisor | Catalog manage, cashier admin, discount overrides, shop audit |
| Admin | Fees, collection finish, settings, bank account, officers, COA cutover flags, integrity |

Set bank account and officer flags on **Bank account & officers** (syncs with Staff Access finance roles). District Officials also need Finance / Facilities ticks on **Staff access**. Collect does **not** grant Stock or Shop catalog rights. On one payment, requester ≠ authoriser ≠ DC approver (admins may override; override is logged).

If you can open a facility page but cannot Create / Post, a blue **View only** banner names the Staff Access tick to request.

### 15.2 Recommended money flow

```text
Collect (invoice / Other deposits) → Cash on hand
       ↓
Census amounts also increase Due to NHQ
       ↓
Optional: Staff credit note (personal cash advance) → Cash on hand + Due to creditors
Optional: Deposit cash → district bank
Optional: Draw cash from bank → cash on hand
Optional: Bank charge (− bank) / Bank interest (+ bank)
       ↓
Mark census collection finished (Admin) when ready to remit NHQ
       ↓
Payment request → choose Deduct from: Cash on hand (default) or Bank
       → Authorise → DC approve → Payment voucher
       (approval deducts the selected source; NHQ also clears Due to NHQ;
        Settle staff credit also clears Due to creditors)
       ↓
Monthly bank reconciliation (preparer ≠ reviewer)
```

### 15.3 Finance hub

Shows cash on hand, bank, Due to NHQ, Due to creditors (staff advances), undeposited-cash warning, recent invoices, and pending payments. The category bar covers:

**Overview · Cash & Bank · Collect · Follow up · Accounting · Procurement · Assets · Inventory · Shop · Reports · Administration**

| Category | Sub-tabs (second row) |
| --- | --- |
| Cash & Bank | Cash & bank · Cheques · Bank import · Reconciliation |
| Accounting | Chart of Accounts · Journals · Trial balance |
| Procurement | Suppliers · Purchase orders · GIT · GRN · Supplier invoices · 3-way match · EDI import |
| Assets | Register · Depreciation · Revaluation |
| Shop | Catalog · Cashiers · POS · Orders · Deliveries · Accounts · Drawer · Reports · Audit |

Overview module cards link to Accounting, **Fixed assets**, **Inventory**, and (when granted) Procurement / Scout Shop / Cheques / Bank import. Procurement and Shop tiles are hidden when you lack those facilities. Sidebar **Finance Hub** stays highlighted on Shop pages too.

### 15.4 Census fees

**Path:** `/pages/CensusFees.php` (Admin)

- Set current **census year**.  
- Save **scout** and **leader** fees per year (LKR).  
- History of fee changes is kept.

### 15.5 Census unpaid

**Path:** `/pages/CensusUnpaid.php`

List unpaid scouts/leaders for a year; filter by group/section; export CSV where offered. Use this before bulk or individual collection.

### 15.6 New invoice / receipt

**Path:** `/pages/InvoiceCreate.php` (Collector)

1. Choose payer: **Scout**, **Scout Leader**, **Well Wisher (Non-Scout)**, or **Other deposits**.  
2. Search and select scout/leader, or enter well-wisher / other payer details.  
3. For **Other deposits**, tick **Is Staff?** to search a leader and autofill name/contact; otherwise type payer fields manually. Line type is `other` (cash in only — not Due to NHQ).  
4. For scout/leader: purpose **Census** (uses fee if amount blank) or **Non-census** (purpose text + amount required).  
5. Issue invoice — cash on hand updates; census lines also increase **Due to NHQ**.  
6. Open **Invoice view / print** for the branded receipt.

### 15.7 Bulk census collect

**Path:** `/pages/CensusBulkCollect.php`

1. Download CSV template for unpaid members.  
2. Upload filled CSV **or** paste register numbers.  
3. Confirm year and paid date.  
4. Portal issues a bulk invoice for valid unpaid rows and shows a row report for skips.

### 15.8 Cash & Bank

**Path:** `/pages/FinanceCashBank.php`

Bank and cash on hand are separate:

- **Deposit cash → bank** — reduces cash on hand, increases bank. Due to NHQ is unchanged (still owed until remitted).  
- **Draw cash from bank** — reduces bank (within bank draw headroom = bank − Due to NHQ), increases cash on hand so you can pay later. Does **not** create a payment voucher.  
- **Bank charge** — deducts the district bank only (fees, service charges).  
- **Bank interest** — credits the district bank only.

### 15.9 Staff credit notes (personal cash advances)

**Paths:** `/pages/FinanceCreditNotes.php`, `/pages/CreditNoteView.php`, `/pages/CreditNotePrint.php`

When cash on hand is short, a district official may advance **personal cash** into the till for a project/event:

1. Finance collector **issues a credit note** (`KS-CN-…`) with creditor name, NIC, address, contact, purpose, and amount. Optional **Is Staff?** search autofills from the leaders database.  
2. Ledger: **cash on hand ↑** and **Due to creditors ↑**.  
3. That cash can be used for normal payment vouchers.  
4. Later, raise a payment with purpose **Settle staff credit**, linked to the note → choose deduct from **cash** (default) or **bank** → authorise → DC approve.  
5. Settlement: selected source ↓, **Due to creditors ↓**, payment voucher issued to the creditor.

Print the credit note for creditor acknowledgment. Amounts on view/print must match the issued note. Only fully open (unsettled) credit notes can be voided (reverses both ledger posts).

### 15.10 Payment vouchers (cash or bank)

**Path:** `/pages/FinanceWithdrawals.php`

By default, approved payments deduct **cash on hand**. Choose **Deduct from → Bank account** only when the payment should come straight from the district bank (bank balance and Due-to-NHQ headroom are checked). The list shows a **From** column (Cash / Bank).

When paying from **bank**, choose **Pay method**: cash transfer, bank transfer, or **cheque**. Cheque requires a district cheque book; the system issues the next cheque number and links it to the request/voucher (clear later under Cheques).

1. **Collector** submits a request (general, NHQ census, other, or **settle staff credit**) with amount, purpose, **Deduct from** (cash default / bank), optional bank **pay method**, and **payee** details: name, address, contact, **NIC** (required), email and bank details (optional). Tick **Is Staff?** to search a leader payee when the purpose allows it.  
2. **Authoriser** authorises (cannot be the same person as requester where enforced).  
3. **DC Approver** approves → **payment voucher** is issued and the **selected source** is deducted. NHQ also clears Due to NHQ; staff credit settlement also clears Due to creditors. The authoriser cannot also be the DC approver on the same payment.  
4. Reject needs a typed reason.

NHQ remittance expects census collection for that year to be **finished**. For NHQ purpose, payee name/address can pre-fill from Finance settings. Settle staff credit prefills the creditor from the credit note. Supplier AP payments use the same voucher flow with the supplier as payee.

### 15.11 Payment vouchers

**Paths:** `/pages/PaymentVoucherView.php`, `/pages/PaymentVoucherPrint.php`

View and print branded vouchers (number, amount in figures and words, purpose, payee name/NIC/address/contact/email/bank, aligned officer signature boxes with signing space, and **Received by payee** acknowledgment). No separate Census Officer signature — census vouchers already follow the census officer workflow.

### 15.12 Bank reconciliation

**Path:** `/pages/FinanceBankRecon.php`

1. Open month/year.  
2. Enter statement date, ending balance, outstanding deposits/withdrawals.  
3. Submit for review.  
4. A **different** person marks reviewed.

### 15.13 Reports

| Report | Path | Use |
| --- | --- | --- |
| Current financial status | `/pages/FinanceReportStatus.php` | Snapshot of balances and census remittance; print/CSV |
| Annual finance report | `/pages/FinanceReportAnnual.php` | FY receipts, bank deposits/draws/charges/interest, NHQ, vouchers; print/CSV |
| Annual Balance Sheet | `/pages/FinanceReportBalanceSheet.php` | Statement of Financial Position (SL SoRP, Opening vs Closing, Notes 1–5, sign-off block); print/PDF & CSV |
| Cash Book Report | `/pages/FinanceReportCashBook.php` | Two-column Cash & Bank Book with Contra (`C`) markers and running balances; print/PDF & CSV |
| Bank Transactions Report | `/pages/FinanceReportBankTransactions.php` | Bank ledger statement, category summary, and headroom reconciliation; print/PDF & CSV |
| Trial balance (COA) | `/pages/FinanceTrialBalance.php` | GAAP COA balances as at a date; logged in report generation log |
| Scout Shop reports hub | `/pages/ShopReports.php` | Daily sales, P&L, stock, drawer, audit, generation logs |
| Manage transactions (Admin) | `/pages/FinanceAdminTransactions.php` | Admin-only edit/remove for Invoices, Credit Notes, Voucher Payments & Bank Transactions (LKR money helpers, remarks required, in-app confirm; recalculates accounts & logs to audit) |

Print layouts use district letterhead. Status footer: *Internal Use Only · Generated for district finance oversight*.

### 15.14 Bank account & officers

**Path:** `/pages/FinanceBankAccount.php`

- **ADC Admin** unlocks bank details with Warrant DB password, then edits bank / branch / account name / number.  
- **Portal Admin** assigns collector, authoriser, DC approver, reconciler to district officials with system accounts.  
- Tick at least one responsibility when saving an officer. Save/Remove updates **Staff Access** finance role ticks as well as the capability table (facility ticks are kept on save; Remove clears finance access in both stores).

### 15.15 Finance settings

**Path:** `/pages/FinanceSettings.php` (Admin)

- FY end month, undeposited warn days  
- Authorised **census officer** (district official with login — saving grants Finance collector access)  
- NHQ payee name/details, retention note  
- **Open / seed financial year** with opening cash, bank, and Due to NHQ (LKR). FY label defaults to the current year. Saved openings reload on the form after save.

### 15.16 Census collection status

**Path:** `/pages/CensusCollection.php` (Admin)

Mark a census year **finished** (allows NHQ remittance) or **reopen** with a mandatory reason.

### 15.17 Chart of Accounts, journals & cutover

**Paths:** `/pages/FinanceCoa.php` · `FinanceJournal.php` · `FinanceTrialBalance.php`  
**Nav:** Accounting sub-tabs (Chart of Accounts · Journals · Trial balance).  
**Full list with descriptions:** [`CHART_OF_ACCOUNTS.md`](CHART_OF_ACCOUNTS.md)

Administrators set **Cutover flags** on Chart of Accounts (hero cutover pills are admin-only):

| Flag | Meaning |
| --- | --- |
| **Dual write — On** | Every ops posting (invoice, bank, voucher, …) also posts a balanced **bridge journal** into the COA. Keep On while testing COA reports. |
| **Dual write — Off** | Only the ops day book is updated; automatic COA bridges stop. |
| **System of record — Ops ledger** | Cash / bank / Due to NHQ / creditors remain the official balances (safe default during migration). |
| **System of record — Chart of accounts** | COA becomes official after openings and trial balance match ops. Switch only when cutover is complete. |

Also on this page:

- Preview / apply **opening balances** from ops into a COA opening journal (equity plug 3010).  
- Preview SQL: `sql/finance_coa_cutover_preview.sql`. Apply scripts: `sql/finance_coa_cutover_apply.sql` (ROLLBACK by default).  
- Historical `finance_ledger_entry` rows are never truncated. Cash Book / Bank reports still read the day book until you decide otherwise.

### 15.18 Cheques

**Path:** `/pages/FinanceCheques.php`

1. Create a **cheque book** (district or shop scope, start/end/next number).  
2. Issue from **payment vouchers** (bank + pay method cheque) or **Scout Shop POS** (cheque tender).  
3. Later **clear**, **void**, or **stop** with a reason. Cleared cheques support bank recon / import matching.

### 15.19 Bank file import

**Path:** `/pages/FinanceBankImport.php`

Upload CSV, OFX, QIF, or simple MT940-style text. Map date / amount / description / balance. Lines are de-duplicated; the portal suggests matches to ledger bank entries and issued cheques. Unmatched lines stay as statement-only — **ledger history is never deleted**. Use with monthly bank reconciliation.

### 15.20 Inventory (consumables)

**Path:** `/pages/FinanceInventory.php`  
**Access:** Staff Access → **Stock** (or Admin). Collect alone does not grant stock edits.

Maintain SKU, name, unit, qty on hand, reorder, **unit cost** (staff-only), **sell price**, promo %, barcode(s), and shop flag. Post stock in / out / adjust. Barcode scanners (keyboard wedge) work on this page, GRN, and POS — see §13.26.

### 15.21 Fixed assets, depreciation & revaluation

**Paths:** `/pages/FinanceAssets.php` · `FinanceAssetView.php` · `FinanceAssetDepreciation.php` · `FinanceAssetRevaluation.php`  
**Access:** **Stock** facility (or Admin). Assets sub-tabs: Register · Depreciation · Revaluation.

Register property & equipment (cost, residual, useful life, straight-line or reducing balance). Run **depreciation** for a period (Dr 5300 / Cr 1590). For assets on the **revaluation model**, post fair-value changes with mandatory remarks (surplus to 3200). Dispose with journal and audit (in-app confirm).

### 15.22 Procurement (suppliers → PO → GIT → GRN → invoice)

**Entry:** Finance Hub → **Procurement** opens **Suppliers** (`FinanceSuppliers.php`). Use the Procurement sub-tabs for the rest.

**Paths:** `FinanceSuppliers.php` · `FinancePurchaseOrders.php` · `FinancePoView.php` · `FinanceGit.php` · `FinanceGrn.php` · `FinanceSupplierInvoices.php`

Locked flow:

1. **Register supplier** (Name required; optional phone, email, address, tax no, payment terms, notes) → **Create**.  
2. **Purchase order** (`KS-PO-…`) — choose a supplier (if none exist, the page links back to Suppliers); lines with item or free text, qty, unit cost; create draft then **Issue**.  
3. Optional **GIT** — mark shipped / in transit against PO lines (qty tracking; clearing journals as configured).  
4. **GRN** (`KS-GRN-…`) — receive full or partial; updates stock (`po_receive`) and unit cost; JE Dr inventory / Cr GRN clearing (1290). Over-receive needs override remarks.  
5. **Supplier invoice** (`KS-SI-…`) — match to PO/GRN; post to AP (2200) only when **3-way match** succeeds or a supervisor override with remarks is given.  
6. **Pay AP** via payment voucher / cheque (payee = supplier).

On **PO view**, a progress strip shows **Draft → Issued → GIT → GRN → Invoiced**. The current step links to the next screen (Issue, Mark GIT, Receive GRN, or Supplier invoice).

### 15.23 Three-way match & EDI import

**Paths:** `/pages/FinanceThreeWayMatch.php` · `FinanceEdiImport.php`

- Match engine compares PO qty/price ↔ GRN qty ↔ invoice qty/price within tolerances (`finance_match_qty_tol_pct`, `finance_match_amt_tol_lkr`).  
- Statuses: matched · qty_mismatch · price_mismatch · partial · unmatched.  
- **EDI/CSV:** upload supplier invoice files with column map; staging only — never auto-posts without match or override.

### 15.24 Scout Shop (catalog, orders, bills)

**Paths:** `/pages/ScoutShop.php` · `ShopOrders.php` · `ShopBillView.php` · `ShopBillPrint.php` · `ShopAccounts.php`

- **Catalog** create/update needs **Shop supervisor** (or Admin) — Collect alone is not enough. Cashiers sell at POS.  
- No online card payments in v1.  
- Orders (`KS-SO-…`): pickup (default) or **delivery**. Stock can reserve on order.  
- Counter / POS sales issue printable bills (`KS-SB-…`).  
- Sale journals: Dr shop cash/bank · Cr shop sales (net); Dr COGS · Cr shop inventory.

Shared **Shop submenu** on catalog and related pages: Cashiers · POS · Orders · Deliveries · Accounts · Drawer · Reports · Audit. On report pages a second row lists Daily sales · P&amp;L · Stock · Report logs · Audit. Large chevron “hub cards” were removed — use these tabs.

### 15.25 Cashiers, POS sell & cash drawer

**Paths:** `/pages/ShopCashiers.php` · `ShopCashier.php` · `ShopPosSession.php`

1. **Register** cashier (display name, PIN hashed; optional Warrant user link; capability `shop_cashier`).  
2. **Check in** for the shop day.  
3. **POS login** with PIN (idle timeout from `shop_pos_idle_minutes`).  
4. **Open drawer** (`KS-POS-…`) with opening float — required before sales.  
5. **Sell:** scan/search SKU, cart, line/bill discounts (large discounts need supervisor), tender **cash**, **shop bank**, or **cheque**.  
6. **POS logout** pauses selling; **day end** counts cash (expected = opening + cash sales + top-ups − drops − pay-outs), records over/short, then **check out**.

The POS screen is a till layout: scan or pick items, build the cart, take cash, bank transfer, or cheque, then print the receipt. If the POS is locked, **Unlock POS** with the cashier PIN. Blocked if not registered, not checked in, not POS-logged-in, or no open drawer session.

### 15.26 Barcode scanning

**Script:** `/js/shop-barcode.js` · setting `shop_barcode_mode` (`wedge` default · `webserial` · `camera`)

- HID keyboard-wedge scanners: rapid key bursts ending in Enter resolve barcode/SKU.  
- Optional Web Serial / camera+jsQR stubs for supported devices.  
- Used on **POS**, **GRN**, and **Inventory**. Unknown scans can be audited for cleanup.

### 15.27 Deliveries / courier

**Path:** `/pages/ShopDeliveries.php`

Orders with fulfilment **delivery** create a delivery record (address, phone, fee, courier). Assign courier; mark dispatched / delivered / failed / returned. Still **no online pay** — COD at delivery or pay at shop before dispatch. Sale/COGS post on payment confirmation at dispatch or pickup (default).

### 15.28 Shop reports & audit

**Paths:** `ShopReports.php` · `ShopReportDaily.php` · `ShopReportPl.php` · `ShopReportStock.php` · `ShopAudit.php` · `ShopReportLogs.php`

Open **Shop → Reports** in the Finance Hub tabs, then pick a report from the Shop report sub-tabs (not from large action cards).

| Report | Use |
| --- | --- |
| Daily sales | Bills, gross/discount/net, tender mix, COGS, margin by business date/session |
| Shop P&L | Sales, COGS, gross profit, operating expense, net shop result (period/FY) |
| Stock | Qty, cost, value, reorder breaches + stock transactions |
| Audit | Searchable trail of sales, voids, discounts, sessions, cash drops |
| Generation logs | Who ran which report, parameters, format, time |

Generating a report writes `finance_report_log` (module `shop`).

### 15.29 Financial integrity (ERP)

**Path:** `/pages/FinanceIntegrity.php` (Admin)

Ops ledger scan/repair remains available. For COA / cheques / procurement / shop, run the read-only SQL in `sql/finance_erp_integrity_check.sql`.

---

## 16. Scout self-service (PIN)

After scout sign-in:

| Page | What scouts can do |
| --- | --- |
| My profile | View own summary |
| Update my details | Preferred name, phone, email, address, school, grade, emergency contact |
| Guardians | Add/edit/remove (at least one must remain if already present) |
| Profile picture | Upload when photo consent is ticked |
| Scout report | View/print own report; download own badge chits |
| Request a badge | Ask for one progress award or proficiency badge. The Badge Secretary approves it before it is added. A returned request can be corrected |

Read-only for scouts: register number, DOB, gender, section, group, membership status, staff notes. **No PIN reset.** Aged-out scouts may still sign in.

---

## 17. Amounts, validation, and errors

Across Finance forms:

- Money boxes are **right-aligned**, currency labelled **LKR**.  
- Letters and invalid symbols are blocked; at most **two decimal places**.  
- Required fields and ranges are checked in the browser; the server checks again.  
- Errors appear in a red **alert** at the top and under invalid fields. Flash messages may be success (green), warning (amber), info (blue), or danger (red).  
- After a valid submit, buttons show **Saving…** and lock to avoid double-clicks (CSRF tokens are single-use). If you still see a token error, try once more without double-clicking.  
- Searchable dropdowns (Tom Select) stay under their field while the page panel scrolls.  
- Destructive actions open an **in-app Confirm** dialog with a short explanation of ledger side-effects.  
- CSRF protects signed-in forms. Human verification (Turnstile) is only on critical actions: sign-in, PIN issue, Staff access, System integrity, bank-account unlock/edit, and archive scout.

---

## 18. Common problems

| Problem | What to try |
| --- | --- |
| Cannot open Finance | Need Finance view/collect (or Admin). District Officials: tick ops on Staff access; also bank officer flags if collecting |
| Procurement opens but Create is missing | Blue **View only** banner — tick **Suppliers & supplier invoices** (or the matching facility) on Staff access |
| Cannot create PO (no suppliers) | Register a supplier under Procurement → Suppliers first |
| Catalog Add missing on Scout Shop | Needs **Shop supervisor** (or Admin), not Collect alone |
| Inventory / depreciation blocked | Needs **Stock** facility — Collect no longer implies stock |
| Save blocked with no message | Check the red alert; choose required dropdowns (e.g. census officer); fix highlighted fields |
| “Form already submitted / expired” | Do not double-click Save; wait for Saving… then retry once if needed |
| Opening balances look like `0.00` after save | Confirm FY label (defaults to current year); reopen Finance settings — saved openings should reload |
| Cannot approve own payment | By design (segregation of duties). Another authoriser/DC must act |
| NHQ / payment refused | Finish census collection (NHQ); ensure enough **cash on hand** or **bank** (matching Deduct from); check Due to NHQ / headroom for remittances and bank pays |
| Cannot draw cash from bank | Check bank balance and bank draw headroom (bank minus Due to NHQ) |
| Cannot settle staff credit | Note must be open with outstanding balance; enough balance in the selected source (cash or bank); amount ≤ outstanding |
| Cannot void credit note | Only fully open (never partially settled) notes can be voided |
| Cannot sell on POS | Must be registered cashier, checked in, POS-logged-in, with an **open drawer** session |
| Cheque tender fails | Create an active cheque book (district or shop) first under Cheques |
| Supplier invoice will not post | 3-way match must be **matched**, or enter override remarks |
| GRN over-receive blocked | Qty above PO remaining needs override remarks |
| Trial balance ≠ ops balances | Run openings preview on Chart of Accounts; keep dual-write on until reconciled |
| Scout not found for a leader | Out of group/section scope |
| Cannot assign award | Pathway order / Minimum Service Period, or missing examiner |
| Award request refused | Check group/section, examiner eligibility, pathway, and the 7-day rule; a waiting request for the same badge must be reviewed first |
| Badge chit has no signature | Upload the examiner signature on Badge examiners and the Badge Secretary signature on Staff access |
| Cookie banner keeps returning | Allow cookies for this site, then choose Accept or Essential only again |
| Backup download refused | Enter the current staff password on System backup |
| PIN forgotten | Scout leader asks ADC Admin to issue a new PIN |
| Staff password forgotten | Reset in Warrant DB app (`adm.kalutarascouts.lk`) |
| Print looks unstyled | Use the page Print / PDF control; allow background graphics in the browser print dialog |

---

## Quick URL map

| Module | URL |
| --- | --- |
| Staff login | `/pages/Login.php` |
| Scout login | `/pages/ScoutLogin.php` |
| Dashboard | `/` |
| Scout records | `/pages/Scout.php` |
| Register scout | `/pages/CreateScout.php` |
| Bulk register scouts | `/pages/BulkRegisterScouts.php` |
| Awards / Proficiencies | `/pages/Awards.php` · `/pages/Proficiencies.php` |
| Assign award / badge | `/pages/AssignAward.php` |
| Bulk award request | `/pages/AwardRequest.php` |
| Award requests (review) | `/pages/AwardRequests.php` |
| Request a badge (scout) | `/pages/ScoutAwardRequest.php` |
| Badge chit | `/pages/BadgeChit.php` |
| Badge examiners | `/pages/BadgeExaminers.php` |
| Events | `/pages/Events.php` |
| Progress log | `/pages/ProgressLog.php` |
| Scout report | `/pages/ScoutReport.php` |
| Staff access | `/pages/StaffAccess.php` |
| System integrity | `/pages/Integrity.php` |
| System backup | `/pages/SystemBackup.php` |
| Finance hub | `/pages/Finance.php` |
| Census unpaid / fees / collection | `/pages/CensusUnpaid.php` · `CensusFees.php` · `CensusCollection.php` |
| Invoice / bulk | `/pages/InvoiceCreate.php` · `CensusBulkCollect.php` |
| Cash & bank / Credit notes / Payments | `/pages/FinanceCashBank.php` · `FinanceCreditNotes.php` · `FinanceWithdrawals.php` (cash or bank) |
| Invoice / credit / voucher print | `/pages/InvoiceView.php` · `CreditNoteView.php` · `PaymentVoucherView.php` (+ Print siblings) |
| Bank recon / reports | `/pages/FinanceBankRecon.php` · `FinanceReportStatus.php` · `FinanceReportAnnual.php` · `FinanceReportBalanceSheet.php` · `FinanceReportCashBook.php` · `FinanceReportBankTransactions.php` · `FinanceTrialBalance.php` |
| Accounting (COA) | `/pages/FinanceCoa.php` · `FinanceJournal.php` · `FinanceTrialBalance.php` |
| Cheques / bank import | `/pages/FinanceCheques.php` · `FinanceBankImport.php` |
| Inventory / assets | `/pages/FinanceInventory.php` · `FinanceAssets.php` · `FinanceAssetView.php` · `FinanceAssetDepreciation.php` · `FinanceAssetRevaluation.php` |
| Procurement | `/pages/FinanceSuppliers.php` · `FinancePurchaseOrders.php` · `FinancePoView.php` · `FinanceGit.php` · `FinanceGrn.php` · `FinanceSupplierInvoices.php` · `FinanceThreeWayMatch.php` · `FinanceEdiImport.php` |
| Scout Shop | `/pages/ScoutShop.php` · `ShopCashiers.php` · `ShopCashier.php` · `ShopOrders.php` · `ShopDeliveries.php` · `ShopPosSession.php` · `ShopAccounts.php` · `ShopBillView.php` · `ShopReports.php` |
| Bank & officers / Settings / Admin tx | `/pages/FinanceBankAccount.php` · `FinanceSettings.php` · `FinanceAdminTransactions.php` · `FinanceIntegrity.php` |

---

## Related documents

| Document | Role |
| --- | --- |
| [`USER_GUIDE.md`](USER_GUIDE.md) (this file) | How to use the portal day to day |
| [`CHART_OF_ACCOUNTS.md`](CHART_OF_ACCOUNTS.md) | GAAP COA list with descriptions and journal patterns |
| [`SRS.md`](SRS.md) | Formal requirements |
| [`spec.md`](spec.md) | Architecture and build contract |
| [`census-finance-module-plan.md`](census-finance-module-plan.md) | Finance design and controls |
| [`../README.md`](../README.md) | Setup and project overview |

---

## Revision history

| Version | Date | Changes |
| --- | --- | --- |
| 1.11 | 28 December 2026 | System integrity corrects a register-number group segment that does not match the scout group name |
| 1.10 | 20 December 2026 | Cookie banner and Cookie settings; award requests and Badge Secretary review; badge chits and signatures; Configure pathways; System backup; aged-out scout PIN sign-in; POS till layout; Google tag after Accept |
| 1.9 | 12 December 2026 | Procurement lands on **Suppliers** + sub-nav; PO **Draft→Issued→GIT→GRN→Invoiced** stepper; Accounting / Cash & Bank / Assets sub-navs; Stock & Shop catalog no longer implied by Collect; Bank officers sync Staff Access; View-only capability banners; in-app Confirm dialogs; submit lock / CSRF copy; Tom Select fixed dropdowns; hub tiles gated; Admin TX money helpers |
| 1.8 | 12 December 2026 | Cutover flags explained (dual write vs system of record); Staff access **Facilities** split (suppliers / PO / GRN / stock / shop); desktop **sidebar collapse**; Finance Hub top tabs only (redundant Finance hub shortcuts removed); Shop report sub-tabs replace hub cards; dark-mode contrast for Staff access and bank officers |
| 1.7 | 12 December 2026 | GAAP COA / journals / cutover; cheques; bank import; inventory & fixed assets (depreciation/revaluation); procurement + 3-way match/EDI; Scout Shop (cashiers, POS, drawer, delivery, reports/audit); barcode wedge; links [`CHART_OF_ACCOUNTS.md`](CHART_OF_ACCOUNTS.md) |
| 1.6 | 11 December 2026 | **Finance Hub** reorganized into dedicated category sub-pages (`Overview`, `Collect`, `Follow up`, `Reports`, `Administration`) with a clean enterprise theme; portal-wide **Light / Dark mode theme switch** in the top bar (persisted in `localStorage`, print-safe light fallback); TomSelect dropdowns stay anchored on scroll; Cloudflare Turnstile removed from Scout Records archive and System Integrity (CSRF retained) |
| 1.5 | 10 December 2026 | Chartered Accountant–standard Finance reports (Annual Balance Sheet, Two-Column Cash Book, Bank Transactions Report); Admin-only Finance Transaction Management with required remarks, balance recalculation & audit log; `census_nhq_outstanding()` includes FY opening Due to NHQ |
| 1.4 | 9 December 2026 | Bulk register: optional Enable Register number rule toggle; Badge examiners: internal auto-resync by NIC & read-only personal details, external→internal NIC auto-sync from Warrant DB; sidebar Leaders & warrants link to `/sign-in` |
| 1.3 | 9 December 2026 | Bulk register: Membership Badge + examiner, age on `date_passed_membership_badge`, short under/over age messages, result table + upload history with view/CSV download; assign award age on passed date |
| 1.2 | 6 December 2026 | Full current app: voucher `pay_from` cash (default) or bank; bank charges/interest; Other deposits + Is Staff?; dual control authoriser ≠ DC; section KPI logos; credit-note print amounts |
| 1.1 | 6 December 2026 | Cash vs bank (deposit/draw); payments from cash on hand; staff credit notes and settle-staff-credit vouchers; Due to creditors on hub |
| 1.0 | 5 December 2026 | First full user guide covering youth, programme, access, integrity, and finance modules |
