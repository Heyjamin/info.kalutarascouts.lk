# Software Requirements Specification

**Product:** Kalutara Scouts Data Portal  
**Host:** `info.kalutarascouts.lk`  
**Organization:** Kalutara District Scout Association  
**Document status:** Spec-ready (implementation current)  
**Version:** 1.3  
**Date:** 3 December 2026  

This document describes what the Scout Data Portal must do. The companion build contract is `spec.md`. Schema updates for youth data are applied manually with `sql/kalutar1_info.sql`. The Warrant DB shape used for read-only binds is documented in `sql/Leaders_schema.sql` (reference copy of `kalutar1_wdb`). The live Scout Leaders / Warrant application on `adm.kalutarascouts.lk` (`kalutar1_wdb`, files in `public_html/adm.kalutarascouts.lk`) is a **read-only bind** for this product. The only exception is the warrant photo write-back in FR-47, which needs an owner decision (see §5.11).

## 1. Purpose

The Kalutara Scouts Data Portal is the district working record of **youth Scout (student) membership**. Staff use it to register scouts, keep personal and programme data, record progressive awards and proficiency badges, track section progression and event attendance, run census-style reports, and issue access PINs so a scout can view their own profile.

Leader warrants, adult training, Scout Group master data, and district staff accounts remain the responsibility of the **Kalutara District Administration Data Center V2.0** (`adm.kalutarascouts.lk`). This portal binds that data for labels and authentication; it does not replace it.

## 2. Scope

### In this version

- Dual-database operation: write youth data to `kalutar1_info`; read staff users, Scout groups (and optional leader labels) from `kalutar1_wdb`.
- Staff sign-in using the **same** Warrant DB accounts and password verification (Argon2id / bcrypt).
- Role-based staff access: Administrator, Operator, Viewer (mapped from WDB `users.role`).
- Youth scout register: create, correct, search, paginate, archive/lifecycle (no hard-delete of history).
- Scout Group selection from live WDB `scout_groups` (active groups); store `wdb_group_id` plus display name.
- SLSA youth sections: Singithi, Cub, Junior, Senior, Rover (local `scoutsection` with age bands).
- Award and proficiency catalogues; assign awards/proficiencies to a scout with age-at-completion text and a registered **badge examiner**.
- Badge examiner registry in `kalutar1_info` (local), populated by **reading** eligible Scout Leaders / District Officers from WDB (`leaders` → `people` → active `warrants` / `appointment_posts`, plus current district posts) or by manual registration when import is unavailable. Examiners link many-to-many to awards and proficiencies.
- Award pathway per scout section: an administrator sets the pathway step and Minimum Service Period for each award; the portal enforces the order when awarding (FR-23a–FR-23e).
- Keyword search on the Award catalogue, Proficiencies, Badge examiners, and Events tables (FR-22a).
- System integrity: an administrator-only run that fills blank values from data the portal already holds (FR-51–FR-54).
- Warrant images (leader and examiner portraits, staff and people profile pictures, group logos and scarves) read from the Warrant site folders on the same server (FR-45–FR-50).
- Uppercase entry and display of personal names and postal addresses (FR-15a).
- Scout report / profile (staff lookup and print; scout self-view after PIN login), including camping nights and examiner names where recorded.
- Scout access by registration number + admin-issued PIN (own profile only).
- Guardians / household contacts; emergency contact; photo and data-share consent flags.
- Short safety notes only (blood group, allergies note) — not a medical record system.
- Section progression history; district/group events and attendance (optional camping nights).
- Activity / audit log for critical youth-data actions; portal login log for staff/scout sign-ins.
- CSV roster import/export and an analytics dashboard (section KPIs, charts, membership calendar with Joins / Awards / Badges flags).
- Appearance: Kalutara District purple/gold branding (`Fraunces` / `DM Sans`).
- SQL schema updates run manually against `kalutar1_info` only. The application does not create or alter `kalutar1_wdb` schema. The single data write to `kalutar1_wdb` is the photo write-back in FR-47 (exception).

### Not in this version

