# Kalutara Scouts Data Portal — Project Spec

**Product:** Kalutara Scouts Data Portal (student / youth scout records)  
**Site:** https://info.kalutarascouts.lk  
**Organization:** Kalutara District Scout Association  
**Companion app:** Kalutara District Administration Data Center V2.0  
**Companion site (Warrant DB / Leaders app):** https://adm.kalutarascouts.lk (files in `public_html/adm.kalutarascouts.lk`, next to this portal in `public_html/info.kalutarascouts.lk`)  
**Companion code:** `Kalutara_Scout_Warrant_DB/` (reference only; do not modify unless integrating shared assets)

This portal **manages Scout (student) profiles and programme records**.  
Leader registration, warrants, and Scout Group master data are owned by the Warrant DB app (`adm.kalutarascouts.lk`) on the same server. This portal **reads** that schema (see `sql/Leaders_schema.sql`) for staff auth, group pickers, and badge-examiner import.

**Doc version:** 1.17 · **Updated:** 28 December 2026  

**Operator guide:** [`docs/USER_GUIDE.md`](USER_GUIDE.md) (all modules). **Chart of Accounts:** [`docs/CHART_OF_ACCOUNTS.md`](CHART_OF_ACCOUNTS.md). **Requirements:** [`docs/SRS.md`](SRS.md). **Finance design:** [`docs/census-finance-module-plan.md`](census-finance-module-plan.md).

---

## 1. Product boundary

| Concern | System of record | Database |
|---------|------------------|----------|
| Scout (student) profiles, awards, proficiencies, scout PINs, badge examiners (local registry) | **This portal** | `kalutar1_info` |
| Scout leaders, people, warrants, training | Warrant DB | `kalutar1_wdb` |
| Scout groups (register, logos, school, reg numbers) | Warrant DB | `kalutar1_wdb` (logo and scarf files in `storage/groups`) |
| Staff accounts (administrator / operator / viewer) | Warrant DB | `kalutar1_wdb.users` |

**Do not** duplicate leader CRUD or group master CRUD in this portal.  
**Do not** write to `kalutar1_wdb` except the one warrant photo write-back described in §4.1 (see the exception note there).  
**Do** read leaders, people, warrants/posts, and groups from `kalutar1_wdb` for dropdowns, labels, examiner candidates, and report context.  
**Do** write scout youth data and the local examiner registry only into `kalutar1_info`.

Legacy UI screenshots under `Scout Data Portal/*.png` describe student flows (report, awards, proficiencies). Leader **create/edit** screens in those images are **out of scope** for this app — use WDB instead. Registering a WDB leader as a **badge examiner** (local copy) is in scope.

---

## 2. Architecture

```
Browser  →  info.kalutarascouts.lk
                 │
                 ├─ Staff UI / Scout PIN UI  (this PHP app)
                 │
        ┌────────┴────────┐
        ▼                 ▼
 kalutar1_info        kalutar1_wdb
 (scouts, awards,     (users, leaders, people,
  scoutprof,          warrants, appointment_posts,
  badge_examiner, …)  scout_groups, …)
  — see sql/Leaders_schema.sql
        ▲                 ▲
        │                 │
        │            adm.kalutarascouts.lk
        │            (Warrant / Leaders app; photos in storage/*)
```

| Layer | Path / note |
|--------|-------------|
| Config | `config.php` — two MySQL connections |
| Scout DB | `kalutar1_info` ← `sql/kalutar1_info.sql` (only SQL dump for this app) |
| Warrant DB | `kalutar1_wdb` — read staff users, groups, leaders/people/warrants (no schema ownership here; reference dump `sql/Leaders_schema.sql`) |
| Theme | Match WDB `public/assets/app.css` tokens and brand |
| Auth (staff) | Same mechanism as WDB staff sign-in |
| Auth (scout) | Register number + admin-issued PIN. Aged-out scouts may still sign in |
| Cookies / cache | Consent cookie `ks_consent`; preference cookies after Accept; `sw.js` caches static files after Accept |
| Google tag | `GTM-K8P8FZ88` printed once immediately after `<head>` (`includes/analytics.php`); Analytics storage denied until Accept |
| Scene background | `img/background.webp` / `img/background.jpg` via `serve_background.php` |

---

## 3. Databases

### 3.1 `config.php` (required shape)

**Shared MySQL user:** `kalutar1_scdata` — already granted access to both `kalutar1_info` and `kalutar1_wdb` on the same host. Use the same username/password for both connections; only the database name differs.

```php
$servername = 'localhost';
$username   = 'kalutar1_scdata';
$password   = '…';  // same credentials for both DBs

// Scout / student data (read-write)
$conn = new mysqli($servername, $username, $password, 'kalutar1_info');

// Leaders + groups + staff accounts (read; staff auth).
// Exception: one photo write-back (leaders.photo_path) from examiner upload; see §4.1.
$conn_wdb = new mysqli($servername, $username, $password, 'kalutar1_wdb');
```

Use `utf8mb4`, prepared statements, Asia/Colombo (`+05:30`) where dates matter. Prefer PDO or mysqli consistently; dual connections must both be available at bootstrap.

**Grants (done):** `kalutar1_scdata` has access to `kalutar1_wdb` as well as `kalutar1_info`. Even if the grant is broad (`GRANT ALL`), **application code must never INSERT/UPDATE/DELETE against `kalutar1_wdb`** — use `$conn_wdb` only for SELECT (staff auth, groups, leaders/people/warrants for examiner import). All scout youth and local examiner writes go through `$conn` → `kalutar1_info`.

### 3.2 `kalutar1_info` — scout youth data only

**Canonical update script:** `sql/kalutar1_info.sql` (run manually on the server).  
It **only** alters `kalutar1_info`. It does **not** modify `kalutar1_wdb`.

#### Kept / youth tables

| Table | Role |
|--------|------|
| `scout` | Youth profile + PIN, WDB group bind, lifecycle, consent, emergency |
| `scoutaward` | Awards earned (`sc_RegNo`, `sca_Name`, `CompleteDate`, `age`, …) |
| `scoutprof` | Proficiencies earned |
| `sc_award` | Award catalogue (+ section, sort, active, progressive flags) |
| `sc_profeciency` | Proficiency catalogue |
| `scoutsection` | Youth sections: Supipi, Singithi, Cub, Scout, Rover (`SU`/`SI`/`CU`/`SC`/`RO`) |
| `sc_profilepic` | Scout photos |
| `scout_guardian` | Parent / guardian household contacts |
| `scout_section_history` | Section progression timeline |
| `scout_activity_log` | Audit trail (create/edit/PIN/award actions) |
| `scout_event` | Camps, hikes, courses, ceremonies |
| `scout_attendance` | Event attendance + optional camping nights |
| `scout_import_batch` | Bulk scout CSV register batches (`filename`, `uploaded_by`, counts, `status`, `section_name`, `result_json`, timestamps) |
| `info_settings` | Portal settings (census year, PIN policy, finance display) |
| `census_fee` / `census_fee_history` | Scout & leader census fees per year |
| `census_collection_period` | Open / finished census collection per year |
| `scout_census_payment` / `leader_census_payment` | Census payment ledgers |
| `finance_invoice` / `finance_invoice_line` | Numbered receipts/invoices (`payer_type`: scout, leader, donor, other) |
| `finance_account` / `finance_ledger_entry` | Cash, bank, due_to_nhq, due_to_creditors ledger (incl. `bank_charge`, `bank_interest`, `staff_credit*`, `cash_payment`) |
| `finance_bank_transfer` | Cash ↔ bank (deposit, cash draw) plus bank-only charge / interest |
| `finance_credit_note` | Staff personal cash advances (`KS-CN-…`); Due to creditors |
| `finance_withdrawal` / `finance_payment_voucher` | Dual-approved payments; `pay_from` cash (default) or bank; settle staff credit via `credit_note_id` |
| `census_nhq_remittance` | NHQ remittance register |
| `finance_fy` / `finance_bank_reconciliation` | FY open/close and monthly bank recon |
| `finance_staff_capability` / `finance_audit_log` | Finance roles and money audit trail |
| `award_request` / `award_request_line` | Award and proficiency requests (`AR-YYYY-…`); created by `ensure_award_request_schema()` |
| `system_backup` | Backup register; SQL files in `storage/backups` (web access denied) |

