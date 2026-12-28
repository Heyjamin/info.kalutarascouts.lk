# Kalutara Scouts Data Portal

Youth membership, programme, and district finance system for the **Kalutara District Scout Association**.

| | |
|---|---|
| **Live site** | https://info.kalutarascouts.lk |
| **Database (scouts)** | `kalutar1_info` (read/write) |
| **Database (leaders / staff)** | `kalutar1_wdb` (read / auth; companion app) |
| **Companion app** | https://adm.kalutarascouts.lk (Warrant / Leaders) |

Staff sign in with the same accounts as the Warrant DB. Scouts sign in with register number (current or previous) and a staff-issued PIN.

---

## What this portal does

- Scout register, profiles, guardians, photos, section history  
- Awards and proficiency badges (pathways, examiners, Progress log, badge chits)  
- Award requests: leaders submit a bulk request, scouts request their own badge, the Badge Secretary approves or returns it  
- Events and attendance  
- Staff access levels (district / Badge Secretary / scout leader)  
- System integrity (data fill, register-number format, group-number correction, age archive, census membership year)  
- System backup of `kalutar1_info` (manual, weekly, monthly; cron token optional)  
- Cookie acceptance, browser cache of static files, and the Google tag `GTM-K8P8FZ88` after Accept  
- District **Finance**: census fees, invoices (incl. Other deposits), cash & bank (deposit/draw/charge/interest), Due to NHQ, staff credit notes (Due to creditors), payment vouchers (cash default or bank when selected), reports  

It does **not** own leader, warrant, or Scout group master data — those stay in the Warrant DB.

---

## Requirements

- PHP 8+ with `mysqli`  
- MySQL / MariaDB  
- Shared DB user with access to both `kalutar1_info` and `kalutar1_wdb` (e.g. `kalutar1_scdata`)  
- Optional: Cloudflare Turnstile keys, Microsoft Graph cert settings, `GA_MEASUREMENT_ID`, `BACKUP_CRON_TOKEN` (see `.env.example`)

---

## Setup

1. Point the web root at this project (or its `public_html` equivalent).  
2. Configure `config.php` (host, user, password, DB names). Do not commit real secrets to public remotes.  
3. Apply the youth schema once:

```bash
mysql -u … -p kalutar1_info < sql/kalutar1_info.sql
```

4. Warrant DB schema is owned by the Leaders app; `sql/Leaders_schema.sql` is a **reference copy** only.  
5. Sign in as a WDB **administrator**. Open **Finance** once so census/finance tables are created automatically.  
6. Under **Finance → Finance settings**, set census officer, bank/NHQ details, FY end month, and staff finance capabilities. Set scout/leader census fees under **Census fees**.  
7. Set `GA_MEASUREMENT_ID=GTM-K8P8FZ88` in `.env` so the Google tag can load after a visitor accepts cookies.  
8. Optional: set `BACKUP_CRON_TOKEN` and schedule `php cron/backup.php weekly TOKEN` and `php cron/backup.php monthly TOKEN`.

---

## Project layout

```
├── config.php              Dual MySQL connections + Turnstile
├── index.php               Staff dashboard
├── api.php
├── pages/                  Staff, scout, and finance screens
├── includes/               Auth, access, programme, integrity, census, finance, cookies, analytics
├── components/             Header / footer / cookie banner
├── css/  js/  img/         Assets (compressed scene background, cookie and analytics scripts)
├── sw.js                   Browser cache of static files after cookie Accept
├── sql/
│   ├── kalutar1_info.sql   Youth / portal schema (apply to kalutar1_info)
│   └── Leaders_schema.sql  Warrant DB reference (do not apply from this app)
└── docs/
    ├── USER_GUIDE.md       Day-to-day user guide (all modules)
    ├── SRS.md              Requirements
    ├── spec.md             Build / architecture contract
    └── census-finance-module-plan.md
```

Census and finance tables are created by `ensure_finance_schema()` in `includes/finance.php` on first use (no separate SQL dump required).

---

## Main URLs

| Area | Path |
|------|------|
| Staff sign-in | `/pages/Login.php` |
| Scout PIN sign-in | `/pages/ScoutLogin.php` |
| Scout records | `/pages/Scout.php` |
| System integrity | `/pages/Integrity.php` (admin) |
| Staff access | `/pages/StaffAccess.php` (admin) |
| Award requests | `/pages/AwardRequests.php` (Badge Secretary / admin) |
| System backup | `/pages/SystemBackup.php` (admin) |
| Finance hub | `/pages/Finance.php` |

---

## Documentation

- **[docs/USER_GUIDE.md](docs/USER_GUIDE.md)** — how staff, leaders, finance officers, and scouts use every module  
- [docs/SRS.md](docs/SRS.md) — what the product must do  
- [docs/spec.md](docs/spec.md) — architecture, schema shape, phases  
- [docs/census-finance-module-plan.md](docs/census-finance-module-plan.md) — census / finance design  

**First-time Admin checklist:** Staff access → Census fees → Finance settings (officer, FY, openings) → Bank account & officers → issue a test invoice.

---

## Security notes

- Youth data is written only to `kalutar1_info`.  
- `$conn_wdb` is for SELECT (and the documented warrant-photo exception).  
- State-changing forms use CSRF and Turnstile where configured.  
- Scout PINs are stored hashed; plain PIN is shown once at issue time.  
- Finance payments use dual control (authorize, then DC approve; requester ≠ authoriser ≠ DC) before cash **or** bank is deducted (cash by default; bank only when selected on the request) and a payment voucher is issued. Staff credit notes record personal cash advances; settlement uses the same voucher path.  
- The sign-in cookie is always used. Preference cookies, the static-file cache, and Google Analytics run only after **Accept**. **Essential only** keeps the sign-in cookie.  
- Aged-out scouts may still sign in with their PIN and open their own profile. Inactive, transferred, and left records stay closed.

---

## Licence / ownership

Internal system for Kalutara District Scout Association. Not a public open-source package unless the district publishes it as such.
