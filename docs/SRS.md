# Software Requirements Specification

**Product:** Kalutara Scouts Data Portal  
**Host:** `info.kalutarascouts.lk`  
**Organization:** Kalutara District Scout Association  
**Document status:** Spec-ready (implementation current)  
**Version:** 1.17  
**Date:** 28 December 2026  

This document describes what the Scout Data Portal must do. The companion build contract is `docs/spec.md`. Day-to-day operator instructions are in `docs/USER_GUIDE.md`. Schema updates for youth data are applied manually with `sql/kalutar1_info.sql`. The Warrant DB shape used for read-only binds is documented in `sql/Leaders_schema.sql` (reference copy of `kalutar1_wdb`). The live Scout Leaders / Warrant application on `adm.kalutarascouts.lk` (`kalutar1_wdb`, files in `public_html/adm.kalutarascouts.lk`) is a **read-only bind** for this product. The only exception is the warrant photo write-back in FR-47, which needs an owner decision (see §5.11).

## 1. Purpose

The Kalutara Scouts Data Portal is the district working record of **youth Scout (student) membership** and **district finance**. Staff use it to register scouts, keep personal and programme data, record progressive awards and proficiency badges, track section progression and event attendance, run census-style reports, issue access PINs so a scout can view their own profile, and operate the district cash/bank ledger (invoices, credit notes, dual-approved payment vouchers, NHQ remittance, and reports).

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
- Staff access levels: district officials and administrators see everything; the Badge Secretary sees and edits all scout progress; a scout leader sees only their own scout group and section, marks attendance for those scouts, and cannot edit awards or proficiencies (FR-55–FR-64).
- Scout self-service after PIN sign-in: personal details, guardian details, and profile picture, without any PIN reset (FR-12a–FR-12d).
- Search-and-select list for examiner eligibility with an administrator-only Remove (FR-25h–FR-25j).
- Mobile-first sign-in screens (FR-65–FR-66).
- Warranted scout leaders sign in with NIC and warrant PIN (FR-67–FR-71).
- Progress log of every award and proficiency assigned, changed, or removed (FR-72).
- Scout report / profile (staff lookup and print; scout self-view after PIN login), including camping nights and examiner names where recorded.
- Scout access by registration number + admin-issued PIN (own profile only).
- Guardians / household contacts; emergency contact; photo and data-share consent flags.
- Short safety notes only (blood group, allergies note) — not a medical record system.
- Section progression history; district/group events and attendance (optional camping nights).
- Activity / audit log for critical youth-data actions; portal login log for staff/scout sign-ins.
- CSV roster import/export (including bulk scout register with Membership Badge) and an analytics dashboard (section KPIs with logos under `img/{Supipi|Singithi|Cub|Scout|Rover}/`, charts, membership calendar with Joins / Awards / Badges flags).
- District **Finance** (FR-73–FR-79): census fees/collection/NHQ; invoices (incl. Other deposits); cash & bank (deposit, draw, charge, interest); staff credit notes; dual-control payment vouchers with `pay_from` cash (default) or bank; bank recon; FY reports. Schema via `ensure_finance_schema()`.
- District **ERP finance extensions** (FR-80–FR-86): GAAP COA / journals / trial balance with dual-write cutover; cheques; bank file import; inventory & fixed assets; procurement (suppliers → PO → GIT → GRN → supplier invoice / 3-way match / EDI); Scout Shop (catalog, cashiers, POS, drawer, deliveries, reports). Facility grants per FR-57a.
- Appearance: Kalutara District purple/gold branding (`Fraunces` / `DM Sans`); light/dark theme; collapsible desktop sidebar; Finance Hub category + module sub-tabs.
- Award requests, badge chits, examiner and Badge Secretary signatures, and administrator system backups (FR-87–FR-92).
- Cookie acceptance, compressed scene images, browser cache of static files, and the Google tag `GTM-K8P8FZ88` (FR-93–FR-95).
- Aged-out scouts may still sign in with a PIN and open their own profile (FR-8a).
- Youth SQL schema updates run manually against `kalutar1_info` only (`sql/kalutar1_info.sql`). Census/finance tables are created by the application. The application does not create or alter `kalutar1_wdb` schema. The single data write to `kalutar1_wdb` is the photo write-back in FR-47 (exception).

### Not in this version

- Creating, editing, or deleting leader, warrant, group, or staff rows in `kalutar1_wdb`. The only exception is the photo write-back in FR-47.
- Leader registration, warrants, renewals, HQ custody, or adult training.
- Scout Group master CRUD, logos, scarves, or group certificates (WDB only).
- Creating staff accounts in this portal (accounts are managed in WDB).
- Parent / guardian login portal (guardians are contact records in v1).
- Full medical / EHR storage.
- Mobile native apps; online card payment; editing the district WordPress site.
- Production barcode modes beyond HID keyboard-wedge (Web Serial / camera remain stubs until implemented).
- Cross-app SSO cookie (optional later; out of scope for v1).

## 3. People who use it

| Actor | Signs in | What they do |
| --- | --- | --- |
| Administrator | Yes (WDB account) | Full youth CRUD, catalogues, badge examiners (and removing an examiner’s badge or award), PIN issue/reset, events, import, audit log, settings, Staff access, award-request review, System backup. Always district level. |
| District official | Yes (WDB account) | Sees all scouts and the full dashboard. What they can change follows their WDB role (operator: register and correct scouts, register badge examiners, assign awards/proficiencies, events; viewer: read only). |
| Badge Secretary | Yes (WDB account) | Sees every scout’s progress, proficiency, and award details and may record, correct, and remove them. Reviews award requests, stores a signature for badge chits. No other editing. |
| Scout leader | Yes (WDB account) | Sees full details of the scouts of their own scout group and section only; a dashboard for their own group; marks event attendance for those scouts. Submits bulk award requests. Cannot edit awards or proficiencies. |
| Operator / Viewer | Yes (WDB account) | The WDB role sets write ability for district-level staff (see FR-7). Scope of data follows the access level above. |
| Scout (youth) | Yes (reg. no + PIN) | View and print **own** profile/report, request a badge, download own badge chits, and update own personal details, guardian details, and profile picture. Aged-out scouts may still sign in. Cannot reset or change the PIN. No staff menus. |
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