#### Dropped from `kalutar1_info` (live in Warrant DB)

| Dropped table | Reason |
|---------------|--------|
| `users`, `user_role` | Staff auth → `kalutar1_wdb.users` |
| `sc_master`, `scm_position`, `scm_qualification`, `sm_*`, `scoutmasterleft` | Leaders → WDB |
| `sc_grouplist` | Groups → `kalutar1_wdb.scout_groups` |
| `scdatatbl` | Junk stub |
| `scoutleft` | Migrated into `scout.left_date` / `membership_status` then dropped |

#### Important `scout` columns (after update script)

| Column | Purpose |
|--------|---------|
| `access_pin`, `pin_issued_at`, `pin_issued_by` | Scout PIN login |
| `wdb_group_id` | Link to `kalutar1_wdb.scout_groups.id` (no cross-DB FK) |
| `sc_Group` | Denormalized display name (synced when picking WDB group) |
| `preferred_name`, `nic`, `school_name`, `grade_class`, `patrol_name` | Profile enrichment |
| `investiture_date`, `membership_year` | Programme / census |
| `membership_status` | `active` / `inactive` / `transferred` / `aged_out` / `left` (archive, don’t hard-delete) |
| `left_date`, `left_reason`, `transfer_to_group`, `archived_at` | Lifecycle |
| `blood_group`, `allergies_note` | Short safety notes only — **not** full medical files |
| `photo_consent`, `data_share_consent` | Privacy consents |
| `emergency_*` | Emergency contact on the scout record |
| `staff_notes` | Staff-only notes |

### 3.3 `kalutar1_wdb` — bind only (read)

Canonical reference: **`sql/Leaders_schema.sql`** (Warrant Register tables for `kalutar1_wdb`).

| Table | Use in Scout Data Portal |
|--------|---------------------------|
| `users` | Staff sign-in (`username`, `password_hash`, `role`, `is_active`, `activated_at`) |
| `scout_groups` | Group dropdown / labels (`id`, `name`, `registration_number`, `school_or_institute`, `logo_path`, `scarf_path`, `is_active`, …). `logo_path` / `scarf_path` are file names in `storage/groups` (§4.1) |
| `leaders` | Examiner candidate key (`id` → local `badge_examiner.wdb_leader_id`; `person_id`, `registration_number`, `scout_group_id`, `photo_path`, `is_active`). `photo_path` is a file name in `storage/leader-photos` |
| `people` | Name + contact via `leaders.person_id` (`full_name`, `phone`, `email`, `address`). Profile picture file name in `storage/profiles` when the live schema has a photo column |
| `users` | Staff sign-in. Profile picture (when the live schema has a photo column) is a file name in `storage/profiles`; if empty, the linked person's profile photo is used (§4.1) |
| `warrants` | Active warrant number (`warrant_number`, `status = 'active'`, `appointment_post_id`, `scout_group_id`) |
| `appointment_posts` | Warrant appointment title (e.g. Scout Leader) used for examiner eligibility |
| `leader_district_appointments` + `district_posts` | Current district posts (retired_on IS NULL) for District Officer / commissioner eligibility |
| `scout_sections` | Optional cross-check; youth portal prefers local `scoutsection` |

#### Examiner candidate field mapping

| Portal examiner field | WDB source |
|-----------------------|------------|
| `wdb_leader_id` | `leaders.id` |
| `full_name` | `people.full_name` |
| `warrant_no` | `warrants.warrant_number` (fallback `leaders.registration_number`) |
| `position_name` | `appointment_posts.name` and/or `district_posts.name` |
| `group_name` / `school_name` | `scout_groups` via `leaders.scout_group_id` (or warrant group) |
| `address` / `contact_number` / `email_address` | `people.address` / `people.phone` / `people.email` |

Implementation: `includes/examiners.php` (`fetch_wdb_examiner_candidates*`). Eligible positions: Scout Leader / Group Scout Leader / District Officer / District (Scout) Commissioner / ADC — **not** Assistant Scout Leader. Manual registration is allowed when WDB import returns no rows (`wdb_leader_id` may be NULL).

### 3.4 Local examiner + programme bind columns (`kalutar1_info`)

| Table / columns | Purpose |
|-----------------|---------|
| `sc_profilepic` | Current scout passport bust photo path (`uploads/scouts/…`) |
| `badge_examiner` | Local registry of examiners. `examiner_type` is `internal` (Scout Leader / District Officer, optional `wdb_leader_id`) or `external` (outside professional person: own name, `nic`, address, contact number, email, photo; no warrant link; `position_name` = `External Examiner`). External examiners link to proficiency badges only. `photo_path` is a local upload `uploads/examiners/…`, or a warrant file `storage/leader-photos/…` / `storage/profiles/…`, or `wdb:…` which is treated as a warrant file name) |
| `badge_examiner_award` | Many-to-many: which award catalogue ids an examiner may pass (one award ↔ many examiners, one examiner ↔ many awards) |
| `badge_examiner_proficiency` | Many-to-many: which proficiency catalogue ids an examiner may assess (one badge ↔ many examiners, one examiner ↔ many badges) |
| `sc_award.sort_order` / `min_service_months` / `is_active` | Award pathway step (0 = off pathway), Minimum Service Period in months, and active flag. Inactive awards keep their stored step but are ignored by pathway checks (§9.4) |
| `scoutaward` / `scoutprof` examiner_* | Snapshot of examiner id/name/position/warrant on each pass |
| Parent id columns | Added nullable, no foreign key, names kept: `scout.section_id`, `scout_section_history.section_id`, `sc_award.section_id`, `sc_profeciency.section_id`, `scoutaward.award_id`, `scoutprof.proficiency_id`. Screens still show the name columns. Junior Scout and Senior Scout point at the Scout section id and keep their own label |

---

## 4. Appearance (Kalutara District branding)

**Brand assets:** `img/favicon/` (Kalutara District diamond emblem — purple field, gold border, stupa + fleur-de-lis). Wired via `includes/brand.php`.

| Token | Value |
|--------|------|
| `--purple` / chrome | `#5B2C8A` |
| `--purple-deep` | `#3F1C63` |
| `--gold` | `#F5C518` |
| `--ink` | `#1A1224` |
| `--paper` | `#F7F5FA` |
| `--card` | `#ffffff` |
| `--line` | `#E4DDEA` |
| Display | `"Fraunces"` |
| UI | `"DM Sans"` |

**Layouts**

- **Staff:** fixed purple mast (logo + product name, signed-in profile picture or initial), dark sidebar (collapsible to icons on desktop; drawer on small screens), scrollable content, footer — professional admin shell. Light/dark theme and sidebar collapse preference persist in `localStorage`.  
- **Auth (staff / scout PIN):** centered brand card with large emblem from `img/favicon/android-chrome-512x512.png`.  
- **Reports / scout profile:** official brand header/footer (district emblem + SLSA / Kalutara titles); Scout group logo & scarf thumbnails from WDB `scout_groups.logo_path` / `scarf_path`, read from `storage/groups` (§4.1).  

Legacy `Scout Data Portal/*.png` define **fields and flows only**, not colours.

### 4.1 Images from the Warrant site (`adm.kalutarascouts.lk`)

The Warrant site is a sibling folder on the same server: `public_html/adm.kalutarascouts.lk`. Its images are not served to this portal through the public address, because the portal’s image rules only allow its own origin. The portal therefore reads these files from disk and serves them from its own address.

| Picture | Warrant folder | Stored value (example) | Shown where |
|---------|----------------|------------------------|-------------|
| Leader / examiner portrait | `storage/leader-photos` | `leaders.photo_path` = `71605e3c0c9e1c5050e1ff0eb44df7f1.png` | Badge examiner list, profile, register form |
| Profile picture (staff account and people profile) | `storage/profiles` | `users` / `people` photo = `abc.png` | Staff header (mast) avatar; scout / examiner portrait fallback |
| Group logo and scarf | `storage/groups` | `scout_groups.logo_path` = `group-logo.png` | Scout report and My profile group strip |

