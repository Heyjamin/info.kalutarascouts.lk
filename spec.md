# Kalutara Scouts Data Portal — Project Spec

**Product:** Kalutara Scouts Data Portal (student / youth scout records)  
**Site:** https://info.kalutarascouts.lk  
**Organization:** Kalutara District Scout Association  
**Companion app:** Kalutara District Administration Data Center V2.0  
**Companion site:** https://wdb.kalutarascouts.lk  
**Companion code:** `Kalutara_Scout_Warrant_DB/` (reference only; do not modify unless integrating shared assets)

This portal **manages Scout (student) profiles and programme records**.  
Leader registration, warrants, and Scout Group master data are owned by the Warrant DB app on the same server. This portal **reads** that schema (see `sql/Leaders_schema.sql`) for staff auth, group pickers, and badge-examiner import.

**Doc version:** 1.1 · **Updated:** 1 December 2026

---

## 1. Product boundary

| Concern | System of record | Database |
|---------|------------------|----------|
| Scout (student) profiles, awards, proficiencies, scout PINs, badge examiners (local registry) | **This portal** | `kalutar1_info` |
| Scout leaders, people, warrants, training | Warrant DB | `kalutar1_wdb` |
| Scout groups (register, logos, school, reg numbers) | Warrant DB | `kalutar1_wdb` |
| Staff accounts (administrator / operator / viewer) | Warrant DB | `kalutar1_wdb.users` |

**Do not** duplicate leader CRUD or group master CRUD in this portal.  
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
        │            wdb.kalutarascouts.lk
        │            (Warrant / Leaders app)