The WDB role sets whether district-level staff can write. What a person can see, and the extra rights of the Badge Secretary and scout leaders, are set by the access level in §5.13. Badge Secretary and leader rights do not depend on the WDB role.

### 5.2 Scout (youth) access

- **FR-8.** A scout signs in with registration number (`sc_RegNo` or, when set, `OLD_Reg_No`) and an access PIN issued by staff. The session always uses the current `sc_RegNo`. The UI does not advertise PIN length. A scout who has no PIN or has forgotten it is told to ask their scout leader to contact ADC Admin; a scout cannot reset a PIN.
- **FR-8a.** An aged-out scout may still sign in with the PIN and open their own profile, report, details, badge request, and badge chits. Inactive, transferred, and left records stay closed until an administrator restores them.
- **FR-9.** The PIN is stored hashed (or encrypted with a documented scheme). Plain PIN is shown to staff **once** at issue/reset time.
- **FR-10.** After scout sign-in, the session may open only that scout’s profile/report, own attendance, own badge request, and own badge chits. Staff routes are blocked.
- **FR-11.** Failed PIN attempts are rate-limited by IP and registration number.
- **FR-12.** Scout sign-out clears scout session keys.
- **FR-12a.** A signed-in scout can open **Update my details** and change their preferred name, telephone, email, address, school, grade, and emergency contact. Name, date of birth, gender, section, Scout group, registration number, membership status, and staff notes are shown or kept read-only; corrections go through the scout leader.
- **FR-12b.** A signed-in scout can add, edit, and remove their guardians (same fields and rules as FR-19). At least one guardian must remain when the scout already has one.
- **FR-12c.** A signed-in scout can upload a profile picture (the passport photo of FR-24a). Uploading needs the photo-consent box ticked. The page is protected by CSRF and Turnstile, writes only to `kalutar1_info`, and every change is logged with actor type `scout`.
- **FR-12d.** There is no PIN change or reset for a scout, anywhere. Pages say that a PIN reset is requested through the scout leader, who contacts ADC Admin. PIN issue/reset stays with district-level staff (FR-34).

### 5.3 Scout membership register

- **FR-13.** An operator or administrator can register a new scout with at least: first name, last name, gender, section, Scout group (from WDB), serial, and registered year. The portal builds the registration number from those parts.
- **FR-13a.** On single register and update, the scout’s DOB is checked against the section age band on the **join date** (or today if join date is blank). Under/over age is refused with a short message of the form `Under Age: YY Y : MM M : DD D` or `Over Age: …`.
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
- **FR-23.** The Badge Secretary, or an operator or administrator at district level, assigns an award or proficiency to a scout with completion date and a **registered badge examiner**. Scouts and scout leaders can never assign or edit them; awards and proficiencies reach a scout only through an examiner linked to that badge (FR-25c). Age-at-completion is computed from date of birth as `Y Years M Months D Days` (correct spelling of Months). Catalogue min/max ages are enforced on the **completion (passed) date**, not the join date; under/over age uses the short form in FR-13a. Examiner id/name/position/warrant are stored on the earned row when schema columns exist.
- **FR-24.** Scout report shows awards and proficiencies in date order in tables only (badge image, name, passed date, age, examiner). No award/proficiency summary cards. The scout passport bust photo (when stored) appears in the identity header on screen and in print/PDF.
- **FR-23a.** Each award in a section has a pathway step (`sort_order`). Step 0 means the award is off the pathway and has no sequence check. Administrators set the step and the Minimum Service Period (months) on the award catalogue, including the **Configure pathways** form that saves one pathway per section.
- **FR-23b.** For a scout on the pathway, the next pathway award may be assigned only when every earlier active step in that section is already held, in order. Steps cannot be skipped.
- **FR-23c.** Each earlier award’s Minimum Service Period must have passed before the next step is assigned. The check uses the scout’s completion dates.
- **FR-23d.** An inactive award is ignored by pathway checks. Its step number is kept. Reactivating an award is refused when its step is already used by another active award in the same section.
- **FR-23e.** When the assignment is refused, the message names the reason (not on the pathway, missing earlier step, or service period not met) and the next award on the pathway.
- **FR-24a.** Staff can upload a passport-size bust photo on register/edit scout forms (stored in `sc_profilepic`; photo consent required for upload). Manual badge examiners can upload a passport bust photo on register/edit. WDB-linked examiners use the warrant portrait from `storage/leader-photos` (FR-48). A manual upload for a WDB-linked examiner is also copied to `storage/leader-photos` and written to `leaders.photo_path` (FR-47).
- **FR-25.** Highest award on the scout record can be updated manually or suggested from the progressive award list and earned awards.
- **FR-25a.** Staff register internal badge examiners into local `badge_examiner` from the **Eligible from leaders database** table (reading eligible WDB leaders including `people.nic`). When an internal examiner’s detail view is opened, the portal automatically resyncs personal details from `kalutar1_wdb` by NIC; personal details are read-only and only awards and proficiency badges can be edited.
- **FR-25b.** Staff can activate/deactivate examiners and set eligibility separately for awards and proficiency badges. Deactivated examiners do not appear on assign forms. External examiners can have their profile edited or be converted to Internal; typing a matching NIC auto-syncs Warrant DB fields (Full name, Position, Warrant no, Group, School/institute, Address, Contact, Email, Photo) and locks non-empty values as read-only while leaving empty fields editable.
- **FR-25d.** Badge examiners are internal (Scout Leaders and District Officers, registered as in FR-25a) or external (outside professional people). Both are in the same register and list, and the list shows a Type column. Internal examiner registration is unchanged.
- **FR-25e.** An operator or administrator can register an external examiner with full name, NIC, address, and contact number (all required), and optionally email and photo. Names and addresses are stored in uppercase. The NIC must be 9 digits and V or X, or 12 digits, and no two examiners may share a NIC. An external examiner has no Warrant DB link and is kept in `kalutar1_info` only; the photo is never written to `kalutar1_wdb`.
- **FR-25f.** An external examiner is linked to the proficiency badges they examine (one examiner to many badges, one badge to many examiners). External examiners cannot be linked to awards.
- **FR-25g.** Staff can edit an external examiner’s name, NIC, address, contact number, email, and photo, and activate or deactivate them. External examiners linked to the selected proficiency badge are listed on the Assign proficiency form beside the internal ones. The examiner’s name and position (`External Examiner`) are stored with the pass.
- **FR-25h.** Where an examiner is linked to awards or proficiency badges (Badge examiners, Award catalogue, Proficiencies), the form shows a **search box** to add an item and a **Currently allowed** list. There is no multi-select checkbox container. Typing filters the catalogue; choosing an item adds it to the allowed list; items already allowed are not offered again. Inactive items cannot be newly added but stay in the allowed list so they can be removed.
- **FR-25i.** Each item in the allowed list has a **Remove** button for administrators, to take away a badge or award the examiner may no longer pass. Other staff see saved items as locked; they may add items and may undo an item they added before saving.
- **FR-25j.** The server enforces FR-25i: when a non-administrator saves, the stored links are kept and the submitted items are only added, so a crafted request cannot remove a link.
- **FR-25k.** The Badge Secretary and district-level writers can correct a recorded award or proficiency (passed date and examiner from those allowed for the badge) or remove it from the scout record, from **Edit** on the scout report. The age is recomputed, the highest award is refreshed on removal, and each change is logged.
- **FR-25c.** Examiner eligibility is many-to-many. One examiner may be linked to many awards and proficiency badges, and one award or badge may be linked to many examiners (`badge_examiner_award`, `badge_examiner_proficiency`). Assign award/badge forms list only examiners linked to the selected catalogue item.