**Resolution rules (current build)**

1. A value that is already a portal upload (`uploads/examiners/…`, `uploads/scouts/…`, `uploads/badges/…`, `uploads/awards/…`) is read from this portal’s own `uploads` folder when the file exists.
2. A value that is a file name, `leader-photos/…`, `profiles/…`, `groups/…`, `storage/…`, `wdb:…`, or a public address on `adm.kalutarascouts.lk` is reduced to the matching `storage/…` path.
3. The matching file is checked on disk under the sibling folder `adm.kalutarascouts.lk` (or `adm.kalutarascouts.lk/public`, or `WDB_UPLOAD_ROOT` when set). When the file exists, the page links to `pages/WdbPhoto.php?f=storage/…`, which streams the file.
4. When the file is not found on this server, the public address `https://adm.kalutarascouts.lk/storage/…` is used as a fallback.
5. Only `jpg`, `jpeg`, `png`, `gif`, and `webp` names are accepted. Paths with `..`, other hosts, or PHP files are refused.

**Signed-in staff profile picture from Microsoft 365 (Microsoft Graph):** when `MS_TENANT_ID`, `MS_CLIENT_ID`, and `MS_CERT_PATH` (plus `MS_CERT_KEY_PATH` unless the key is in the same PEM) are set in `.env`, the header picture is the staff member’s Microsoft 365 photo, found by the staff email in `kalutar1_wdb.users.email`. The portal signs in to Graph as the Entra application with its certificate (client credentials with a signed assertion; no client secret, no SMTP) and calls `GET /users/{email}/photo/$value`. If the address is an alias, it looks the user up by `mail`. The application needs the `User.Read.All` application permission with admin consent (`Mail.Send` alone does not allow reading photos). The PEM files stay outside `public_html`. `pages/AdminPhoto.php` serves the picture from the portal’s own address and caches it on disk (`MS_PHOTO_CACHE_DIR`, default the system temp folder): 24 hours for a photo, 1 hour for “no photo”, 10 minutes after a Graph error. When Graph has no picture, the warrant profile picture below is used. Code: `includes/msgraph.php`.

**Warrant profile picture fallback:** at sign-in the portal reads the user’s photo column from `kalutar1_wdb.users` when present (email is used to find the matching `people` row when the user row has no link). The picture is cached in the session as `staff_photo` and shown from `storage/profiles`. If there is no picture, the header shows the first letter of the name.

**Examiner portrait order:** local upload (when the file exists) → live `leaders.photo_path` in `storage/leader-photos` → live `people` profile photo in `storage/profiles` → stored value. A manual examiner with no photo gets an upload field. An upload is saved locally, copied to `storage/leader-photos` on this server when the sibling folder exists, and written to `leaders.photo_path` for a linked warrant leader.

**Exception to the read-only rule:** the photo write-back above is the only write to `kalutar1_wdb` (an `UPDATE` on `leaders.photo_path`). It is attempted on upload; if it fails, the upload is still saved and the page reports that the warrant registry was not updated. This needs an explicit owner decision because §3.1 and FR-42/FR-43 in `docs/SRS.md` say the portal never writes to `kalutar1_wdb`.

---

## 5. Authentication

### 5.1 Staff (same mechanism as Warrant DB)

Reference: `Kalutara_Scout_Warrant_DB/app/Auth/Authenticator.php` + `PasswordHasher.php`.

| Rule | Detail |
|------|--------|
| Credentials | `kalutar1_wdb.users` — `username` + `password_hash` |
| Hash | `password_verify`; WDB uses **Argon2id** (`PASSWORD_ARGON2ID`). Support Argon2id and existing bcrypt hashes. |
| Active check | `is_active = 1` and `activated_at IS NOT NULL` (same as WDB) |
| Session | Native PHP session; `session_regenerate_id(true)` on success; store `user_id`, role, display name |
| CSRF | Session CSRF token on all staff POSTs (align with WDB) |
| Roles | Map WDB roles into portal capabilities: |

| WDB `users.role` | Portal capability |
|------------------|-------------------|
| `administrator` | Full scout CRUD, catalogs, badge examiners, issue/reset PIN, assign awards/proficiencies |
| `operator` | Register/edit scouts, register examiners, assign awards/proficiencies, view reports |
| `viewer` | Read-only scout lists, dashboard, and reports |

The WDB role decides whether district-level staff can write. What a staff member can **see** is decided by the access level in §5.3.

**Do not** maintain a separate staff password table in `kalutar1_info`. One district staff account signs into WDB and into this portal with the same credentials.

### 5.2a Warranted leader sign-in (NIC + PIN)

Code: `includes/leader_auth.php`, tab **Scout leader** on `pages/Login.php` (`?mode=leader`, Turnstile action `leader-login`).

| Rule | Detail |
|------|--------|
| Identifier | NIC, normalised to `^\d{9}[VX]$` or `^\d{12}$`, matched to `kalutar1_wdb.people.nic` (read only) |
| Secret | `people.pin`: `enc1:` + base64(nonce 12 ‖ tag 16 ‖ ciphertext), AES-256-GCM, AAD `person:{id}` (older: `warrant:{id}`); plain text also accepted, as in the Leaders app. Key: `PIN_ENCRYPTION_KEY` in `.env`, base64 of 32 bytes, **identical** to the Leaders app key. Without it, sealed PINs cannot be checked and sign-in fails (error logged) |
| Eligibility | `leaders.is_active = 1` and a `warrants` row with `status='active'` and `valid_until >= CURDATE()`; PIN is checked first, so the "warrant not active" message only reaches someone who knows the PIN |
| Rate limit | Table `portal_login_attempts` in `kalutar1_info`: 8 failures per IP / 15 min and 8 per NIC / 60 min; cleared for the NIC on success; rows older than 1 day purged |
| Session | `auth_type=staff`, `login_via=nic`, `user_id = -people.id` (cannot clash with `users.id`), `person_id`, `leader_id`, `user_role=viewer`, `username = name + [last 4 of NIC]` (fits `actor_name` VARCHAR(60)), `staff_leader_photo` for the header picture |
| Access level | `staff_access_refresh()` looks the person up by `people.id` (`access_lookup_leader($conn_wdb, '', $personId)`), and applies a `portal_staff_access` override of the staff account with the same email. Never administrator |
| Nav | No "Manage staff account" link; "Leaders & warrants" link only at district level |

### 5.3 Staff access levels

Code: `includes/access.php`. The level is computed at sign-in from `kalutar1_wdb` (read only), cached in `$_SESSION['staff_access']` for 5 minutes, and can be overridden per account by an administrator.

| Level | Who | Sees | May change |
|-------|-----|------|------------|
| `district` | WDB administrators; staff with a current district appointment (`leader_district_appointments` + `district_posts`) or an active warrant in a `district` appointment post | All scouts, full dashboard, all admin pages (administration only for administrators) | Follows the WDB role: operator writes, viewer reads |
| `badge_secretary` | Staff whose district post or warrant post is named “Badge Secretary” | All scouts and their progress; goes to Scout records instead of the dashboard | Record, correct and remove awards and proficiencies (`AssignAward`, `AssignProficiency`, `EditProgress`). Nothing else |
| `leader` | Staff matched by `people.email` to an active `leaders` row with no district or Badge Secretary post | Only scouts of the leader’s Scout group (`leaders.scout_group_id` and active `warrants.scout_group_id`) and section (`scout_sections.code`); a group-only dashboard | Event attendance for those scouts. No scout, catalogue, examiner, PIN, award or proficiency editing |
| `none` | Signed in, no leader record and no override | Nothing (`pages/unauthorized.php` explains) | Nothing |

Resolution order: administrator → `district`; else the override in `portal_staff_access`; else the warrant lookup (`access_lookup_leader`, classified by `access_classify_leader_rows`). Overrides live in `kalutar1_info.portal_staff_access` and are edited on `pages/StaffAccess.php` (administrators only).