- Creating, editing, or deleting leader, warrant, group, or staff rows in `kalutar1_wdb`. The only exception is the photo write-back in FR-47.
- Leader registration, warrants, renewals, HQ custody, or adult training.
- Scout Group master CRUD, logos, scarves, or group certificates (WDB only).
- Creating staff accounts in this portal (accounts are managed in WDB).
- Parent / guardian login portal (guardians are contact records in v1).
- Full medical / EHR storage.
- Mobile native apps; online payment; editing the district WordPress site.
- Cross-app SSO cookie (optional later; out of scope for v1).

## 3. People who use it

| Actor | Signs in | What they do |
| --- | --- | --- |
| Administrator | Yes (WDB account) | Full youth CRUD, catalogues, badge examiners, PIN issue/reset, events, import, audit log, settings. Can do everything an operator can do. |
| Operator | Yes (WDB account) | Register and correct scouts, register badge examiners, assign awards/proficiencies (with examiner), manage guardians, record attendance, view/print reports. Cannot change portal settings or retire catalogue entries if restricted to administrators. |
| Viewer | Yes (WDB account) | Read scout lists, profiles, reports, and dashboard figures on screen. Cannot record or export restricted files if policy reserves export for operator+. |
| Scout (youth) | Yes (reg. no + PIN) | View and print **own** profile/report (details, awards, proficiencies, section history, own attendance). No staff menus. |
| Public visitor | No | Sees branded landing / entry only. Cannot browse the youth roster without a PIN or staff account. |

## 4. Source data the portal must keep

### 4.1 Owned in `kalutar1_info`

Each youth scout record holds registration number, names, address, telephone, email, section, date of birth, gender, Scout group display name, WDB group id, join/investiture dates, membership year, membership status/lifecycle, highest award summary, PIN fields, optional NIC (Senior/Rover), school/grade, patrol, emergency and consent fields, short safety notes, staff notes, and audit metadata.

Related owned data: earned awards, earned proficiencies, award/proficiency catalogues (with pathway step and Minimum Service Period), youth sections, profile photos, guardians, section history, events, attendance, import batches, activity log, portal login log, badge examiner registry (with award and proficiency junction tables), and portal settings.

Parent id columns (`section_id`, `wdb_group_id`, `award_id`, `proficiency_id`) are kept beside the existing name columns on the youth tables, so names can be checked against ids. Names remain displayed on screen. No foreign keys are added.

### 4.2 Bound from `kalutar1_wdb` (read only, except FR-47)

Canonical WDB table/column shapes are defined in `sql/Leaders_schema.sql`.

| Source | Used for |
| --- | --- |
| `users` | Staff username, password hash, role, active/activated checks; profile picture file name when the live schema has a photo column (FR-45) |
| `scout_groups` | Group picker and labels (`id`, `name`, `registration_number`, `school_or_institute`, `is_active`, …); `logo_path` and `scarf_path` file names (FR-46) |
| `leaders` | Examiner candidate bind (`id`, `person_id`, `registration_number`, `scout_group_id`, `photo_path`, `is_active`). Only `photo_path` may be updated, by FR-47 |
| `people` | Leader display name and contact (`full_name`, `phone`, `email`, `address`) via `leaders.person_id`; profile picture file name when the live schema has a photo column (FR-45) |
| `warrants` + `appointment_posts` | Active warrant number and appointment post name (Scout Leader / GSL, etc.) |
| `leader_district_appointments` + `district_posts` | Current district officer / commissioner posts for examiner eligibility |
| `scout_sections` | Optional cross-check; youth portal prefers local `scoutsection` for SLSA youth ages |

**Examiner eligibility (read path):** active `leaders` whose active warrant post and/or current district post name matches Scout Leader / Group Scout Leader / District Officer / District (Scout) Commissioner / ADC (not Assistant Scout Leader). Eligible rows may be copied into local `badge_examiner`; WDB rows are never updated.

### 4.3 Youth sections and registration numbers

**Sections** (aligned with Warrant DB): **Supipi**, **Singithi**, **Cub**, **Scout**, **Rover**  
Codes used in the registration number: `SU`, `SI`, `CU`, `SC`, `RO`.

**Registration number format** (new scouts):

`DistrictRegNo/GroupRegNo/Serial/RegisteredYear/SectionCode/Gender`

Example: `14/129/3042/2026/SI/M`