```

| Layer | Path / note |
|--------|-------------|
| Config | `config.php` — two MySQL connections |
| Scout DB | `kalutar1_info` ← `sql/kalutar1_info.sql` (only SQL dump for this app) |
| Warrant DB | `kalutar1_wdb` — read staff users, groups, leaders/people/warrants (no schema ownership here; reference dump `sql/Leaders_schema.sql`) |
| Theme | Match WDB `public/assets/app.css` tokens and brand |
| Auth (staff) | Same mechanism as WDB staff sign-in |
| Auth (scout) | Register number + admin-issued PIN |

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

// Leaders + groups + staff accounts (read; staff auth)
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
| `scout_import_batch` | CSV roster import batches |
| `info_settings` | Portal settings (census year, PIN policy) |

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
| `scout_groups` | Group dropdown / labels (`id`, `name`, `registration_number`, `school_or_institute`, `logo_path`, `scarf_path`, `is_active`, …) |
| `leaders` | Examiner candidate key (`id` → local `badge_examiner.wdb_leader_id`; `person_id`, `registration_number`, `scout_group_id`, `is_active`) |
| `people` | Name + contact via `leaders.person_id` (`full_name`, `phone`, `email`, `address`) |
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
| `badge_examiner` | Local registry of examiners (optional `wdb_leader_id`; `photo_path` local upload or `wdb:…` link) |
| `badge_examiner_award` | Which award catalogue ids an examiner may pass |
| `badge_examiner_proficiency` | Which proficiency catalogue ids an examiner may assess |
| `scoutaward` / `scoutprof` examiner_* | Snapshot of examiner id/name/position/warrant on each pass |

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

- **Staff:** fixed purple mast (logo + product name), dark sidebar, scrollable content, footer — professional admin shell.  
- **Auth (staff / scout PIN):** centered brand card with large emblem from `img/favicon/android-chrome-512x512.png`.  
- **Reports / scout profile:** official brand header/footer (district emblem + SLSA / Kalutara titles); Scout group logo & scarf thumbnails from WDB `scout_groups.logo_path` / `scarf_path`.  

Legacy `Scout Data Portal/*.png` define **fields and flows only**, not colours.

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

**Do not** maintain a separate staff password table in `kalutar1_info`. One district staff account signs into WDB and into this portal with the same credentials.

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
| Scope | Scout may **only** view own profile / report (awards, proficiencies). No staff menus. |
| Rate limit | Cap PIN attempts per IP + reg no (mirror WDB rate limiting idea) |

Login screen copy (aligned with WDB tone):

- Title: Scout profile access  
- Fields: Registration number, Access PIN (password field + show/hide)  
- Note: “If you do not have a PIN, contact your Group Leader or ADC Admin.”

---

## 6. Feature scope (this portal)

Research inputs: SLSA Youth Programme 2021 (sections + progressive awards), Scout Manager / TroopBook / MySummitKeep membership patterns, Scouts Australia digital principles, UK Scouts GDPR record-keeping.

### 6.1 Public / scout

| Feature | Description |
|---------|-------------|
| Scout sign-in | Reg no + PIN |
| My profile / report | Personal details, awards/proficiencies in tables (with badge images), section history; full-width on screen, A4 on print |
| My attendance (read) | Events the scout is registered for / attended |
| Sign out | Clears scout session |

### 6.2 Staff — core

| Feature | Description |
|---------|-------------|
| Staff sign-in | WDB username/password |
| Scout register / edit / list | CRUD on `kalutar1_info.scout` |
| Archive / lifecycle | Mark inactive, transferred, aged_out, left — **no hard delete** of history |
| Group picker | **Read** active rows from `kalutar1_wdb.scout_groups` |
| Section picker | Local `scoutsection` (SLSA youth ages) |
| Guardians | Manage `scout_guardian` (primary + emergency) |
| Scout passport photo | Upload on register/edit; stored in `sc_profilepic`; shown on Scout Profile Report / My profile |
| Award / proficiency catalogs | `sc_award` / `sc_profeciency` |
| Badge examiners | Register from WDB leaders mapping or manual form; edit contacts; set award and proficiency eligibility separately; manual photo upload or WDB `leaders.photo_path` link |
| Assign award / proficiency | Insert earned rows with required examiner eligible for that badge only; age string `Y Years M Months D Days` |
| Scout report | By reg no; full-width web view; A4 print/PDF with official district brand header/footer, group logo + scarf from WDB, multi-page flow (natural breaks only), examiner + camping nights. Awards/proficiencies shown in tables only |
| Issue / reset scout PIN | Admin/operator; show once |
| Leaders / groups manage | **Link out** to `https://wdb.kalutarascouts.lk` (CRUD stays in WDB) |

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
| **CSV roster import / export** | Census & bulk group updates; data quality | `scout_import_batch` + export UI |
| **Analytics dashboard** | Section KPIs (one Progress link per card → filtered Scout roster), Chart.js trends/distribution, activity feeds, membership calendar (Joins / Awards / Badges) | Queries on `scout`, `scoutaward`, `scoutprof`, logs + WDB group count |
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
6. Analytics dashboard (charts + membership calendar) + CSV import/export.  
7. Age-band alerts near section limits.  
8. Badge examiner registry bound to `sql/Leaders_schema.sql` read path; required examiner on award/proficiency assign.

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
- Badge images: serve `sc_AwardPic` / `ProficiencyPic` paths from a public `IMG/` (or migrate assets).  
- Never write to `kalutar1_wdb` from this portal in v1.

---

## 10. Security

- Separate sessions or clearly namespaced keys for staff vs scout.  
- Scout session cannot access staff routes.  
- Staff session cannot use scout PIN routes as a shortcut without role checks.  
- Secrets (DB passwords, optional `PIN_ENCRYPTION_KEY`) in server env / untracked config — not in git.  
- Prepared statements everywhere; htmlspecialchars on output.  
- Cloudflare Turnstile + CSRF (`form_guard`) on staff state-changing forms (login, examiners, assigns) and scout PIN where configured.  
- Content-Security-Policy allows `'self'`, Cloudflare Turnstile, jQuery, Google Fonts, and `cdn.jsdelivr.net` (Tom Select / Chart.js fallback). Chart.js is also vendored at `js/vendor/chart.umd.min.js`.

---

## 11. Deploy checklist

1. Ensure `kalutar1_info` and `kalutar1_wdb` both exist on the same MySQL host.  
2. ~~Grant portal DB user~~ — **done:** `kalutar1_scdata` already has access to both DBs.  
3. Deploy dual-config `config.php` (same user, two connections).  
4. Run `sql/kalutar1_info.sql` on **`kalutar1_info` only** (drops leader/staff tables; adds youth feature schema). **Do not run against `kalutar1_wdb`.**  
5. Align UI with WDB theme assets.  
6. Verify: staff login with a WDB administrator account; group dropdown lists WDB groups; badge examiners import maps per `sql/Leaders_schema.sql`; scout PIN opens only that scout’s report.  
7. Leave leader **CRUD** on `https://wdb.kalutarascouts.lk`.  
8. Confirm `SHOW TABLES` in `kalutar1_info` no longer lists `users`, `sc_master`, `sc_grouplist`.

---

## 12. Reference index

| Document / path | Why |
|-----------------|-----|
| `SRS.md` | Software requirements (what the portal must do) |
| `sql/Leaders_schema.sql` | Warrant DB table reference for read-bind / examiner mapping |
| `sql/kalutar1_info.sql` | Scout youth schema dump for this portal |
| `includes/examiners.php` | Examiner schema ensure + WDB candidate fetch |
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
3. **Reads groups and leader/warrant context from** `kalutar1_wdb` using `sql/Leaders_schema.sql` — **never writes WDB**.  
4. **Stores youth + local examiner data in** `kalutar1_info` (run `sql/kalutar1_info.sql` to update).  
5. **Lets each scout sign in** with registration number + admin-issued PIN.  
6. **Programme features:** awards/proficiencies with required examiners, events/attendance, guardians/consent/lifecycle, audit logs, analytics dashboard + membership calendar.