### 5.5 Events and attendance

- **FR-26.** Staff can create district or group-scoped events (title, type, location, dates, optional notes).
- **FR-27.** Staff can record attendance per scout per event: registered, attended, absent, or excused, with optional camping nights for award support.
- **FR-27a.** A scout leader can open Events and mark attendance for the scouts of their own scout group and section only. The scout picker, the participant list, and the server check on every save and removal are limited to those scouts. A leader cannot create or edit events.
- **FR-28.** A signed-in scout may view their own attendance rows only.

### 5.6 Reports, dashboard, and import/export

- **FR-29.** Staff can open a printable individual scout report by registration number. On screen the report uses the full main content width; print/PDF targets **A4 portrait** with an official district brand header and footer, Scout group logo and scarf thumbnails from WDB `scout_groups` when available, and navigation/actions hidden. Print unlocks the staff app shell (`overflow`/`height`) so the full report paginates across as many A4 pages as needed; page breaks occur only when length exceeds the page (section titles stay with following content; table rows are not split mid-row). Award/proficiency images appear in the report tables only.
- **FR-30.** The staff dashboard shows section KPI cards (each with a single **Progress** action linking to the filtered active scout roster for that section), membership/programme KPIs, Chart.js analytics (joins trend, status, sections, gender, groups, programme volume), recent activity/logins/registrations, and a membership calendar.
- **FR-30b.** The dashboard is shown to district-level staff (all data) and scout leaders. A leader’s dashboard, KPIs, charts, recent lists, notifications, and calendar cover their own scout group only (all its sections). It omits the district group count and the recent sign-in list. The Badge Secretary goes to the scout records instead of the dashboard.
- **FR-30a.** The membership calendar normalizes event dates to `YYYY-MM-DD`, supports month/year pickers, and flags days with **Joins** (scout join dates), **Awards** (`scoutaward.CompleteDate`), and **Badges** (`scoutprof.CompleteDate`) using distinct legend colours.
- **FR-31.** Operator or administrator can export a roster CSV of filtered scouts (and table exports where the UI offers CSV/PDF).
- **FR-32.** Staff with scout-manage permission can bulk-register scouts from a CSV on `BulkRegisterScouts.php`. Each file is one section only. The operator selects one Membership Badge (active catalogue awards whose name contains “Membership”) and one examiner for the whole file. **Enable Register number rule** is checked by default; when unticked, provided `reg_no` values skip format checks and only check uniqueness. Each valid row creates the scout and that membership award; invalid rows are skipped. Each run is recorded in `scout_import_batch` (filename, uploader, row/success/error counts, status, section, optional `result_json`).
- **FR-32a.** On bulk register, section age band and Membership Badge catalogue min/max ages are checked on **`date_passed_membership_badge`**, not join date. Refusal messages use the short under/over age form in FR-13a.
- **FR-32b.** After upload, staff can view a paginated result table for the batch and download a result CSV (input columns plus membership award, status, and error). **Upload history** lists recent batches with View (reload result) and CSV download when `result_json` is stored.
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
- **FR-40.** Staff navigation follows the access level: district level shows Dashboard, Scout records, Register scout, Award catalogue, Proficiencies, Assign award/badge, Badge examiners, Events, Scout report, and for administrators System integrity and Staff access, plus an external link to the Leaders app. A scout leader sees Dashboard, Scout records, Event attendance, and Scout report. The Badge Secretary sees Scout records, Assign award/badge, and Scout report. Scout navigation is My profile, Update my details, and Sign out.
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
- **FR-52a.** Registration numbers that do not match `District/Group/Serial/Year/Section/Gender` are converted to that format. The previous value is stored in `scout.OLD_Reg_No` and linked child rows that key on `sc_RegNo` are rekeyed. New serials for converted rows are assigned in seniority order (join date, then date of birth, then name), starting after the highest existing correct serial.
- **FR-52b.** After that conversion, a number that already matches the pattern is kept, except when its group segment differs from the number in the scout group name. Only the group segment is then corrected; serial, year, section, and gender stay the same. Example: `14/30/6150/2025/SC/M` for scout group `21st Kalutara` becomes `14/21/6150/2025/SC/M`. The previous number is stored in `OLD_Reg_No` when that field is still blank, and linked rows are rekeyed. If the corrected number is already in use, or the group name has no number, the row is listed and not changed.
- **FR-52a.** The same run archives an **active** scout who has passed the age ceiling: 18 completed years for Supipi, Singithi, Cub and Scout (Junior and Senior), and 26 completed years for Rover. The membership becomes `aged_out`, `sc_status` becomes 0, and `archived_at` is set. Scouts already inactive, transferred, aged out or left are not changed. A scout still inside that ceiling but outside the section’s own age band is listed, not archived. The same rule is in `sql/archive_over_age.sql`. An administrator can archive or restore any scout at any time from the scout profile (Membership status).
- **FR-53.** When a guardian or contact phone is blank, the default is `000000000`. When an address is blank, the default is `TO BE CONFIRMED`. Names and addresses written by the run are uppercase (FR-15a). Ambiguous matches are reported and not guessed.
- **FR-54.** The page reports the number of rows changed, and lists the notes per step. At most 25 notes are shown per step, and the full total is stated.