- DistrictRegNo is static for Kalutara (`14`, configurable in `info_settings.district_reg_no`).  
- GroupRegNo is the numeric Scout Group district registration from WDB.  
- Serial is a sequential number (system suggests next).  
- Gender is `M` or `F`.  

Progressive awards remain in the local catalogue (Membership Badge, Scout Award, Chief Commissioner’s Award, Prime Minister’s Scout Award, President’s Scout Award, plus Cub/Singithi/Rover awards).

## 5. Functional requirements

### 5.1 Accounts and access (staff)

- **FR-1.** Staff sign in with the same username and password as the Warrant DB application. Credentials are verified against `kalutar1_wdb.users` using `password_verify` (Argon2id and existing bcrypt).
- **FR-2.** Sign-in is refused when the account is inactive or not activated (`is_active = 1` and `activated_at IS NOT NULL`), matching WDB rules.
- **FR-3.** On successful staff sign-in the portal regenerates the session id and stores staff identity and role. Staff and scout sessions use clearly separated session keys.
- **FR-4.** Every staff screen refuses a signed-out visitor and refuses a signed-in user of the wrong role.
- **FR-5.** This portal does not create, activate, deactivate, or reset staff passwords. Those actions remain in WDB. UI may link to `https://adm.kalutarascouts.lk`.
- **FR-6.** All staff state-changing requests require a CSRF token.
- **FR-7.** Role capabilities:

| WDB role | Portal capability |
| --- | --- |
| `administrator` | Full scout CRUD, catalogues, badge examiners, PIN issue/reset, events, import, audit, settings |
| `operator` | Register/edit scouts, badge examiners, awards/proficiencies, guardians, attendance, reports |
| `viewer` | Read-only lists, profiles, dashboard, and on-screen reports |

### 5.2 Scout (youth) access

- **FR-8.** A scout signs in with registration number (`sc_RegNo`) and an access PIN issued by staff. The UI does not advertise PIN length. A scout without a PIN is told to contact their Group Leader or ADC Admin.
- **FR-9.** The PIN is stored hashed (or encrypted with a documented scheme). Plain PIN is shown to staff **once** at issue/reset time.
- **FR-10.** After scout sign-in, the session may open only that scout’s profile/report (and own attendance). Staff routes are blocked.
- **FR-11.** Failed PIN attempts are rate-limited by IP and registration number.
- **FR-12.** Scout sign-out clears scout session keys.

### 5.3 Scout membership register

- **FR-13.** An operator or administrator can register a new scout with at least: first name, last name, gender, section, Scout group (from WDB), serial, and registered year. The portal builds the registration number from those parts.
- **FR-14.** Registration number is unique within `kalutar1_info.scout`. New numbers must match `District/Group/Serial/Year/SectionCode/Gender` (e.g. `14/129/3042/2026/SI/M`). Section codes are SU, SI, CU, SC, RO; gender is M or F.
- **FR-14a.** Youth sections offered are only Supipi, Singithi, Cub, Scout, and Rover (Supipi included).
- **FR-15.** Choosing a Scout group stores `wdb_group_id`, uses the group’s numeric district registration number in the reg string, and refreshes the denormalized `sc_Group` display name from WDB.
- **FR-15a.** Name and address fields on every form (scout first, last, preferred, and emergency names; guardian and examiner names; scout, guardian, and examiner addresses; award, proficiency, and event names) accept typing in uppercase. The page shows existing mixed-case names and addresses in uppercase without rewriting those stored rows. A later save of that form stores the uppercase text. The placeholder address is `TO BE CONFIRMED`.
- **FR-16.** Staff can search and paginate the scout list by name, registration number, section, group, and membership status.
- **FR-17.** Membership status is one of: **active**, **inactive**, **transferred**, **aged_out**, **left**. Leaving or archiving keeps awards, proficiencies, and history. Hard delete of a scout with history is not offered in normal UI.
- **FR-18.** When section changes, the portal closes the open `scout_section_history` row and opens a new one.
- **FR-19.** Guardians can be added, edited, and removed for a scout; at most one primary guardian is marked; emergency contact may be on the scout record and/or a guardian flagged as emergency.
- **FR-20.** Photo consent and data-share consent are stored as flags with optional timestamp. Staff notes are visible to staff only, not to the scout PIN view.
- **FR-21.** Blood group and allergies note are optional short fields for camp safety. The portal must not present itself as a medical records system.