District Official **module ops** are stored in `portal_district_ops.ops_json` (`district_ops_*` in `includes/access.php`). Finance facility ticks are separate keys — `finance_suppliers`, `finance_po`, `finance_grn`, `finance_stock`, `finance_shop_cashier`, `finance_shop_supervisor` — and sync into `finance_staff_capability` (procurement / shop flags). A legacy `finance_procurement` tick expands to all four procurement/stock ops on normalize. Page gates use `finance_can_suppliers()`, `finance_can_po()`, `finance_can_grn()`, `finance_can_stock()`, and shop helpers. **`finance_can_stock()` does not fall back to Collect.** Scout Shop catalog manage requires `finance_can_shop_supervisor()` (or Admin), not Collect. `district_ops_save` / `district_ops_clear` keep capability in sync; Bank & officers save/clear updates finance role ops in both stores (facilities preserved on role save). Inventory item create/update and direct stock txns (`in`/`out`/`adjust`) re-check Stock capability inside helpers.

Finance Hub UI: `components/FinanceNav.php` category tabs; module sub-navs `AccountingSubNav.php`, `CashBankSubNav.php`, `ProcurementSubNav.php`, `AssetsSubNav.php`, `ShopSubNav.php`. Procurement hub entry is `FinanceSuppliers.php`. PO view (`FinancePoView.php`) renders a Draft→Issued→GIT→GRN→Invoiced stepper. Shared UX: `js/portal-selects.js` (body-parented Tom Select pinned with `position:fixed` on scroll), `js/portal-confirm.js` (`data-ks-confirm`), `js/finance-forms.js` (money validation + submit lock). View-only facility pages call `render_finance_capability_notice()`.

Scope for SQL is built by `access_scout_scope_sql($alias, $withSection)`:
- district / badge secretary: `1=1`
- leader: `(wdb_group_id IN (…) OR (COALESCE(wdb_group_id,0)=0 AND sc_Group IN (…names…)))` plus, when `$withSection`, `sc_Section IN (…values with the leader’s section code…)`. The dashboard and notifications use `$withSection = false` (whole group); lists, reports and attendance use the section too.
- anyone else: `0=1`

`access_reg_in_scope($conn, $reg)` checks one scout; the report, attendance picker and every attendance save use it. An out-of-scope scout is reported as not found.

Gates: `require_scout_viewer()` (index, Scout, ScoutReport), `require_district_writer()` (also `require_writer()`: register, edit, PIN, catalogues, examiners, events create/edit), `require_progress_editor()` (assign and edit progress), `require_attendance_marker()` (Events list read-only, EventAttendance). Capabilities: `access_can_manage()`, `access_can_edit_progress()`, `access_can_mark_attendance()`, `access_sees_all_scouts()`, `access_can_remove_examiner_link()` (administrator only).

Migration note: staff who were operators or viewers before this version keep access only when their email links to a leader or district post. Others show as `none` until an administrator links them in the Leaders app or sets an override on Staff access.

Optional later: SSO cookie domain `.kalutarascouts.lk` — out of scope for v1 unless both apps share session storage carefully.

### 5.2 Scout login (register number + PIN)

Pattern parallels WDB public “NIC + owner PIN”, adapted for youth:

| Rule | Detail |
|------|--------|
| Identifier | `scout.sc_RegNo` (e.g. `KL/12/SC/52`) |
| Secret | Admin-generated PIN (recommend **4–6 digits**, same spirit as WDB owner PIN; UI must not advertise length if matching WDB public copy style) |
| Storage | Prefer **hash** (`password_hash` / `password_verify`) on `scout.access_pin` for simplicity **or** AES-GCM like WDB `OwnerPinCipher` if sharing `PIN_ENCRYPTION_KEY` — choose one and document in config |
| Issue | Admin/operator action “Issue PIN” / “Reset PIN” on scout record; show PIN **once**; optionally email ADC Admin (reuse Graph later) |
| Session | Separate scout session keys, e.g. `scout_auth_id`, `scout_reg_no`; clear when leaving scout area |
| Scope | Scout may **only** view own profile / report (awards, proficiencies), request a badge, and download own badge chits. No staff menus. Aged-out membership may still sign in; inactive, transferred, and left records stay closed. |
| Rate limit | Cap PIN attempts per IP + reg no (mirror WDB rate limiting idea) |

Login screen copy (aligned with WDB tone):

- Title: Scout profile access  
- Fields: Registration number, Access PIN (password field + show/hide)  
- Note: “Forgot your PIN or do not have one? Ask your scout leader to contact ADC Admin. You cannot reset a PIN yourself.”

Scout self-service (`pages/MyDetails.php`): a signed-in scout can edit preferred name, telephone, email, address, school, grade, emergency contact, guardians (reusing `parse_guardians_from_post` / `sync_scout_guardians`), and the profile picture (`save_scout_photo`, photo consent required). Name, date of birth, gender, section, group and registration number are read-only. There is no PIN change or reset in the scout area. Writes go to `kalutar1_info` only; changes are logged with actor type `scout`.

Mobile sign-in (`css/portal.css`, auth section): at 860 px and below a short artwork strip, then a rounded sheet with a compact brand row, 3 rem inputs at 16 px, full-width stacked buttons, safe-area padding, scaled Turnstile under 360 px, and no artwork strip in short landscape.

---

## 6. Feature scope (this portal)

Research inputs: SLSA Youth Programme 2021 (sections + progressive awards), Scout Manager / TroopBook / MySummitKeep membership patterns, Scouts Australia digital principles, UK Scouts GDPR record-keeping.

### 6.1 Public / scout

| Feature | Description |
|---------|-------------|
| Scout sign-in | Reg no + PIN |
| My profile / report | Personal details, awards/proficiencies in tables (with badge images), section history; full-width on screen, A4 on print. Each pass has **Download badge chit** |
| Request a badge | `pages/ScoutAwardRequest.php`: one progress award or proficiency for the signed-in scout; waits for Badge Secretary approval |
| My attendance (read) | Events the scout is registered for / attended |
| Sign out | Clears scout session |
| Cookie banner | Accept / Essential only; Cookie settings in the footer |

### 6.2 Staff — core