### 5.13 Staff access levels

- **FR-55.** Every signed-in staff member has one access level: `district`, `badge_secretary`, `leader`, or `none`. The level is worked out at sign-in and refreshed at least every 5 minutes.
- **FR-56.** The level is read from `kalutar1_wdb` by matching the staff email to `people.email`: a WDB administrator is always `district`; a current district appointment, or an active warrant in a district post, makes `district`; a district or warrant post named “Badge Secretary” makes `badge_secretary`; any other active leader is `leader`, with the Scout group of the leader record and active warrants and the section of the leader record. A staff member with no leader record is `none`.
- **FR-57.** An administrator can override the level per staff account (Staff access page, administrators only). For a leader the override names the Scout group and optionally the section. Overrides are stored in `kalutar1_info.portal_staff_access`, never in `kalutar1_wdb`. An override cannot lower an administrator.
- **FR-57a.** For District Officials, an administrator assigns module operations on Staff access (`portal_district_ops`). **Facilities** are separate ticks: suppliers & supplier invoices, purchase orders, GRN/GIT, stock (inventory & fixed assets), Scout Shop cashier, and Scout Shop supervisor. Saving syncs matching `finance_staff_capability` flags. **Collect does not imply Stock or Shop catalog.** Shop catalog mutations require Shop supervisor (or Admin). Inventory/asset mutators and facility pages enforce their own grant; when a user can view but not act, the UI shows a view-only notice naming the missing tick.
- **FR-57b.** **Bank account & officers** grants Collect / Authorise / DC / Reconcile by updating both `portal_district_ops` finance role keys and `finance_staff_capability`. Clearing an officer clears both stores. Staff Access remains the editor for facility ticks.
- **FR-58.** A scout leader sees only scouts in their own Scout group and section. A scout belongs to the group by `wdb_group_id`, or by group name when the id is blank. The section matches by section code (Junior Scout and Senior Scout both match the Scout section). A leader record with no group sees no scouts.
- **FR-59.** The scope in FR-58 applies to the scout list and its group filter, the scout report, event attendance (picker, list, and every save), the dashboard, and the header notifications. A scout outside the scope is answered as “not found”.
- **FR-60.** A scout leader is read-only except for event attendance (FR-27a) and bulk award requests (FR-87). A leader cannot register, edit, archive, or issue a PIN to a scout, cannot assign or edit awards or proficiencies directly, and cannot open the catalogues, examiners, or integrity pages.
- **FR-61.** The Badge Secretary sees all scouts and their progress, proficiency, and award details, and can assign, correct, and remove awards and proficiencies (FR-23, FR-25k). The Badge Secretary also reviews award requests (FR-89). The Badge Secretary has no other write access.
- **FR-62.** District-level staff see all data, including the full dashboard. Their write access follows the WDB role (FR-7).
- **FR-63a.** The Staff access page (administrators only) lists each role with its access in point form, then the per-account table and override form. It has no explanatory paragraph.
- **FR-63.** Staff at level `none` can sign in but see a message that the account is not linked to a leader or district post, and no scout data.
- **FR-64.** Setting or clearing an override is written to the activity log.

### 5.14 District census and finance