### 5.4 Awards, proficiencies, and badge examiners

- **FR-22.** An administrator maintains award and proficiency catalogues (name, description, image path, section, sort order, active flag). Catalogue entries are retired (inactive), not physically deleted, when still referenced.
- **FR-22a.** The Award catalogue, Proficiencies, Badge examiners, and Events tables offer an opt-in keyword search box. Matching is done in the browser on the rows shown on that page.
- **FR-22b.** The Badge examiners card does not show a “sourced from” note.
- **FR-23.** An operator or administrator assigns an award or proficiency to a scout with completion date and a **registered badge examiner**; age-at-completion is computed from date of birth as `Y Years M Months D Days` (correct spelling of Months). Examiner id/name/position/warrant are stored on the earned row when schema columns exist.
- **FR-24.** Scout report shows awards and proficiencies in date order in tables only (badge image, name, passed date, age, examiner). No award/proficiency summary cards. The scout passport bust photo (when stored) appears in the identity header on screen and in print/PDF.
- **FR-23a.** Each award in a section has a pathway step (`sort_order`). Step 0 means the award is off the pathway and has no sequence check. Administrators set the step and the Minimum Service Period (months) on the award catalogue.
- **FR-23b.** For a scout on the pathway, the next pathway award may be assigned only when every earlier active step in that section is already held, in order. Steps cannot be skipped.
- **FR-23c.** Each earlier award’s Minimum Service Period must have passed before the next step is assigned. The check uses the scout’s completion dates.
- **FR-23d.** An inactive award is ignored by pathway checks. Its step number is kept. Reactivating an award is refused when its step is already used by another active award in the same section.
- **FR-23e.** When the assignment is refused, the message names the reason (not on the pathway, missing earlier step, or service period not met) and the next award on the pathway.
- **FR-24a.** Staff can upload a passport-size bust photo on register/edit scout forms (stored in `sc_profilepic`; photo consent required for upload). Manual badge examiners can upload a passport bust photo on register/edit. WDB-linked examiners use the warrant portrait from `storage/leader-photos` (FR-48). A manual upload for a WDB-linked examiner is also copied to `storage/leader-photos` and written to `leaders.photo_path` (FR-47).
- **FR-25.** Highest award on the scout record can be updated manually or suggested from the progressive award list and earned awards.
- **FR-25a.** Staff can register badge examiners into local `badge_examiner` by importing an eligible WDB leader (see §4.2 mapping) or by completing a manual registration form (Scout Leader / District Officer positions only). Manual rows may have `wdb_leader_id` null.
- **FR-25b.** Staff can edit examiner contact details, activate/deactivate examiners, and set eligibility separately for awards and proficiency badges. Deactivated examiners do not appear on assign forms.
- **FR-25d.** Badge examiners are internal (Scout Leaders and District Officers, registered as in FR-25a) or external (outside professional people). Both are in the same register and list, and the list shows a Type column. Internal examiner registration is unchanged.
- **FR-25e.** An operator or administrator can register an external examiner with full name, NIC, address, and contact number (all required), and optionally email and photo. Names and addresses are stored in uppercase. The NIC must be 9 digits and V or X, or 12 digits, and no two examiners may share a NIC. An external examiner has no Warrant DB link and is kept in `kalutar1_info` only; the photo is never written to `kalutar1_wdb`.
- **FR-25f.** An external examiner is linked to the proficiency badges they examine (one examiner to many badges, one badge to many examiners). External examiners cannot be linked to awards.
- **FR-25g.** Staff can edit an external examiner’s name, NIC, address, contact number, email, and photo, and activate or deactivate them. External examiners linked to the selected proficiency badge are listed on the Assign proficiency form beside the internal ones. The examiner’s name and position (`External Examiner`) are stored with the pass.
- **FR-25c.** Examiner eligibility is many-to-many. One examiner may be linked to many awards and proficiency badges, and one award or badge may be linked to many examiners (`badge_examiner_award`, `badge_examiner_proficiency`). Assign award/badge forms list only examiners linked to the selected catalogue item.