| Feature | Description |
|---------|-------------|
| Staff sign-in | WDB username/password |
| Scout register / edit / list | CRUD on `kalutar1_info.scout`; single register/update checks section age on **join date** (short under/over age messages) |
| Bulk register scouts | `pages/BulkRegisterScouts.php` + `includes/scout_bulk.php`: one-section CSV; Membership Badge + examiner; creates scout + award; section/award age on **`date_passed_membership_badge`**; `scout_import_batch` history with view/CSV download |
| Archive / lifecycle | Mark inactive, transferred, aged_out, left — **no hard delete** of history |
| Group picker | **Read** active rows from `kalutar1_wdb.scout_groups` |
| Section picker | Local `scoutsection` (SLSA youth ages) |
| Guardians | Manage `scout_guardian` (primary + emergency) |
| Scout passport photo | Upload on register/edit; stored in `sc_profilepic`; shown on Scout Profile Report / My profile |
| Award / proficiency catalogs | `sc_award` / `sc_profeciency` |
| External badge examiners | Sub-module of Badge examiners (**Register external examiner**). Records an outside professional person with name, NIC, address, contact number, email, and photo, and the proficiency badges they examine (many-to-many). Kept in `kalutar1_info` only; appear on Assign proficiency for their linked badges; never listed for awards. See §9.6 |
| Badge examiners | Register from WDB leaders mapping or manual form; edit contacts; set award and proficiency eligibility separately (many-to-many junction tables); keyword search; portrait from the warrant folders (§4.1) or a manual upload |
| Award pathway | Administrator sets each award’s pathway step per scout section (`sort_order`, 0 = off pathway) and its Minimum Service Period in months, including the **Configure pathways** form on `pages/Awards.php`; see §9.4 |
| Award requests | Leaders/admin submit `pages/AwardRequest.php`; scouts submit `pages/ScoutAwardRequest.php`; Badge Secretary reviews `pages/AwardRequests.php`. Approval writes the pass. See §9.7 |
| Badge chits | `pages/BadgeChit.php` A5 log-book chit with examiner and Badge Secretary signatures |
| System backup | Administrator `pages/SystemBackup.php`; cron `cron/backup.php`; see §9.8 |
| System integrity | Administrator-only page that fills blank values from data the portal already holds; see §9.5 |
| Keyword search | Opt-in search box on Award catalogue, Proficiencies, Badge examiners, and Events tables (`data-ks-search="1"`) |
| Assign award / proficiency | Insert earned rows with required examiner eligible for that badge only; age string `Y Years M Months D Days`; catalogue min/max ages enforced on **completion (passed) date** (short under/over age messages) |
| Examiner eligibility picker | Replaces the checkbox container on Badge examiners, Award catalogue and Proficiencies. `render_examiner_eligibility_checklist()` outputs a search box, a hidden candidate list, and a “Currently allowed” list (`js/portal-picker.js`, CSS `.ks-picker*` in `css/admin.css`). The form still posts `award_ids[]`, `proficiency_ids[]` or `examiner_ids[]`. Administrators get **Remove**; others see saved items locked, and `examiner_links_merge_locked()` keeps stored links on the server when a non-administrator saves |
| Progress log | `pages/ProgressLog.php` (Badge Secretary and district level): award and proficiency add / edit / remove entries from `scout_activity_log` with scout, details (previous passed date and examiner on a change), actor and `meta_json.acting_as`. `log_scout_activity()` adds `acting_as` (access level) and `sign_in` (`account` or `nic`) to every staff entry |
| Staff access page | Point-form description of each role, per-account table and override form (`pages/StaffAccess.php`); no explanatory paragraph |
| Edit / remove earned progress | `pages/EditProgress.php` (Badge Secretary and district writers): change passed date and examiner (only those allowed for the badge) or remove the record; age recomputed, highest award refreshed, logged. Linked from the **Edit** column of the staff scout report |
| Scout report | By reg no; full-width web view; A4 print/PDF with official district brand header/footer, group logo + scarf from WDB, multi-page flow (natural breaks only), examiner + camping nights. Awards/proficiencies shown in tables, each with **Download badge chit** |
| Issue / reset scout PIN | Admin/operator; show once |
| Leaders / groups manage | **Link out** to `https://adm.kalutarascouts.lk/sign-in` (CRUD stays in the Warrant app) |

### 6.3 Staff — professional (added)

| Feature | Why it matters | Data |
|---------|----------------|------|
| **Guardian / household contacts** | Industry standard youth roster; contact parents not children | `scout_guardian` |
| **Emergency contact + short safety notes** | Camp readiness without storing full medical files | `scout.emergency_*`, `blood_group`, `allergies_note` |
| **Photo / data-share consent** | Child privacy by design | `photo_consent`, `data_share_consent` |
| **Membership lifecycle & archive** | Keep history; filter active rosters | `membership_status`, left/transfer fields |
| **Section progression history** | SLSA Singithi→Cub→Junior→Senior→Rover path | `scout_section_history` |
| **SLSA progressive awards alignment** | Membership → Scout Award → CCA → PMSA → PSA (+ Cub stars) | `sc_award` flags |
| **Events + attendance + camp nights** | Programme delivery; supports camping-night award rules | `scout_event`, `scout_attendance` |
| **Activity / audit log** | Accountability for youth data changes | `scout_activity_log` |
| **CSV roster import / export** | Bulk scout register (Membership Badge) + roster/table CSV/PDF export | `scout_import_batch` (+ `result_json`) · `BulkRegisterScouts.php` · table export UI |
| **Analytics dashboard** | Section KPIs with logos from `img/{Supipi\|Singithi\|Cub\|Scout\|Rover}/android-chrome-192x192.png` (Progress link → filtered Scout roster), Chart.js trends/distribution, activity feeds, membership calendar (Joins / Awards / Badges) | Queries on `scout`, `scoutaward`, `scoutprof`, logs + WDB group count |
| **District finance** | Census fees/collection/NHQ; invoices (incl. Other deposits + Is Staff?); cash & bank (deposit/draw/charge/interest); credit notes; dual-control vouchers with `pay_from` cash\|bank; recon; FY reports | Tables created by `ensure_finance_schema()` — see `docs/census-finance-module-plan.md` |
| **Badge examiner registry** | Every award/badge pass names a Scout Leader or District Officer | `badge_examiner` (+ WDB read map) |
| **Age-band alerts** | Flag scouts near section age limits | `scoutsection` age min/max + DOB |
| **Highest award auto-suggest** | Keep `sc_highestAwd` consistent with `scoutaward` | App logic |
| **Printable individual + group reports** | ADC / Group Leader packs | Report templates |
| **PIN self-service policy** | 4–6 digit PIN; rate limits; admin reset | `info_settings` + auth |

### 6.4 Explicitly out of scope

- Anything that **writes** to `kalutar1_wdb`  
- Warrant inquiry, warrant PDF, HQ custody  
- Leader create/edit/training **in WDB** (local examiner registry is allowed)  
- Scout group create/edit/logos/certificates  
- Staff account create (done in WDB)  
- Full medical record storage / EHR  
- Parent login portal (v1 uses scout PIN only; guardians are contact records)

---

## 7. UI reference (student flows)

Folder: `Scout Data Portal/`

| Images | Flow to implement here |
|--------|-------------------------|
| `(2)(3)` | Landing + login patterns → restyle as WDB public/sign-in; staff vs scout entry |
| `(5)`–`(12)` | Scout report + award/proficiency tables |
| `(13)` | **Not** local user create — staff accounts live in WDB; optional redirect |
| `(14)(15)` | Award / proficiency catalog forms |
| `(16)` | Leader registration → **WDB** only |
| `(17)` | New scout registration (student) |
| `(18)(19)` | Assign award / proficiency to scout |

Navigation (staff):

- Dashboard  
- Scout records  
- Register scout  
- Award catalogue / Proficiencies  
- Assign award / badge  
- Badge examiners  
- Events  
- Scout report  
- Open Leaders app (external link to WDB)  
- Sign out  

Scout nav: Profile / Report only + Sign out.

---

## 8. Implementation phases

### Phase 0 — Dual DB + theme

1. Dual connection bootstrap in `config.php`.  
2. Port WDB CSS tokens / public+staff shell into this app (`css/portal.css` or vendored `app.css` subset + brand logo).  
3. Remove or hide Leaders / Groups / Positions **write** UIs; replace group fields with WDB reads.

### Phase 1 — Staff auth against `kalutar1_wdb.users`

1. Sign-in form matching WDB sign-in card.  
2. `password_verify` + active/activated checks.  
3. Role gates for admin/operator/viewer.  
4. CSRF on POSTs.

### Phase 2 — Scout data + WDB group bind

1. Scout CRUD on `kalutar1_info`.  
2. Group `<select>` from `kalutar1_wdb.scout_groups WHERE is_active = 1`.  
3. Store `wdb_group_id` (+ display name).  
4. Lists/reports show group name from WDB join when possible.

### Phase 3 — Scout PIN access

1. Schema columns for PIN.  
2. Admin issue/reset PIN.  
3. Scout login + own report only.  
4. Rate limiting + clear session rules.

### Phase 4 — Awards / proficiencies / report

1. Catalogs + assign screens (from screenshot field lists).  
2. Scout report with corrected age text; badge images once in tables (not repeated on cards).  
3. Print stylesheet (A4 multi-page flow; unlock shell overflow/height; hide nav/actions; awards/proficiencies as tables with images; no forced section page breaks).

### Phase 5 — Professional membership features

1. Guardians, emergency, consent fields on register/edit.  
2. Lifecycle archive UI (status filters; restore).  
3. Section history on promote/transfer.  
4. Events + attendance (camping nights).  
5. Audit log writes on create/update/PIN/award/examiner.  
6. Analytics dashboard (charts + membership calendar) + CSV import/export (bulk scout register with Membership Badge, batch history).  
7. Age-band alerts near section limits.  
8. Badge examiner registry bound to `sql/Leaders_schema.sql` read path; required examiner on award/proficiency assign.