- **FR-73.** The portal keeps district census fees for scouts and leaders separately per year (with fee change history). If the current year has no fee, the latest fee for that member type is used.
- **FR-74.** Cash collections are recorded through numbered invoices (`KS-INV-…`) — individual or bulk — and increase **cash on hand**. Payer types include scout, leader, well-wisher (donor), and **other deposits**. Census lines also increase a custodial **Due to NHQ** liability. Donations and other deposits increase cash only. For other deposits (and where offered on credit notes / payees), collectors may tick **Is Staff?** to search a Warrant DB leader and autofill payer fields, or enter details manually. Collectors may download a bulk census CSV template (blank or unpaid prefill), fill it offline, and upload it to issue one bulk invoice; already-paid rows are skipped.
- **FR-75.** Cash may be deposited to the district bank, and cash may be drawn from the bank into cash on hand (within bank draw headroom: bank minus Due to NHQ). Collectors may also post **bank charges** (bank ↓ only) and **bank interest** (bank ↑ only). When an administrator marks a year’s census collection finished, dual-approved payment may remit funds to NHQ (partial remits allowed; over-remit blocked) from cash by default, or from bank when selected on the payment request (FR-76).
- **FR-76.** Payment vouchers (general, other, NHQ remittance, and staff-credit settlement) require authorization then District Commissioner approval. On the request, **Deduct from** defaults to **cash on hand**; the collector may select **bank** instead. Bank-sourced payments check bank balance and unrestricted headroom (bank minus Due to NHQ). The requester cannot authorize or approve their own request, and the authoriser cannot also be the DC approver on the same payment (administrator override logged). Approval deducts the **selected source**, clears **Due to NHQ** for NHQ payments (and **Due to creditors** for staff-credit settlement), and issues a numbered **payment voucher** (`KS-PV-…`) with payee audit fields and a print-to-PDF layout for wet-ink signatures (including Received by payee).
- **FR-76a.** Collectors may issue numbered **staff credit notes** (`KS-CN-…`) when an officer advances personal cash into the till for a project/event. Issue posts **cash on hand** in and **Due to creditors** in. View and print must show the issued amounts correctly. Fully open notes may be voided with reversing entries. Settlement is only via FR-76 payment vouchers linked to the credit note (amount ≤ outstanding), from cash by default or bank when selected.
- **FR-77.** Administrators may open bank/officers settings and assign finance officers from district officials who have system accounts (`FinanceBankAccount.php`). **Only ADC Admin** may create or change district bank account details (bank, branch, account name/number). After save, bank details are read-only; ADC Admin unlocks with Warrant DB password re-authentication, and every change (with before/after field values) is written to the finance audit log. The authorised census officer is selected from the district-officials list on `FinanceSettings.php` (not free text) and is granted Finance collector access. Finance pages are available only to district-level staff who also hold a finance capability (collector / authoriser / DC approver / reconciler); administrators always qualify. Monthly bank reconciliation is prepared and reviewed by different people.
- **FR-78.** Finance hub, unpaid census lists, current status, annual FY report, and Chartered Accountant–standard reports (**Annual Balance Sheet** / Statement of Financial Position, **Two-Column Cash Book** with Contra markers, and **Bank Transactions Report** with headroom reconciliation — all with Print/PDF sign-off blocks and CSV export) live under Administration/Finance — **not** on the common dashboard. `census_nhq_outstanding()` includes seeded `finance_fy.opening_due_to_nhq` alongside collected census invoices. The hub shows cash, bank, Due to NHQ, and Due to creditors. Payment lists show whether each request deducts cash or bank. Scout roster can filter census paid/unpaid; scouts see their own census status on My profile.
- **FR-78a.** Administrators only can open **Manage Finance Transactions** (`FinanceAdminTransactions.php`) showing separate paginated tables for Invoices, Credit Notes, Voucher Payments, and Bank Transactions with Edit and Remove actions. Every edit or removal requires non-empty remarks, runs in a transaction, recalculates all `finance_ledger_entry.balance_after` and `finance_account.current_balance` values, and writes before/after details and remarks to `finance_audit_log`.
- **FR-79.** System integrity syncs `scout.membership_year` from the latest paid census year in `scout_census_payment`, including for inactive/aged-out scouts; it does not invent the current census year without a payment.

### 5.14a ERP finance extensions (COA, procurement, shop)

- **FR-80.** The portal maintains a district **Chart of Accounts**, general journals, and trial balance. Administrators may toggle **dual-write** and **system of record** (ops ledger vs COA) cutover flags; non-admins see the COA without cutover operator jargon. Opening journals may be applied from ops balances with confirmation.
- **FR-81.** Collectors may manage **cheque books** and clear / void / stop cheques; collectors may **import** bank statement files (CSV/OFX/QIF/MT940-style) for matching without deleting ledger history. Reconcilers prepare monthly bank reconciliation; the Cash & Bank hub tab is available to collectors and reconcilers.
- **FR-82.** Users with the **Stock** facility (or Admin) maintain inventory SKUs and fixed assets, including depreciation and revaluation runs and disposal, with journals and audit. Stock rights are not granted by Collect alone.
- **FR-83.** **Procurement** follows suppliers → purchase order → optional GIT → GRN → supplier invoice. Hub **Procurement** opens Suppliers. Purchase-order view shows progress **Draft → Issued → GIT → GRN → Invoiced** with deep links. Three-way match and EDI staging gate AP posting (override with remarks allowed for supervisors as configured).
- **FR-84.** **Scout Shop** supports catalog (supervisor), registered cashiers, POS sell with open drawer, orders, deliveries, shop accounts, and shop reports/audit. Collect does not grant catalog manage.
- **FR-85.** Finance Hub navigation uses category tabs plus module sub-tabs (Accounting, Cash & Bank, Procurement, Assets, Shop). Overview module tiles for Procurement and Shop are shown only when the user has the matching facility (or Admin). The main sidebar keeps Finance Hub active on Shop routes.
- **FR-86.** Money forms use shared client validation (`js/finance-forms.js`), submit locking against double-post/CSRF reuse, searchable selects that remain anchored while content scrolls (`js/portal-selects.js`), and in-app confirm dialogs for destructive finance/shop actions (`js/portal-confirm.js`). Admin transaction corrections use the same money helpers and require remarks (FR-78a).

### 5.15 Sign-in screens on phones

- **FR-65.** On screens up to 860 px wide the staff and scout sign-in pages show a short artwork strip, then a sheet with the brand (logo beside the name), the form, and the footer. Inputs are at least 3 rem high and 16 px in size so phones do not zoom. The sign-in button is full width with the alternative sign-in underneath. The Cloudflare check is centred and scaled on very narrow screens. In short landscape the artwork strip is dropped so the form stays reachable.
- **FR-66.** Sign-in fields set the right keyboard and correction hints (username without capitals or autocorrect; registration number in capitals; PIN with the numeric keypad), and safe-area padding is respected on notched phones.

### 5.15 Warranted scout leader sign-in (NIC + PIN)