### 5.5 Events and attendance

- **FR-26.** Staff can create district or group-scoped events (title, type, location, dates, optional notes).
- **FR-27.** Staff can record attendance per scout per event: registered, attended, absent, or excused, with optional camping nights for award support.
- **FR-28.** A signed-in scout may view their own attendance rows only.

### 5.6 Reports, dashboard, and import/export

- **FR-29.** Staff can open a printable individual scout report by registration number. On screen the report uses the full main content width; print/PDF targets **A4 portrait** with an official district brand header and footer, Scout group logo and scarf thumbnails from WDB `scout_groups` when available, and navigation/actions hidden. Print unlocks the staff app shell (`overflow`/`height`) so the full report paginates across as many A4 pages as needed; page breaks occur only when length exceeds the page (section titles stay with following content; table rows are not split mid-row). Award/proficiency images appear in the report tables only.
- **FR-30.** The staff dashboard shows section KPI cards (each with a single **Progress** action linking to the filtered active scout roster for that section), membership/programme KPIs, Chart.js analytics (joins trend, status, sections, gender, groups, programme volume), recent activity/logins/registrations, and a membership calendar.
- **FR-30a.** The membership calendar normalizes event dates to `YYYY-MM-DD`, supports month/year pickers, and flags days with **Joins** (scout join dates), **Awards** (`scoutaward.CompleteDate`), and **Badges** (`scoutprof.CompleteDate`) using distinct legend colours.
- **FR-31.** Operator or administrator can export a roster CSV of filtered scouts (and table exports where the UI offers CSV/PDF).
- **FR-32.** Administrator (or operator if permitted) can import a CSV roster; each run is recorded in `scout_import_batch` with success/error counts.
- **FR-33.** Age-band alerts flag scouts whose age is outside or near the limits of their current section.

### 5.7 PIN administration

- **FR-34.** Administrator or operator can issue or reset a scout PIN. The new PIN is displayed once and logged as an action (not the PIN value) in the activity log.
- **FR-35.** PIN length policy is configurable via `info_settings` (default minimum 4, maximum 6 digits).

### 5.8 Audit and settings

- **FR-36.** Critical actions write to `scout_activity_log` (create/update scout, lifecycle change, PIN issue/reset, award/proficiency assign, examiner register, import). Logs are append-only in the application. Staff/scout sign-ins may be recorded in `portal_login_log`.
- **FR-37.** Administrator can view recent activity filtered by scout or action type.
- **FR-38.** Portal settings (`info_settings`) hold census year, PIN policy, and display name. Settings do not alter WDB.

### 5.9 Appearance and navigation

- **FR-39.** UI uses Kalutara District branding from `img/favicon` (purple/gold emblem): staff mast + sidebar shell, branded auth cards, and report letterheads.
- **FR-40.** Staff navigation includes: Dashboard, Scout records, Register scout, Award catalogue, Proficiencies, Assign award/badge, Badge examiners, Events, Scout report, System integrity (administrators only), and an external link to the Leaders app. Scout navigation is Profile/Report and Sign out only.
- **FR-40a.** The staff mast shows the signed-in user’s name in uppercase and the profile picture from FR-45, or the first letter of the name when there is no picture.
- **FR-41.** Legacy screenshot flows under `Scout Data Portal/` define field content for student screens; they do not define final colours.

### 5.10 Integration rules

- **FR-42.** Application code uses two connections: `$conn` → `kalutar1_info` (read/write), `$conn_wdb` → `kalutar1_wdb` (SELECT only, except FR-47).
- **FR-43.** The MySQL user `kalutar1_scdata` may have broad grants; the application must never INSERT or DELETE against `kalutar1_wdb`, and must not UPDATE it except `leaders.photo_path` under FR-47.
- **FR-44.** Schema script `sql/kalutar1_info.sql` runs only on `kalutar1_info` and must not be executed against `kalutar1_wdb`.

### 5.11 Warrant images (`adm.kalutarascouts.lk` folders)

The Warrant site is at `public_html/adm.kalutarascouts.lk`, a sibling of this portal’s `public_html/info.kalutarascouts.lk`. Its images are read from disk on the same server.