### Phase 6 — District census and finance (implemented)

1. `ensure_finance_schema()` creates census/finance tables on first Finance use (no separate dump required).  
2. Invoices → cash; census also → Due to NHQ; Other deposits / donations → cash only.  
3. Cash ↔ bank deposit and draw; bank charge and bank interest posts.  
4. Staff credit notes → cash + Due to creditors; settle via payment voucher.  
5. Payment requests store `pay_from` (`cash` default, `bank` optional); dual control authorize → DC approve → `KS-PV-…` voucher.  
6. Bank account & officers, FY settings, reconciliation, status/annual reports.

---

## 9. Data rules

### 9.1 Scout registration number (mandatory for new records)

Format:

`DistrictRegNo / GroupRegNo / Serial / RegisteredYear / SectionCode / Gender`

| Part | Meaning | Example |
|------|---------|---------|
| DistrictRegNo | Static district code | `14` (Kalutara; `info_settings.district_reg_no`) |
| GroupRegNo | Numeric Scout Group district reg from WDB `scout_groups.registration_number` | `129` |
| Serial | Sequential serial (district-wide next number suggested) | `3042` |
| RegisteredYear | Year of registration | `2026` |
| SectionCode | `SU` Supipi · `SI` Singithi · `CU` Cub · `SC` Scout · `RO` Rover | `SI` |
| Gender | `M` or `F` | `M` |

**Example:** `14/129/3042/2026/SI/M`

New registrations are composed in the Register Scout form (not free-typed). Legacy reg numbers already stored remain valid for login/lookup; changing a legacy number to a new value must match this format.

### 9.2 Youth sections

Canonical list (aligned with Warrant DB `scout_sections`):

1. **Supipi** (`SU`)  
2. **Singithi** (`SI`)  
3. **Cub** (`CU`)  
4. **Scout** (`SC`)  
5. **Rover** (`RO`)  

Junior/Senior labels are retired for new data (map historically into Scout/`SC` when needed).

### 9.3 Other rules

- Personal names and postal addresses are shown in uppercase on every screen. Form fields for a name or an address turn typed text into uppercase, and a save stores that uppercase value. Records already stored in mixed case stay as they are in the database and are uppercased only for display. The empty-address default is `TO BE CONFIRMED`.  
- Age-at-award: compute from `sc_DOB` + completion date; display `Y Years M Months D Days` (fix legacy `Monts`).  
- Badge images: `sc_AwardPic` / `ProficiencyPic` are portal uploads under `uploads/awards/` and `uploads/badges/`, served through `badge_web_url()` only when the file exists on this server.  
- Warrant images (leader, profile, and group pictures) are read from the warrant folders in §4.1. Missing images show a text placeholder; they never break the page.  
- Never write to `kalutar1_wdb` from this portal in v1.

### 9.4 Award pathway

- Each award in a section has a pathway step (`sc_award.sort_order`). Step **0** means the award is off the pathway and may be awarded without a sequence check.
- Steps 1 and up are a required order for scouts in that section. A scout must already hold every earlier active step, in order, and each earlier award’s Minimum Service Period (`min_service_months`) must have passed before the next step is awarded. Steps cannot be skipped.
- A scout who is not on the path gets a **Not on the award pathway** error on the Assign award page. The error names the next award on the pathway.
- An inactive award (`is_active = 0`) is ignored by pathway checks. Its step number is kept but not used, so a new award can take that number when a new syllabus starts.
- Reactivating an award is refused when its step is already used by another active award in the same section.
- Administrators open **Configure pathways** on the award catalogue and save one pathway per section in a single form (`#award-pathways`).

### 9.6 External badge examiners

- Proficiency badge examiners may be Scout Leaders (internal, unchanged) or external professional people. Both live in the same Badge examiners register and the same list; a **Type** column shows Internal or External.
- **Register external examiner** requires full name, NIC, address, and contact number. Email and photo are optional. Names and addresses are saved in uppercase.
- NIC is stored in capitals without spaces and must be 9 digits followed by V or X, or 12 digits. A NIC can belong to one examiner only.
- Contact number accepts digits, spaces, `+`, `-`, and brackets (7 to 30 characters).
- Examiner details let staff change the external examiner’s name, NIC, address, contact, email, and photo. There is no awards form for external examiners.
- Examines (badges): the same tick list as for internal examiners, one examiner to many proficiency badges and one badge to many examiners (`badge_examiner_proficiency`). Award links are refused for external examiners in the examiner page, the award catalogue, and the sync functions.
- The photo is stored in `uploads/examiners/` on this server. It is never written to `kalutar1_wdb` (the warrant photo write-back in §4.1 applies to warrant-linked leaders only).
- On Assign proficiency, the examiner list for a badge contains the internal and external examiners linked to it. The scout record keeps the examiner name and position (`External Examiner`) with the pass, as for internal examiners. Deactivating an external examiner removes them from the lists and keeps old passes.

### 9.5 System integrity (administrator)

- Only administrators can run **System integrity** (`pages/Integrity.php`, sidebar under Administration). The run uses CSRF and Turnstile action `system-integrity`, and writes an activity log entry `system.integrity`.
- The run fills **blank** values only, from data the portal already has. It never overwrites a value that is filled, never deletes a row, and does not change PIN, consent, staff notes, blood group, allergies, NIC, investiture, or pathway step numbers.
- It also archives an active scout past the age ceiling: Supipi, Singithi, Cub and Scout (Junior and Senior) at 18 completed years, Rover at 26. Membership becomes `aged_out`, `sc_status` becomes 0, `archived_at` is set, and each scout is logged as `scout.archive`. The same statements are in `sql/archive_over_age.sql` (SELECT, then UPDATE). From the scout profile an administrator can set any non-active membership to archive a scout, or set Active to restore them.
- Examples of fills: award and proficiency `age` and `age_years` from the completion date and the scout’s birthday; `scout.wdb_group_id` from a unique group name or the group number in the register number; `section_id` and other parent ids; examiner details and photo paths from the live warrant leader; event nights; guardian phone `000000000` and address `TO BE CONFIRMED` when blank.
- Registration numbers that do not match `District/Group/Serial/Year/Section/Gender` are converted; the previous value is saved in `scout.OLD_Reg_No` and dependent tables keyed on `sc_RegNo` are updated. Converted serials follow seniority (join date → DOB → name) after the highest existing correct serial.
- After that conversion, a patterned number whose group segment differs from the number in the scout group name is corrected by changing only that group segment. Example: `14/30/6150/2025/SC/M` in `21st Kalutara` becomes `14/21/6150/2025/SC/M`. Serial, year, section, and gender stay the same. The previous number is saved in `OLD_Reg_No` when that field is blank. A clash with an existing register number, or a group name with no number, is listed and left unchanged.
- Ambiguous matches are listed for a person to check, not guessed. The page shows the count of rows changed and the list of notes, capped at 25 shown per step, with the full total stated.
- The integrity run only **reads** the warrant database. Photo copying is a separate path (§4.1).

### 9.7 Award requests and badge chits

- Leaders and administrators submit a bulk request (`pages/AwardRequest.php`). A signed-in scout submits one badge for themselves (`pages/ScoutAwardRequest.php`). Tables `award_request` and `award_request_line` are created on first use. References look like `AR-YYYY-…`.
- Each line needs scout, completed date, badge, and an examiner eligible for that badge. Age, pathway, and proficiency rules are the same as Assign award / Assign proficiency. Only one award or badge of that type can be recorded for a scout in any 7 days. A scout already waiting on another submitted request for the same badge is refused.
- The Badge Secretary or an administrator reviews the queue, compares stored examiner signatures, then approves (writes the passes) or returns the request with a note. A returned request can be corrected and sent again.
- `pages/BadgeChit.php` prints an A5 chit for a passed award or proficiency. A scout may open only their own chits. Examiner signatures are uploaded on Badge examiners; the current Badge Secretary signature is uploaded on Staff access. Signature files are not public.

### 9.8 System backup