- **FR-67.** The staff sign-in page has two tabs: **Staff account** (username and password, FR-1) and **Scout leader** (NIC as the user name, warrant PIN as the password). The scout-leader form is protected by CSRF and Turnstile like every sign-in form.
- **FR-68.** The NIC is normalised (9 digits plus V or X, or 12 digits) and matched to `kalutar1_wdb.people.nic`. The PIN is the one stored in `people.pin` (4 digits, or the older 8-character form). It is read only, never written, and checked with the same encryption (AES-256-GCM, `enc1:`) and key as the Leaders app; `PIN_ENCRYPTION_KEY` in `.env` must be the same key.
- **FR-69.** Only a leader with an active leader record and a current warrant (active, not expired) can sign in. A correct PIN with no current warrant is refused with a message to contact ADC Admin.
- **FR-70.** A NIC sign-in starts a staff session with the read-only `viewer` role and no WDB user account. Its access level (scout leader, Badge Secretary, or district) is worked out from the person’s warrant record as in FR-56. An override saved for the staff account with the same email applies. It never gives administrator rights and cannot change data a leader may not change under FR-60.
- **FR-71.** Failed attempts are counted in `kalutar1_info` (8 per IP in 15 minutes, 8 per NIC in 1 hour), so clearing cookies does not reset them. Messages do not say whether the NIC exists. Successful and failed outcomes are logged: sign-ins in the login log, with the name and the last four characters of the NIC.

### 5.16 Progress log

- **FR-72.** Every award or proficiency assigned, changed, or removed is written to the activity log with the scout, the badge, the passed date and examiner (and the previous values on a change), the person who did it, and the access level they acted under. The **Progress log** page (Badge Secretary and district level) lists the latest 300 entries and filters by award, proficiency, and registration number.

### 5.17 Award requests, badge chits, and backups

- **FR-87.** A scout leader or administrator can submit a bulk award or proficiency request for scouts in an allowed section (`pages/AwardRequest.php`). Each line names the scout, passed date, badge, and a registered examiner. A returned request can be corrected and sent again.
- **FR-88.** A signed-in scout can request one award or proficiency for themselves (`pages/ScoutAwardRequest.php`). The request waits for Badge Secretary review and does not write the pass until it is approved.
- **FR-89.** The Badge Secretary or an administrator reviews the queue (`pages/AwardRequests.php`, `pages/AwardRequestReview.php`), checks examiner signatures, then approves (writes the passes) or returns the request with a note. The request sheet can be printed (`pages/AwardRequestPrint.php`).
- **FR-90.** Each passed award or proficiency on the scout report has **Download badge chit** (`pages/BadgeChit.php`). The A5 chit shows the badge, scout, examiner signature, and Badge Secretary signature, and is meant to be pasted in the log book or used as proof to buy the badge from the Scout Shop. A scout may open only their own chits.
- **FR-91.** An administrator stores the current Badge Secretary signature on Staff access. Examiners may store a signature used on requests and chits. Signature files are not public.
- **FR-92.** An administrator can create, download, and delete SQL backups of `kalutar1_info` on **System backup** (`pages/SystemBackup.php`). Download needs the administrator’s current password. Weekly and monthly jobs keep the newest 8 weekly and 12 monthly files. `cron/backup.php` runs only from the command line when `BACKUP_CRON_TOKEN` matches. The dump does not include `kalutar1_wdb`.

### 5.18 Cookies, cache, and the Google tag

- **FR-93.** Every page that uses the portal footer shows a cookie banner until the visitor chooses **Accept** or **Essential only**. The sign-in cookie `KDSASESSID` is always used. Accept stores `ks_consent=all` and may store theme and sidebar cookies. Essential only stores `ks_consent=essential`. **Cookie settings** in the footer reopens the choice.
- **FR-94.** The scene background is served as WebP or JPEG through `serve_background.php` (about 345 KB / 454 KB instead of the 3 MB PNG). Static CSS, JS, and images send cache headers. After Accept, `sw.js` keeps those static files in the browser. Photos of people stay on private cache headers and are not stored in the service-worker cache.
- **FR-95.** The Google tag for container `GTM-K8P8FZ88` is printed once, immediately after `<head>`, on every portal page (`includes/analytics.php`). Analytics storage stays denied until Accept. The container id comes from `GA_MEASUREMENT_ID` in `.env`.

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
- **NFR-9.** Repeat visits reuse cached static files after cookie Accept, so later page loads use less server bandwidth and less visitor data.
- **NFR-10.** Content-Security-Policy allows the Google tag hosts used by `GTM-K8P8FZ88`, beside the existing Turnstile, jQuery, font, and CDN hosts.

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
| `kalutar1_info.portal_login_attempts` | Failed NIC + PIN attempts per IP and NIC (`bucket` hash, time); created on first use, rows older than a day are deleted (FR-71) |
| `kalutar1_info.portal_staff_access` | Per-staff access-level override (`wdb_user_id`, `access_level`, optional `wdb_group_id` and `section_name`, note); created by the portal on first use (FR-57) |
| `kalutar1_info.badge_examiner` / `badge_examiner_award` / `badge_examiner_proficiency` | Local examiner registry (`examiner_type` internal or external, `nic` for external); many-to-many links to awards (internal only) and proficiency badges |
| `kalutar1_info.sc_award.sort_order` / `min_service_months` / `is_active` | Award pathway step (0 = off pathway), Minimum Service Period, active flag |
| `kalutar1_info.award_request` / `award_request_line` | Award and proficiency requests (`AR-YYYY-…`); created on first use (FR-87–FR-89) |
| `kalutar1_info.system_backup` | Backup register (kind, period, size, SHA-256); files in `storage/backups` (FR-92) |
| `kalutar1_info` parent id columns | `section_id`, `wdb_group_id`, `award_id`, `proficiency_id` beside existing names (no foreign keys) |
| `kalutar1_info.scout_import_batch` | Bulk register runs (counts, section, `result_json` row results) |
| `kalutar1_info.info_settings` | Portal settings (census year, FY, bank/NHQ display, PIN policy) |
| `kalutar1_info` finance / census tables | Fees, invoices, ledger (`cash_on_hand`/`bank`/`due_to_nhq`/`due_to_creditors`), bank transfers (incl. charge/interest), credit notes, withdrawals (`pay_from`), payment vouchers, FY, recon, capabilities, audit — created by `ensure_finance_schema()` |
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
| Google Tag Manager `GTM-K8P8FZ88` | Out | Visit counts after cookie Accept (FR-95) |
| Browser cookies / cache | In/out | Consent, theme, sidebar, and static-file cache (FR-93–FR-94) |