- **FR-45.** The staff mast shows the signed-in user’s profile picture from `storage/profiles`. The file name comes from the user’s photo column in `kalutar1_wdb.users` when present; otherwise from the linked `people` row. The value is cached in the session at sign-in. Staff whose picture is added later may need to sign out and back in.
- **FR-45a.** When `MS_TENANT_ID`, `MS_CLIENT_ID`, and the certificate paths are configured, the staff mast shows the signed-in staff member’s Microsoft 365 picture, found by the email in `kalutar1_wdb.users`. The portal authenticates to Microsoft Graph as an Entra application with a certificate (no client secret, no SMTP), needs the `User.Read.All` application permission with admin consent, and keeps the PEM files outside the web root. The picture is cached on the server (24 hours; 1 hour when there is no picture; 10 minutes after an error) and served from the portal’s own address. When Graph has no picture or is unavailable, FR-45 applies.
- **FR-46.** Scout group logos and scarves are read from `storage/groups` using `scout_groups.logo_path` and `scarf_path`, on screen and in the printable scout report.
- **FR-47.** **Exception to read-only.** When staff upload a portrait for a WDB-linked examiner, the file is saved locally, copied to `storage/leader-photos` on this server when the sibling folder exists, and `UPDATE leaders SET photo_path` runs on `kalutar1_wdb`. No other write to `kalutar1_wdb` is allowed. If the update fails, the local upload is kept and the page states that the warrant registry was not updated. The owner must confirm that this exception is accepted and that the database account has UPDATE on `leaders.photo_path`. Until confirmed, this FR is open.
- **FR-48.** A badge examiner’s portrait is chosen in this order: local upload (when the file exists) → `leaders.photo_path` in `storage/leader-photos` → linked `people` profile picture in `storage/profiles` → stored value. An examiner with no picture gets an upload field.
- **FR-49.** Warrant images are served through `pages/WdbPhoto.php` on the portal’s own origin, only to a signed-in staff or scout session. The request must name a `storage/<folder>/<name>` path with an extension of `jpg`, `jpeg`, `png`, `gif`, or `webp`. Paths with `..`, other hosts, or other extensions are refused. Responses send `nosniff` and a private cache header.
- **FR-50.** The file is looked up under the sibling `adm.kalutarascouts.lk` folder (also `adm.kalutarascouts.lk/public`), or under the path in environment variable `WDB_UPLOAD_ROOT` when set. If the file is not on this server, the public `https://adm.kalutarascouts.lk/storage/…` address is used as a fallback. If neither works, a text placeholder is shown; the page does not break.

### 5.12 System integrity (administrator)

- **FR-51.** Only administrators can run System integrity from the staff sidebar. The run is protected by CSRF and Turnstile and is recorded in the activity log.
- **FR-52.** The run fills **blank** values only, from data the portal already holds (for example award and proficiency ages from the completion date and birthday, group links from a unique group name or the register number, section and other parent ids, examiner details from the live warrant leader, and event nights). It never overwrites a filled value and never deletes a row. It does not change PIN, consent, staff notes, blood group, allergies, NIC, investiture, or pathway step numbers.
- **FR-53.** When a guardian or contact phone is blank, the default is `000000000`. When an address is blank, the default is `TO BE CONFIRMED`. Names and addresses written by the run are uppercase (FR-15a). Ambiguous matches are reported and not guessed.
- **FR-54.** The page reports the number of rows changed, and lists the notes per step. At most 25 notes are shown per step, and the full total is stated.

## 6. Non-functional requirements

- **NFR-1.** PHP 8.3+ with mysqli (or PDO), `utf8mb4`, prepared statements for all SQL with user input.
- **NFR-2.** Timezone Asia/Colombo (`+05:30`) for displayed dates/times where a clock is shown.
- **NFR-3.** Output encoding (`htmlspecialchars` or equivalent) on all user-influenced HTML.
- **NFR-4.** Secrets (DB password, optional encryption keys) stay in server config / environment — not committed to public repos.
- **NFR-5.** Youth personal data is treated as sensitive: least privilege by role, scout sees only self, audit on critical changes.
- **NFR-6.** Pages usable on desktop and mobile browsers; staff tables remain usable on large screens.
- **NFR-7.** Badge and proficiency images are served from configured public paths; Warrant images are served per FR-49; missing images fail gracefully.
- **NFR-7a.** Displayed names and addresses are uppercase on every screen (FR-15a). Stored values are not rewritten by display alone.
- **NFR-8.** Optional Cloudflare Turnstile (or equivalent) may protect the scout PIN form, consistent with WDB public forms.