- Administrators only (`pages/SystemBackup.php`). The dump covers `kalutar1_info` tables, views, triggers, and stored procedures. It does not include `kalutar1_wdb`.
- Files are stored in `storage/backups` with web access denied. Download requires the administrator’s current staff password.
- Weekly and monthly backups replace the file for that period. The newest 8 weekly and 12 monthly files are kept. Manual backups stay until deleted.
- `cron/backup.php` runs only from the command line and only when `BACKUP_CRON_TOKEN` matches.

### 9.9 Cookies, cache, and the Google tag

- Every footer page shows the cookie banner until the visitor chooses **Accept** or **Essential only** (`components/CookieBanner.php`, `includes/cookies.php`). The sign-in cookie `KDSASESSID` is always used.
- Accept stores `ks_consent=all` for one year and may store `ks_theme` and `ks_sidebar`. Essential only stores `ks_consent=essential` and does not keep the static-file cache.
- The scene background is served as WebP or JPEG (`img/background.webp` about 345 KB, `img/background.jpg` about 454 KB) instead of the 3 MB PNG. `.htaccess` caches CSS/JS for 7 days and images for 30 days. After Accept, `sw.js` caches same-origin static files. Person photos (`WdbPhoto.php`, `AdminPhoto.php`) are not stored in that cache.
- The Google tag for `GTM-K8P8FZ88` is printed once, immediately after `<head>`, on every portal page. Analytics storage stays denied until Accept. Set `GA_MEASUREMENT_ID` in `.env`.

---

## 10. Security

- Separate sessions or clearly namespaced keys for staff vs scout.  
- Scout session cannot access staff routes.  
- Staff session cannot use scout PIN routes as a shortcut without role checks.  
- Secrets (DB passwords, optional `PIN_ENCRYPTION_KEY`) in server env / untracked config — not in git.  
- Prepared statements everywhere; htmlspecialchars on output.  
- Cloudflare Turnstile + CSRF (`form_guard`) on staff state-changing forms (login, examiners, assigns, integrity run) and scout PIN where configured.  
- Warrant image serving (`pages/WdbPhoto.php`) requires a signed-in staff or scout session. It accepts only a `storage/<folder>/<name>` path inside the warrant site (in use: `leader-photos`, `profiles`, `groups`) with a name ending in `jpg`, `jpeg`, `png`, `gif`, or `webp`. It refuses `..`, other hosts, and any other extension, and sends `nosniff`.  
- Content-Security-Policy allows `'self'`, Cloudflare Turnstile, jQuery, Google Fonts, `cdn.jsdelivr.net` (Tom Select / Chart.js fallback), and the Google Tag Manager / Analytics hosts used by `GTM-K8P8FZ88`. Chart.js is also vendored at `js/vendor/chart.umd.min.js`.
- Cookie consent, preference cookies, and the service-worker cache follow §9.9. Backup files in `storage/backups` are not web-readable. Signature images are served only to reviewers.

---

## 11. Deploy checklist

1. Ensure `kalutar1_info` and `kalutar1_wdb` both exist on the same MySQL host.  
2. ~~Grant portal DB user~~ — **done:** `kalutar1_scdata` already has access to both DBs.  
3. Deploy dual-config `config.php` (same user, two connections).  
4. Run `sql/kalutar1_info.sql` on **`kalutar1_info` only** (drops leader/staff tables; adds youth feature schema). **Do not run against `kalutar1_wdb`.**  
5. Align UI with WDB theme assets.  
6. Verify: staff login with a WDB administrator account; group dropdown lists WDB groups; badge examiners import maps per `sql/Leaders_schema.sql`; scout PIN opens only that scout’s report.  
7. Leave leader **CRUD** on `https://adm.kalutarascouts.lk`.
8. Confirm `SHOW TABLES` in `kalutar1_info` no longer lists `users`, `sc_master`, `sc_grouplist`.
9. Deploy `pages/WdbPhoto.php` and the updated `includes/examiners.php` with the portal. Keep `public_html/adm.kalutarascouts.lk` in the same parent folder as `public_html/info.kalutarascouts.lk`, or set `WDB_UPLOAD_ROOT` to the warrant site root, so warrant images can be read from disk (§4.1).
10. Check that `storage/leader-photos`, `storage/profiles`, and `storage/groups` under the warrant site are readable by the web server user.
11. Run **System integrity** once as an administrator and review the listed notes (§9.5). Run `sql/kalutar1_info.sql` on `kalutar1_info` first if the parent id columns and junction tables are not yet present.
12. Sign in as staff and confirm: header profile picture, a badge examiner portrait, and a scout report group logo and scarf all load.
13. For Microsoft 365 profile pictures: register the certificate on the Entra application, grant `User.Read.All` (application) with admin consent, store the PEM files outside `public_html`, and set `MS_TENANT_ID`, `MS_CLIENT_ID`, `MS_CERT_PATH`, and `MS_CERT_KEY_PATH` in `.env` (see `.env.example`). Deploy `includes/msgraph.php` and `pages/AdminPhoto.php`.
14. Deploy `img/background.webp`, `img/background.jpg`, `css/serve_background.php`, `img/serve_background.php`, `sw.js`, and the updated `.htaccess` cache headers.
15. Set `GA_MEASUREMENT_ID=GTM-K8P8FZ88` in `.env`. Confirm each HTML page prints the Google tag once, immediately after `<head>`, and that Analytics cookies appear only after Accept.
16. Optional: set `BACKUP_CRON_TOKEN` and schedule `php cron/backup.php weekly TOKEN` and `php cron/backup.php monthly TOKEN`. Confirm `storage/backups` is writable by PHP and not readable from the web.

---

## 12. Reference index

| Document / path | Why |
|-----------------|-----|
| `docs/USER_GUIDE.md` | Operator guide for all modules (staff, leaders, finance, scouts) |
| `docs/CHART_OF_ACCOUNTS.md` | GAAP COA list with descriptions and journal patterns |
| `docs/SRS.md` | Software requirements (what the portal must do) |
| `docs/census-finance-module-plan.md` | Census / finance controls and money flow |
| `js/finance-forms.js` | Shared Finance form validation and LKR money inputs |
| `sql/Leaders_schema.sql` | Warrant DB table reference for read-bind / examiner mapping |
| `sql/kalutar1_info.sql` | Scout youth schema dump for this portal |
| `includes/examiners.php` | Examiner schema ensure, WDB candidate fetch, warrant image resolution (`wdb_media_url`, `wdb_profile_media_url`, `wdb_group_media_url`, `warrant_photo_public_url`), staff profile picture |
| `includes/integrity.php` | System integrity run (`run_system_integrity`) and default values |
| `includes/programme.php` | Award pathway checks (`section_pathway_awards`, `award_sequence_error`), portrait and badge URLs |
| `pages/WdbPhoto.php` | Streams warrant images (`storage/…`) from the sibling site folder to signed-in users |
| `pages/Integrity.php` | Administrator System integrity page |
| `includes/award_requests.php` | Award request schema, submit, review, examiner signatures |
| `includes/badge_chit.php` | Badge chit load and Badge Secretary signature |
| `includes/backup.php` | SQL dump of `kalutar1_info` |
| `includes/cookies.php` | Cookie consent and preference cookies |
| `includes/analytics.php` | Google tag `GTM-K8P8FZ88` immediately after `<head>` |
| `sw.js` | Browser cache of static files after Accept |
| `pages/AwardRequest.php` | Leader / admin bulk award request |
| `pages/AwardRequests.php` | Badge Secretary review queue |
| `pages/ScoutAwardRequest.php` | Scout request a badge |
| `pages/BadgeChit.php` | A5 badge chit |
| `pages/SystemBackup.php` | Administrator backup page |
| `components/HeaderNav.php` | Staff mast, sidebar, and profile picture |
| `js/portal-calendar.js` | Membership calendar (month/year pickers + event flags) |
| `js/vendor/chart.umd.min.js` | Local Chart.js for dashboard analytics |
| `Kalutara_Scout_Warrant_DB/README.md` | Hosting, roles, PIN behaviour |
| `Kalutara_Scout_Warrant_DB/Docs/Spec.md` | WDB technical contract |
| `Kalutara_Scout_Warrant_DB/Docs/SRS.md` | WDB requirements |
| `Kalutara_Scout_Warrant_DB/public/assets/app.css` | Theme tokens |
| `Kalutara_Scout_Warrant_DB/app/Auth/*` | Staff auth mechanism |
| `Kalutara_Scout_Warrant_DB/app/Security/OwnerPinCipher.php` | PIN encryption pattern |
| `Scout Data Portal/*.png` | Student UI field/flow references |