## 9. Assumptions and dependencies

- `kalutar1_info` and `kalutar1_wdb` exist on the same MySQL host.
- User `kalutar1_scdata` can connect to both databases.
- Warrant DB remains the live leaders application; its schema and data are not owned by this portal.
- District staff already have WDB accounts with appropriate roles.
- A leader’s staff account email matches their `people.email` in the Warrant DB. Staff whose email is not linked, or whose district post is not named “Badge Secretary”, need a Staff access override (FR-56–FR-57).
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
8a. Bulk CSV register creates scouts and Membership Badge awards; age is checked on the badge passed date; history can reopen or re-download a batch result (FR-32–FR-32b).
9. Running `sql/kalutar1_info.sql` does not alter `kalutar1_wdb`; `SHOW TABLES` in `kalutar1_info` no longer shows `users` / `sc_master` / `sc_grouplist`.
10. UI uses Kalutara District purple/gold branding so both district tools read as one product family.
11. Award pathway: a scout cannot receive a pathway award out of order or before the Minimum Service Period of the previous step; inactive awards are ignored; reactivation is refused on a step clash (FR-23a–FR-23e).
12. Award catalogue, Proficiencies, Badge examiners, and Events offer keyword search (FR-22a). Badge examiners can be linked to many awards and many proficiency badges (FR-25c).
13. Names and addresses are typed and saved in uppercase; existing mixed-case values display uppercase (FR-15a). The empty address default is `TO BE CONFIRMED`.
14. Staff header, examiner portraits, and group logos and scarves load from the Warrant folders through `pages/WdbPhoto.php` (FR-45–FR-50).
15. System integrity runs once for an administrator, fills blanks only, deletes nothing, converts wrong-pattern register numbers, corrects a patterned register number whose group segment does not match the scout group name, and reports its notes (FR-51–FR-54, FR-52b).
16. An external examiner can be registered with name, NIC, address, contact, email, and photo, and linked to several proficiency badges. They appear on Assign proficiency for those badges only, never on Assign award, and the pass records their name and position (FR-25d–FR-25g). A duplicate or malformed NIC is refused.
17. The FR-47 photo write-back is either approved by the owner and verified, or disabled before release.
18. A scout leader signs in and sees only their own group’s scouts, their own section on the list and report, and a dashboard for that group; a report for another group’s scout answers “not found” (FR-58–FR-59). The leader can mark attendance for those scouts and for no one else (FR-27a), and cannot assign or edit awards or proficiencies (FR-60).
19. The Badge Secretary sees every scout and can assign, correct, and remove awards and proficiencies; a district official sees the full dashboard; a staff member with no leader link sees no scout data (FR-61–FR-63).
20. A scout signs in with a PIN, updates personal details, guardians, and picture, and finds no PIN reset (FR-12a–FR-12d).
21. Adding examiners to an award or badge uses search-and-select, shows the allowed list, and only an administrator can remove an item; a non-administrator’s save never removes a stored link (FR-25h–FR-25j).
22. The sign-in pages are usable on a 360 px wide phone without sideways scrolling or input zoom (FR-65–FR-66).
23. A warranted leader signs in with NIC and PIN and reaches only their own group’s dashboard and scout records; a leader with an expired warrant, a wrong PIN, or too many failed attempts is refused (FR-67–FR-71).
24. After the Badge Secretary assigns, changes, or removes an award or proficiency, the Progress log shows who did it, when, and the previous values (FR-72).
25. Finance: invoice raises cash (and Due to NHQ for census); Other deposits / donations raise cash only; deposit/draw/charge/interest update bank correctly; credit notes raise cash and Due to creditors; payment vouchers deduct cash by default or bank when selected; dual control blocks requester/authoriser/DC overlap; NHQ remittance requires finished collection (FR-73–FR-79).
26. A leader submits an award request; the Badge Secretary approves it and the pass appears on the scout record; a returned request can be corrected (FR-87–FR-89). A scout can request their own badge (FR-88).
27. A passed badge offers **Download badge chit** with examiner and Badge Secretary signatures (FR-90–FR-91).
28. An administrator creates a backup, downloads it with the current password, and a cron token can create the weekly or monthly file (FR-92).
29. The cookie banner appears until a choice is made; Accept stores consent and caches static files; the Google tag is present once after `<head>` and Analytics cookies appear only after Accept (FR-93–FR-95).
30. An aged-out scout can still sign in with the PIN (FR-8a).

## 11. Document map

| Document | Role |
| --- | --- |
| `docs/USER_GUIDE.md` | Operator guide — how to use all modules (youth, programme, access, finance) |
| `docs/SRS.md` (this file) | Requirements — what the portal must do |
| `docs/spec.md` | Build contract — architecture, schema shape, phases, theme |
| `docs/census-finance-module-plan.md` | Census / finance design, controls, and money flow |
| `sql/kalutar1_info.sql` | Manual schema update for `kalutar1_info` only |
| `sql/Leaders_schema.sql` | Reference copy of Warrant DB (`kalutar1_wdb`) tables for read-bind mapping |
| `Kalutara_Scout_Warrant_DB/Docs/SRS.md` | Requirements for the Leaders / Warrant app |
| `Kalutara_Scout_Warrant_DB/Docs/Spec.md` | Warrant app technical contract |
| `Scout Data Portal/*.png` | Legacy student UI field/flow reference |

## 12. Summary