## 7. Data requirements (summary)

| Store | Content |
| --- | --- |
| `kalutar1_info.scout` | Youth master + PIN + lifecycle + consent + WDB group bind |
| `kalutar1_info.scoutaward` / `scoutprof` | Earned progress |
| `kalutar1_info.sc_award` / `sc_profeciency` | Catalogues |
| `kalutar1_info.scout_guardian` | Parents/guardians |
| `kalutar1_info.scout_section_history` | Section timeline |
| `kalutar1_info.scout_event` / `scout_attendance` | Programme events |
| `kalutar1_info.scout_activity_log` | Audit |
| `kalutar1_info.portal_login_log` | Staff/scout sign-in history |
| `kalutar1_info.badge_examiner` / `badge_examiner_award` / `badge_examiner_proficiency` | Local examiner registry (`examiner_type` internal or external, `nic` for external); many-to-many links to awards (internal only) and proficiency badges |
| `kalutar1_info.sc_award.sort_order` / `min_service_months` / `is_active` | Award pathway step (0 = off pathway), Minimum Service Period, active flag |
| `kalutar1_info` parent id columns | `section_id`, `wdb_group_id`, `award_id`, `proficiency_id` beside existing names (no foreign keys) |
| `kalutar1_info.scout_import_batch` | Import runs |
| `kalutar1_info.info_settings` | Portal settings |
| `kalutar1_wdb.*` | Staff auth + groups + leader/warrant context (read; see `sql/Leaders_schema.sql`). Photo write-back to `leaders.photo_path` only (FR-47) |
| Warrant site folders (disk) | `storage/leader-photos`, `storage/profiles`, `storage/groups` under `public_html/adm.kalutarascouts.lk` (read; FR-45–FR-50) |

Obsolete local tables (`users`, `sc_master`, `sc_grouplist`, leader qualification tables, etc.) are removed by the update script because those concerns live in WDB.

## 8. External interfaces

| Interface | Direction | Notes |
| --- | --- | --- |
| MySQL `kalutar1_info` | Read/write | Youth system of record |
| MySQL `kalutar1_wdb` | Read (+ FR-47 photo update) | Auth + Scout groups + leaders/people/warrants/posts (examiner import) |
| Warrant site files on disk | Read | `public_html/adm.kalutarascouts.lk/storage/*` images (FR-45–FR-50) |
| Browser UI | In/out | Staff and scout PIN interfaces |
| Warrant site link | Out | Leaders / groups / staff account management (`https://adm.kalutarascouts.lk`) |
| Email (optional later) | Out | PIN notify / import reports — not required for v1 core |

## 9. Assumptions and dependencies

- `kalutar1_info` and `kalutar1_wdb` exist on the same MySQL host.
- User `kalutar1_scdata` can connect to both databases.
- Warrant DB remains the live leaders application; its schema and data are not owned by this portal.
- District staff already have WDB accounts with appropriate roles.
- Programme award catalogue may include both current and legacy award titles already present in historical data.  
- Legacy scout registration numbers (pre-format) remain readable; new registrations use the District/Group/Serial/Year/Section/Gender format.
- The Warrant site folder `public_html/adm.kalutarascouts.lk` sits beside `public_html/info.kalutarascouts.lk` on the same server, or `WDB_UPLOAD_ROOT` points to it (FR-50).
- The live `kalutar1_wdb` schema may or may not have photo columns on `users` and `people`; the portal checks for them and degrades without them.

## 10. Acceptance criteria (release checklist)