---

## 13. Summary

The Scout Data Portal is the **youth scout membership system**:

1. **Branded** as Kalutara District Data Centre (purple/gold).  
2. **Authenticates staff like** the Warrant app (`kalutar1_wdb.users` + Argon2id/password_verify).  
3. **Reads groups and leader/warrant context from** `kalutar1_wdb` using `sql/Leaders_schema.sql`. The only write is the warrant photo write-back in §4.1, which needs an owner decision (see the exception note).  
4. **Stores youth + local examiner data in** `kalutar1_info` (run `sql/kalutar1_info.sql` to update).  
5. **Lets each scout sign in** with registration number + admin-issued PIN.  
6. **Programme features:** awards/proficiencies with required examiners, award pathways with step and service-period checks, award requests, badge chits, events/attendance, guardians/consent/lifecycle, audit logs, analytics dashboard + membership calendar.
7. **District finance:** census collection, cash/bank ledger, credit notes, dual-control vouchers (cash default or bank when selected), reconciliation and reports under Administration/Finance; ERP extensions (COA, cheques, bank import, inventory/assets, procurement, Scout Shop) under facility grants.
8. **Maintenance:** System integrity fills blanks from existing data for administrators; System backup dumps `kalutar1_info`; names and addresses display in uppercase.
9. **Images:** portraits, profile pictures, and group logos are read from the warrant site folders on this server (§4.1). The scene background is served as WebP or JPEG.
10. **UX shell:** light/dark theme, collapsible sidebar, Finance Hub category + sub-tabs, in-app confirms, Tom Select scroll pin, finance form submit lock, cookie banner, browser cache after Accept, and the Google tag after Accept.

---

## 14. Version history

| Version | Date | Changes |
|---------|------|---------|
| 1.17 | 28 December 2026 | System integrity corrects a patterned register number whose group segment does not match the scout group name; wrong-pattern conversion is unchanged |
| 1.16 | 20 December 2026 | Award requests, badge chits, examiner/Badge Secretary signatures; award pathway configure form; system backup; aged-out scout PIN sign-in; POS till UI; cookie consent, compressed background, static cache, Google tag `GTM-K8P8FZ88` |
| 1.15 | 12 December 2026 | Capability dual-store sync (Bank officers ↔ Staff Access); Stock/Shop catalog not implied by Collect; inventory helper guards; Finance sub-navs (Accounting/Cash/Procurement/Assets); Procurement→Suppliers + PO stepper; `portal-confirm.js`; finance-forms submit lock; Tom Select fixed pin (`body > .ts-dropdown`); hub tile gating; Admin TX money helpers; `.env.example` placeholders; `*.zip` gitignore |
| 1.14 | 12 December 2026 | Staff access **Facilities** split (`finance_suppliers` / `finance_po` / `finance_grn` / `finance_stock` / shop); COA cutover flags documented; desktop **sidebar collapse** (`ks_sidebar` + `data-sidebar`); Finance Hub layout/CSS (`col-lg-*` grid, dark-mode officers/Staff access); Shop sub-nav (`components/ShopSubNav.php`); redundant Finance hub shortcut buttons removed |
| 1.13 | 11 December 2026 | **Finance Hub** (`pages/Finance.php?tab=overview\|collect\|followup\|reports\|admin`, `components/HeaderNav.php`, `css/admin.css`); **Financial Integrity** (`pages/FinanceIntegrity.php`, `finance_integrity_run()`); portal-wide **Light / Dark mode** (`includes/portal_assets.php`, `components/HeaderNav.php`, `css/admin.css`, `css/portal.css`, `index.php` Chart.js live theme sync); TomSelect scroll repositioning (`js/portal-selects.js`); Turnstile removed from `pages/Scout.php` and `pages/Integrity.php` (CSRF retained); `sql/reset_finance_transactions.sql` |
| 1.12 | 10 December 2026 | Chartered Accountant–standard Finance reports (`FinanceReportBalanceSheet.php`, `FinanceReportCashBook.php`, `FinanceReportBankTransactions.php`); Admin-only transaction manager (`FinanceAdminTransactions.php`, `includes/finance_admin.php`) with required remarks, `finance_recalculate_all_accounts()`, and audit log; `census_nhq_opening()` included in `census_nhq_outstanding()` |
| 1.11 | 9 December 2026 | Bulk register: Enable Register number rule toggle; Badge examiners: internal auto-resync by NIC & read-only profile, external→internal WDB NIC auto-sync (`lookup_wdb_examiner_by_nic`, `sync_internal_examiner_from_wdb`); sidebar Leaders & warrants → `/sign-in` |
| 1.10 | 9 December 2026 | Bulk scout CSV register (`BulkRegisterScouts.php`, `scout_bulk.php`): Membership Badge + examiner, age on badge passed date, short under/over age messages, batch history/`result_json`; assign award age on passed date |
| 1.0 | Initial | Dual-DB portal, staff auth against WDB, scout records, awards, proficiencies, report, PIN access |
| 1.1 | 1 December 2026 | Keyword search; award pathway configuration and enforcement; Minimum Service Period; inactive awards; many-to-many examiner links; examiner form layout; warrant photo display and upload; System integrity build; parent id columns |
| 1.2 | 3 December 2026 | Uppercase names and addresses (forms save uppercase, existing rows display uppercase); integrity default address `TO BE CONFIRMED`; warrant images served from `storage/leader-photos`, `storage/profiles`, `storage/groups` on this server; staff profile picture in the header; `pages/WdbPhoto.php`; Companion site references changed to `adm.kalutarascouts.lk`; Microsoft 365 staff profile picture by email through Microsoft Graph with an application certificate (`includes/msgraph.php`, `pages/AdminPhoto.php`) |
| 1.9 | 6 December 2026 | Current full finance: `pay_from` cash\|bank; bank charge/interest; Other deposits + Is Staff?; Phase 6; section KPI logo paths; dual control authoriser ≠ DC |
| 1.8 | 6 December 2026 | Cash/bank separation; `finance_credit_note` + `due_to_creditors`; payments deduct cash on hand; settle staff credit via voucher purpose |
| 1.7 | 5 December 2026 | Links operator `USER_GUIDE.md`; Finance settings openings, District Official ops, shared finance form validation (`js/finance-forms.js`), LKR amount display |
| 1.6 | 5 December 2026 | Integrity age archive (18 for Supipi, Singithi, Cub and Scout; 26 for Rover) and `sql/archive_over_age.sql`; manual archive or restore from the scout profile |
| 1.5 | 4 December 2026 | Warranted leader sign-in with NIC + warrant PIN (`includes/leader_auth.php`, `portal_login_attempts`, `PIN_ENCRYPTION_KEY`); Progress log page and richer audit meta; Staff access role guide as a point list; leader navigation trimmed |
| 1.4 | 3 December 2026 | Staff access levels (district, Badge Secretary, scout leader) in `includes/access.php`, override table `portal_staff_access` and `pages/StaffAccess.php`; leader scope by group and section for list, report, attendance, dashboard and notifications; leader attendance; Badge Secretary progress editing and `pages/EditProgress.php`; scout self-service `pages/MyDetails.php` (no PIN reset); examiner eligibility search-and-select (`js/portal-picker.js`) with administrator-only removal and server-side lock; mobile sign-in layout |
| 1.3 | 3 December 2026 | External badge examiners as a sub-module of Badge examiners (name, NIC, address, contact number, email, photo, proficiency badges many-to-many); `badge_examiner.examiner_type` and `nic` columns; Type column on the examiner list |