The Scout Data Portal is the district **youth membership and district finance** system: staff manage scout profiles, awards (with pathway checks), proficiency badges, and badge examiners in `kalutar1_info`; staff authenticate and pick Scout groups (and import eligible leaders as examiners) from the live Warrant database without modifying it, apart from the photo write-back in FR-47; each scout may view their own record with a registration number and admin-issued PIN; professional roster features (guardians, consent, lifecycle, events, audit, analytics dashboard, award requests, badge chits) support safe, accountable district administration; the Finance area (FR-73–FR-86) keeps cash and bank separate, tracks Due to NHQ and Due to creditors, issues dual-approved payment vouchers, and extends into COA/journals, cheques, bank import, inventory/assets, procurement, and Scout Shop under facility grants (FR-57a–FR-57b). Cookie acceptance, browser cache, and the Google tag are FR-93–FR-95.

## 13. Revision history

| Version | Date | Changes |
| --- | --- | --- |
| 1.17 | 28 December 2026 | System integrity corrects a patterned register number whose group segment differs from the scout group name (FR-52b); wrong-pattern conversion (FR-52a) is unchanged |
| 1.16 | 20 December 2026 | Award requests and Badge Secretary review (FR-87–FR-89); badge chits and signatures (FR-90–FR-91); system backup (FR-92); cookie acceptance, compressed background, browser cache (FR-93–FR-94); Google tag `GTM-K8P8FZ88` (FR-95); aged-out scout PIN sign-in (FR-8a); award pathway configure form (FR-23a) |
| 1.15 | 12 December 2026 | FR-57a/57b capability sync & Stock/Shop not implied by Collect; FR-80–FR-86 ERP finance (COA, cheques, import, inventory/assets, procurement stepper, Scout Shop, hub sub-navs, form UX confirms/submit-lock/Tom Select); scope “In this version” lists ERP extensions |
| 1.14 | 12 December 2026 | District Official facility grants split (FR-57a); COA cutover flags documented for operators; desktop sidebar collapse + Finance Hub navigation cleanup (redundant Finance hub shortcuts removed; Shop report sub-tabs) |
| 1.13 | 11 December 2026 | **Finance Hub** category sub-pages (`?tab=overview\|collect\|followup\|reports\|admin`) and enterprise `body.is-finance` canvas; portal-wide **Light / Dark mode theme switch** (`.ks-theme-toggle`, `localStorage` persistence, dark-mode support across cards/tables/dropdowns/charts/calendar/reports, print-safe light mode); TomSelect scroll-tracking; Cloudflare Turnstile removed from `Scout.php` archive and `Integrity.php` (CSRF retained) |
| 1.12 | 10 December 2026 | Chartered Accountant–standard Finance reports (Balance Sheet, Cash Book, Bank Transactions) (FR-78); Admin-only transaction correction/removal with required remarks & full balance recalculation (FR-78a); `census_nhq_outstanding()` includes FY opening Due to NHQ |
| 1.11 | 9 December 2026 | Bulk register: Enable Register number rule toggle (FR-32); Badge examiners: internal auto-resync by NIC & read-only personal details, external→internal NIC auto-sync (FR-25a–FR-25b); sidebar Leaders & warrants → `/sign-in` |
| 1.10 | 9 December 2026 | Bulk scout CSV register (FR-32–FR-32b): Membership Badge + examiner, age on badge passed date, short under/over age messages, result storage/history; FR-13a single-register join-date age; assign award age on passed date (FR-23) |
| 1.0 | Initial | Dual-database portal, WDB staff sign-in, youth register, awards, proficiencies, examiners, reports, PIN access |
| 1.1 | 1 December 2026 | Keyword search; award pathway configuration and enforcement; Minimum Service Period; inactive awards; many-to-many examiner links; examiner form layout; warrant photo display; System integrity build |
| 1.2 | 3 December 2026 | Uppercase names and addresses (FR-15a); warrant images from the Warrant site folders on this server (FR-45–FR-50); staff profile picture in the mast (FR-40a); integrity default address `TO BE CONFIRMED`; FR-47 photo write-back flagged as an owner decision; Warrant site references changed to `adm.kalutarascouts.lk`; Microsoft 365 staff picture by email via Microsoft Graph (FR-45a) |
| 1.3 | 3 December 2026 | External badge examiners (FR-25d–FR-25g): name, NIC, address, contact, email, photo, proficiency badges many-to-many; Type column |
| 1.9 | 6 December 2026 | Current finance: voucher `pay_from` cash default / bank optional (FR-76); bank charge/interest (FR-75); Other deposits + Is Staff? (FR-74); authoriser ≠ DC; credit-note print amounts (FR-76a) |
| 1.8 | 6 December 2026 | Cash vs bank separation (payments from cash on hand; bank deposit/draw); staff credit notes and Due to creditors (FR-76a); payment vouchers settle cash/NHQ/creditors (FR-75–FR-76) |
| 1.7 | 5 December 2026 | Document map links `USER_GUIDE.md`; Finance / District Official ops and census-finance module called out in related docs; user-facing validation and LKR amount rules reflected in the operator guide |
| 1.6 | 5 December 2026 | Integrity archives active Supipi, Singithi, Cub and Scout at 18 completed years, and Rover at 26 (FR-52a); same rule in `sql/archive_over_age.sql`; an administrator can archive or restore any scout from the profile |
| 1.5 | 4 December 2026 | Warranted scout leader sign-in with NIC and warrant PIN (FR-67–FR-71); Progress log and richer award/proficiency audit entries (FR-72); Staff access page shows roles as a point list (FR-63a); leader navigation limited to dashboard, scout records, attendance, and report |
| 1.4 | 3 December 2026 | Staff access levels (district, Badge Secretary, scout leader) with data scoped to the leader’s group and section (FR-55–FR-64); leader attendance (FR-27a); leader dashboard (FR-30b); Badge Secretary editing of awards and proficiencies (FR-23, FR-25k); scout self-service without PIN reset (FR-12a–FR-12d); search-and-select examiner eligibility with administrator-only removal (FR-25h–FR-25j); mobile sign-in screens (FR-65–FR-66) |