1. Staff can sign in with a live WDB administrator/operator/viewer account and are gated by role.
2. Scout group dropdown lists active groups from `kalutar1_wdb.scout_groups`.
3. Creating/editing a scout writes only to `kalutar1_info` and stores `wdb_group_id`.
4. Awards and proficiencies can be assigned **with a registered badge examiner** and appear on the printable scout report with correct age text.
5. Eligible WDB leaders (per `sql/Leaders_schema.sql` mapping) can be registered as examiners; manual examiner registration also works when WDB import is empty.
6. Staff can issue a PIN; the scout can sign in with reg. no + PIN and see only their own report.
7. Guardians, consent flags, and lifecycle status are editable; archived scouts remain searchable under filters.
8. Activity log records PIN issue, examiner register, and scout create/update; dashboard calendar flags joins/awards/badges correctly.
9. Running `sql/kalutar1_info.sql` does not alter `kalutar1_wdb`; `SHOW TABLES` in `kalutar1_info` no longer shows `users` / `sc_master` / `sc_grouplist`.
10. UI uses Kalutara District purple/gold branding so both district tools read as one product family.
11. Award pathway: a scout cannot receive a pathway award out of order or before the Minimum Service Period of the previous step; inactive awards are ignored; reactivation is refused on a step clash (FR-23a–FR-23e).
12. Award catalogue, Proficiencies, Badge examiners, and Events offer keyword search (FR-22a). Badge examiners can be linked to many awards and many proficiency badges (FR-25c).
13. Names and addresses are typed and saved in uppercase; existing mixed-case values display uppercase (FR-15a). The empty address default is `TO BE CONFIRMED`.
14. Staff header, examiner portraits, and group logos and scarves load from the Warrant folders through `pages/WdbPhoto.php` (FR-45–FR-50).
15. System integrity runs once for an administrator, fills blanks only, deletes nothing, and reports its notes (FR-51–FR-54).
16. An external examiner can be registered with name, NIC, address, contact, email, and photo, and linked to several proficiency badges. They appear on Assign proficiency for those badges only, never on Assign award, and the pass records their name and position (FR-25d–FR-25g). A duplicate or malformed NIC is refused.
17. The FR-47 photo write-back is either approved by the owner and verified, or disabled before release.

## 11. Document map

| Document | Role |
| --- | --- |
| `SRS.md` (this file) | Requirements — what the portal must do |
| `spec.md` | Build contract — architecture, schema shape, phases, theme |
| `sql/kalutar1_info.sql` | Manual schema update for `kalutar1_info` only |
| `sql/Leaders_schema.sql` | Reference copy of Warrant DB (`kalutar1_wdb`) tables for read-bind mapping |
| `Kalutara_Scout_Warrant_DB/Docs/SRS.md` | Requirements for the Leaders / Warrant app |
| `Kalutara_Scout_Warrant_DB/Docs/Spec.md` | Warrant app technical contract |
| `Scout Data Portal/*.png` | Legacy student UI field/flow reference |

## 12. Summary

The Scout Data Portal is the district **youth membership** system: staff manage scout profiles, awards (with pathway checks), proficiency badges, and badge examiners in `kalutar1_info`; staff authenticate and pick Scout groups (and import eligible leaders as examiners) from the live Warrant database without modifying it, apart from the photo write-back in FR-47; each scout may view their own record with a registration number and admin-issued PIN; professional roster features (guardians, consent, lifecycle, events, audit, analytics dashboard) support safe, accountable district administration.

## 13. Revision history

| Version | Date | Changes |
| --- | --- | --- |
| 1.0 | Initial | Dual-database portal, WDB staff sign-in, youth register, awards, proficiencies, examiners, reports, PIN access |
| 1.1 | 1 December 2026 | Keyword search; award pathway configuration and enforcement; Minimum Service Period; inactive awards; many-to-many examiner links; examiner form layout; warrant photo display; System integrity build |
| 1.2 | 3 December 2026 | Uppercase names and addresses (FR-15a); warrant images from the Warrant site folders on this server (FR-45–FR-50); staff profile picture in the mast (FR-40a); integrity default address `TO BE CONFIRMED`; FR-47 photo write-back flagged as an owner decision; Warrant site references changed to `adm.kalutarascouts.lk`; Microsoft 365 staff picture by email via Microsoft Graph (FR-45a) |
| 1.3 | 3 December 2026 | External badge examiners (FR-25d–FR-25g): name, NIC, address, contact, email, photo, proficiency badges many-to-many; Type column |
