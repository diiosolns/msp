# V1 Release Handover — 1.0.0-rc.1 (Phase 9: installation and handover)

> **Phase 9D update (branch `release/v1-phase-09D`).** Profile photos (V1‑D104), logos served by the application (V1‑D105), one identity in navbar and sidebar (V1‑D106) and D‑39 decided (the theme panel is now *Institution branding*, saved for the whole institution). Migration `2026_12_21_000001_v1_profile_photo` adds a nullable `sys_users.avatar_path`.
>
> **Phase 9C update (branch `release/v1-phase-09C`).** The owner decided D‑40 (block, grandfather existing excess), D‑41 (every active institution under a system identity), D‑42 (sign-in limit keyed by email and IP) and D‑43 (retry policy confirmed; staff may resend an unknown delivery). All four are implemented and tested (matrix §8, §10 *After Phase 9C*). New: platform and institution setup guides with progress (`/platform/setup`, `/platform/tenants/{id}/setup`, `/setup`). Migration `2026_12_20_000001_v1_system_identity` adds one `sys_users` row. Upgrade note: plan limits now block by default, and the daily tasks start running for every active institution after `migrate`.
>
> **Phase 9B update (branch `release/v1-phase-09B`).** The owner decided D‑4, D‑5, D‑17, D‑44 and D‑46; all five are implemented or documented (matrix §8, §10 *After Phase 9B*). Changes to this handover: platform access is now by platform role (an extra upgrade step, §8 and [`V1_OPERATIONS.md`](V1_OPERATIONS.md) §3 step 8); the tenants 1–3 limitation in §9 now has a supported, reviewed procedure (`v1:legacy-ledger`, [`V1_OPERATIONS.md`](V1_OPERATIONS.md) §8.8) that still has to be run on production; D‑46 is no longer open.

**Branch:** `release/v1-phase-09`, from `main` at `93fe9eec` (the merge of PR diiosolns/msp#10).

**Procedures:** [`V1_OPERATIONS.md`](V1_OPERATIONS.md). **Changes:** [`../CHANGELOG.md`](../CHANGELOG.md). **Defect register and decisions:** [`V1_WORKFLOW_MATRIX.md`](V1_WORKFLOW_MATRIX.md) §7–§8.

**Evidence environment:**
- PHP 8.4.28, Laravel 13.46.0, MariaDB 10.11;
- Chromium through Playwright;
- disposable local databases only;
- synthetic users and clients;
- no real provider was contacted, and no settlement was fabricated.

## 1. Readiness verdict

**1.0.0-rc.1 is a local release candidate ready for owner review. V1 is not yet marked ready for production.**

**What is complete:**
- Every enabled feature has recorded passing evidence in this environment:
  - the three suites (§6.1);
  - the browser acceptance runs (§6.3);
  - the procedure rehearsals from the built archive (§6.2): clean install, upgrade on a restored copy, rollback, backup and restore;
  - every defect register row is ✔, including V1‑D99…D103 found in this phase.
- No code defect is known to be open.

**What still blocks a "V1 ready" mark** is external acceptance that cannot be produced from this environment (§10):
- **Electronic settlement:** settlement with a real provider (D‑1). Only signed fakes and manual confirmation were proven.
- **Production control totals:** for tenants 1–3 the institution must configure the GL mappings and post reviewed opening journals (`v1:legacy-ledger`, D‑44 decided in Phase 9B).
- **The deployment itself:** a real cPanel or VPS host, cron, SMTP and SMS sender.

The owner should also confirm or change the implemented default D‑45 (D‑46 was decided in Phase 9B: keep the checklist; D‑40…D‑43 in Phase 9C).

## 2. Changelog (this phase)

| Area | Change |
|---|---|
| Bootstrap | `php artisan v1:install`:<br>• `--check` preflight, which changes nothing;<br>• migrations, then reference seeders (permission catalogue, default role definitions), then the first platform owner;<br>• post-checks. |
| Owner password | read interactively, from `--password-file` (refused unless it is a regular file with no group or other permission bits), or from `--password-stdin`. It must have 12 or more characters with mixed case, a number and a symbol. There is no default, and it is never echoed or logged. `v1:platform-admin` takes the same options |
| Safety | `v1:install` refuses any database with institution, membership, client, loan, savings, payment or journal rows, and points to the upgrade procedure. The preflight fails on `APP_DEBUG=true` in production, on `MF_SEED_DEVELOPMENT_DATA=true`, and on a non-InnoDB `DB_ENGINE` |
| Backup and restore | `tools/v1/backup.sh` and `tools/v1/restore.sh` (checksummed MANIFEST, fingerprint comparison; the target database must exist and be empty unless `--replace` is given); `tools/v1/db_credentials.php` (0600 option file, so no password appears on a command line) |
| Release archive | `tools/v1/build_release.sh`: `git archive` of a clean commit, development files removed, `composer install --no-dev`, forbidden-content scan, boot smoke test, zip and tar.gz with `SHA256SUMS` |
| Defects | V1‑D99 icons invisible; V1‑D100 leading newline in every response; V1‑D101 dead seeders, controllers and views; V1‑D102 owner labelled "No Role Assigned"; V1‑D103 settings seeder targeting a missing table (found in the archive install rehearsal) |
| Documentation | `V1_OPERATIONS.md` (new), this file (new), `CHANGELOG.md` (new). Rewritten: `README.md`, `ROLE_SCOPING.md`, `ROUTE_FIXES.md`. Updated: `ADMIN_SETUP.md`, `USER_MANUAL.md`, `SYSTEM_TECHNICAL_REFERENCE.md`, `V1_WORKFLOW_MATRIX.md` |
| In-app help | new guide *Reconciliation and period close*: provider and bank steps, exceptions, approval and signed export, period cut-off, carry-forward. *Getting started* gains two-factor sign-in. Banking, accounting, payments and security guides updated |
| Version | `VERSION` = `1.0.0-rc.1`. `CHANGELOG.md` now ships in the archive (removed from `.gitattributes export-ignore`) |

**Dead-file removal (V1‑D101), 72 files.** Each file was checked for:
- Composer autoload and class references (FQCN, `::class`, `action()`, string controller references);
- `route:list`;
- `@include`, `@extends`, `@component`, `<x-…>`, `view()` / `View::make` / `Route::view`;
- dynamic view families. `accounting.<module>.show/form`, used by `AccountingCrudController`, and `dashboard.<group>`, used by `TenantDashboardService`, were kept.

The application has no Jobs, Listeners or Events directories. The one Mailable (`ContactEnquiryMail`) is used.

| Removed | Count |
|---|---|
| `database/seeders/Development/ComprehensiveDevelopmentSeeder_{API_Fixed,Corrected,Fixed,JSON_Fixed}.php` (duplicate class names, PSR‑4 violations) | 4 |
| `database/seeders/PermissionCatalogSeeder.php` (wrote a non-existent `name` column; unreferenced) | 1 |
| Unrouted controllers: Auth/Password; Branches/BranchReport, BranchUser, Cashbox; Clients/ClientStatement; Loans/LoanApproval, LoanDashboard; Payments/Reconciliation; Profile/Profile; Reports/Branch, Client, Financial, Loan, SavingsReport; Settings/Setting; Tenants/Branding, Configuration, Profile | 18 |
| `app/Http/Controllers/Concerns/ScopedRecords.php` (only those controllers used it) | 1 |
| Unrendered views and components: partials, `components/{tables,ui,dashboard,forms}`, `layouts/print`, form partials, `welcome` | 47 |
| `resources/views/accounting/journals.zip` | 1 |

## 3. Platform and dependency requirements

| Item | Requirement | Checked by |
|---|---|---|
| PHP | ≥ 8.4.1 (`composer.json`), CLI and web on the same version | `v1:install --check` |
| Extensions | ctype, curl, dom, fileinfo, gd, iconv, json, libxml, mbstring, openssl, pdo, pdo_mysql, simplexml, tokenizer, xml, xmlreader, xmlwriter, zip, zlib | `v1:install --check` |
| Database | MariaDB ≥ 10.6 (evidence on 10.11) or MySQL ≥ 8.0; InnoDB; utf8mb4 | `v1:install --check`, install post-check |
| Writable | `storage`, `storage/framework`, `storage/logs`, `bootstrap/cache` | `v1:install --check` |
| Cron | `schedule:run` and `queue:work database --stop-when-empty --max-time=50 --tries=1`, each every 5 minutes (or a supervised worker) | `V1_OPERATIONS.md` §4 |
| Not needed on the server | Node.js / npm (no frontend build), Composer (vendor is in the archive), root | — |

**Production Composer packages** (`composer.lock`):

| Package | Version |
|---|---|
| laravel/framework | 13.46.0 |
| laravel/sanctum | 4.5.0 |
| laravel/tinker | 3.2.0 |
| barryvdh/laravel-dompdf / dompdf/dompdf | 3.1.2 / 3.1.6 |
| phpoffice/phpspreadsheet | 5.12.0 |
| brick/math, brick/money | 1.0.0, 0.15.2 |
| spatie/laravel-permission | 8.6.1 |
| spatie/laravel-activitylog | 5.1.7 |
| spatie/laravel-medialibrary | 11.23.17 |
| spatie/laravel-backup | 10.5.2 (installed; the V1 procedures use `tools/v1/backup.sh`) |

`composer audit` on 2026-12-12: no security vulnerability advisories found.

## 4. Migration inventory (27, in run order)

| # | Migration | Purpose | Data effect |
|---|---|---|---|
| 1–3 | `0001_01_01_00000{0,1,2}_create_{users,cache,jobs}_table` | Laravel base: users/sessions/password resets, cache, jobs/failed jobs | creates |
| 4–13 | `2026_01_0{1..9}_000000_create_0{1..9}_*_tables`, `2026_01_10_000000_add_foreign_keys` | original schema: platform, tenants, access, clients, loans, savings, accounting, payments, operations, foreign keys | creates; no-op on an existing database |
| 14 | `2026_10_08_134322_create_personal_access_tokens_table` | Sanctum tokens | creates |
| 15 | `2026_10_08_134610_create_permission_tables` | Spatie permission tables (kept; not used by V1 decisions) | creates |
| 16 | `2026_10_08_134934_create_activity_log_table` | activity log | creates |
| 17 | `2026_11_19_000001_add_journal_workflow_controls` | journal maker-checker columns | additive |
| 18 | `2026_11_19_000002_repair_journal_workflow_table_engines` | engine repair for the journal workflow tables | engine only |
| 19 | `2026_11_22_000001_client_onboarding_kyc_workflow` | KYC workflow tables and columns | additive |
| 20 | `2026_12_11_000001_v1_database_compatibility` | Phase 2: MyISAM → InnoDB, keys and indexes; resumable ledger `sys_db_upgrade_steps`; refuses unsafe constraints and reports them | engine, keys and indexes; no row changed; irreversible by design |
| 21 | `2026_12_12_000001_v1_access_reconciliation` | Phase 3: permission catalogue sync, default roles, legacy-code grant copies | inserts only; `down()` no-op |
| 22 | `2026_12_13_000001_client_group_membership_periods` | Phase 4: group membership index | index only |
| 23 | `2026_12_14_000001_v1_settlement_and_reconciliation` | Phase 5: settlements, provider and bank reconciliation | additive |
| 24 | `2026_12_15_000001_v1_loan_lifecycle` | Phase 6: loan lifecycle columns and tables | additive |
| 25 | `2026_12_16_000001_v1_savings_lifecycle` | Phase 7: savings lifecycle | additive |
| 26 | `2026_12_17_000001_v1_scheduled_task_runs` | Phase 8: `sys_scheduled_task_runs` | additive |
| 27 | `2026_12_18_000001_v1_two_factor_authentication` | Phase 9 closure: four nullable `sys_users` columns | additive |

**This phase adds no migration.** A fresh install runs all 27. An upgrade from the production export runs those not yet recorded.

## 5. Route and role matrix

- [`v1/ROUTE_TABLE.md`](v1/ROUTE_TABLE.md) and [`v1/route_role_matrix.json`](v1/route_role_matrix.json) were regenerated this phase with `tools/v1/route_inventory.php`.
- Result: 600 registrations; 0 shadowed, 0 overwritten names, 0 order-captured, 0 non-catalogue codes, 0 missing actions.
- Unchanged from Phase 8 apart from the timestamp: the removed controllers had no routes.
- Persona outcomes are in [`V1_ACCESS.md`](V1_ACCESS.md) §4 (`PersonaAccessMatrixTest`) and the GET probe in [`V1_RELEASE_ACCEPTANCE.md`](V1_RELEASE_ACCEPTANCE.md) §9.

## 6. Workflow and rehearsal results

### 6.1 Test suites

| Suite | Result |
|---|---|
| SQLite (`vendor/bin/pest`) | 149 tests: 24 passed, 125 skipped (they need MariaDB), 877 assertions |
| MariaDB (`vendor/bin/pest -c phpunit.mariadb.xml`) | 149 tests: **148 passed, 1 skipped**, 5 262 assertions |
| MariaDB with `config:cache` and `route:cache` | 149 tests: **148 passed, 1 skipped**, 5 262 assertions |
| Upgrade rehearsal (`tools/v1/upgrade_rehearsal.sh msp_upgrade`) | **REHEARSAL PASSED**:<br>• two injected interruptions, each with 0 data differences;<br>• resume to InnoDB 126, 249 foreign keys, ledger 315 steps completed;<br>• re-run is a no-op;<br>• restore from backup: 0 differences |
| Original data (`tools/v1/original_columns_check.sh msp_upgrade msp_rehearsal_a`) | **ORIGINAL ROWS UNCHANGED** in 118 tables. Rows were appended only to `migrations` (+8), `sys_permissions` (+17), `sys_role_permissions` (+245) and `sys_user_permissions` (+2) |

**New tests this phase:**

| Test | Proves |
|---|---|
| `InstallBootstrapTest` (3) | On its own disposable database (`msp_install_test`):<br>• `--check` changes nothing;<br>• install from a 0600 password file: password absent from output and `laravel.log`; one active owner whose hash verifies; no business rows; all InnoDB; every migration ran; re-run idempotent; the owner can sign in;<br>• 0644 file refused; no password source refused; existing institution refused;<br>• production with debug on fails preflight with nothing changed |
| `ReleaseHandoverTest` (5) | icons.css current and loaded (V1‑D99); no PHP file emits bytes before `<?php` and pages start with the doctype (V1‑D100); no duplicate or misplaced class (V1‑D101); owner sidebar label (V1‑D102); in-app reconciliation and two-factor guides render and every guide is in the manual |

### 6.2 Procedures rehearsed

| Procedure | Rehearsal | Result |
|---|---|---|
| `v1:install` on an empty database | `msp_install_test`, interactive validation and stdin paths | preflight OK, with WARN for APP_URL http, MAIL array, QUEUE sync and no SMS secret, as expected locally. Install about 7.8 s, 248 permission codes, owner #1. Re-run: "already exists". Weak stdin password refused; stdin with `--admin-name` created |
| `v1:install` on existing data | `msp_p8` (upgraded production copy) | **refused**, listing the business tables with rows; nothing changed |
| Backup | `tools/v1/backup.sh` on `msp_bk_src` (copy of `msp_p8`) | BACKUP OK, 11 MB; MANIFEST with 3 sha256 lines, 123 tables |
| Restore into an empty database | `restore.sh … msp_bk_dst` | **123 tables, 4 058 rows compared; 0 differences** |
| Restore safety | second restore without `--replace` / with `--replace` / tampered `db.sql.gz` / missing target | refused / 0 differences / refused (checksum mismatch) / refused |
| Cron-form queue worker | `queue:work database --stop-when-empty --max-time=50 --tries=1` | `Worker STOPPED Queue empty`, exit 0 |
| **Release archive build** | `tools/v1/build_release.sh <commit>` | RELEASE OK:<br>• `SHA256SUMS` verifies;<br>• 16 886 files, about 93 MB unpacked, 36 MB zip, 28 MB tar.gz;<br>• 102 production packages, 27 migrations;<br>• no `.env`, logs, dumps, keys, `.git`, tests, `CLAUDE.md`/`AGENTS.md` or Pest;<br>• `storage` and `bootstrap/cache` contain only `.gitignore`. |
| Builder hardening (found while building) | | In this environment GitHub refused Composer's zipball downloads (403), so Composer cloned 102 packages from source: `.git` directories and the packages' test fixture keys entered `vendor`. The forbidden-content scan **refused the build**. The builder now replaces any cloned package with `git archive` of its locked commit, which is the same tree a dist zipball holds. An absolute output directory now works, and runtime files left by the smoke boot are removed |
| **Clean install from the archive** | extracted archive, `.env` from `.env.example` (production, debug off), `key:generate`, `v1:install --check`, `v1:install --password-file` on the new empty database `msp_rc_install_test` | preflight passed (WARN only for http `APP_URL`, mail `log`, no SMS secret). Installed in 6 s, 248 codes, owner #1, every post-check OK. Password absent from logs; re-run idempotent. Then `optimize`, `artisan serve`:<br>• `/up` 200;<br>• the owner signs in (302 → `/platform/dashboard`);<br>• platform dashboard, institutions, users, system health and jobs, profile and the reconciliation help guide all answer 200;<br>• `icons.css` is loaded;<br>• no error in the log. |
| Found during that rehearsal | | V1‑D103: the install printed "Skipped settings defaults" from a seeder aimed at a table that does not exist. Fixed in this phase |
| **Upgrade from the archive on a restored copy** | archive `tools/v1/backup.sh` of `msp_upgrade` (pre-V1 export), then `restore.sh` into the empty `msp_rc_upgrade_test` (0 differences), then §3 steps 3–8 with archive code: `down`, fingerprint, `schema-audit`, `migrate --force`, re-run, fingerprint, `schema-audit`, `control-totals`, `optimize`, `up` | migrate exit 0 in 36 s; re-run "Nothing to migrate"; InnoDB 126/126.<br>Audit before: 86 blockers, exactly the 62 engine and 24 hash-index findings the upgrade converts. Audit after: **0 blockers**, 65 warnings, 182 info.<br>`original_columns_check.sh`: **ORIGINAL ROWS UNCHANGED** (118 tables).<br>Control totals: the 6 known non-comparable totals of tenants 1–3 (D‑44); tenant 5 trial balance balanced.<br>Cron-form worker: exit 0. `schedule:list`: 4 tasks |
| **Rollback from the archive** | §10 code-and-database: `restore.sh <pre-upgrade backup> msp_rc_upgrade_test` | without `--replace`: **refused** (126 tables). With `--replace`: RESTORE OK, 0 differences; back to InnoDB 56 / MyISAM 62 and 19 migrations, as before the upgrade |

### 6.3 Browser acceptance (UI) on the release candidate

Chromium, `msp_ui_staging_test` rebuilt before each script, served from the branch.

| Script | Result |
|---|---|
| `tools/v1/ui/acceptance.mjs` (Phase 7B interface cases) | **28/28** |
| `tools/v1/ui/reconciliation_acceptance.mjs` (provider and bank: exceptions block submit, no self-approval, other branch 404, independent approval once, signed export, iPhone 13, stale approval 409) | **17/17** |
| `tools/v1/ui/phase8_acceptance.mjs` (branch, settings, reports, worker retry on a phone) | **14/14** |
| `tools/v1/ui/two_factor_acceptance.mjs` (new) | **13/13**:<br>• enrolment behind password confirmation; key shown in groups of four;<br>• a wrong code marks the field `aria-invalid`;<br>• 8 recovery codes shown once;<br>• challenge at 390 px: wrong code refused, right code accepted;<br>• a recovery code works once;<br>• no JavaScript errors |

## 7. Frontend: build instructions, measured asset change, screenshots

**Build:** none on the server. To regenerate icons after a view change, run `php tools/v1/ui/build_icons.php` and commit `public/assets/msp/icons.css`; `ReleaseHandoverTest` fails if it is stale. Details are in `V1_OPERATIONS.md` §11. `package.json` and `vite.config.js` are unused scaffolding.

**V1‑D99:**
- Every view uses Tabler icon classes (`ti ti-*`), but no layout loaded an icon font or stylesheet. All 51 icons in use were 0 px wide: close buttons, the menu toggle, action buttons and empty states had no visible symbol.
- Loading the Tabler webfont would add about 0.7 MB per first visit (`tabler-icons.woff2` 503 KB plus `tabler-icons.min.css` about 210 KB). Instead, `build_icons.php` writes CSS mask rules from the shipped Tabler SVGs for exactly the icons the views use. They inherit `currentColor` and size with the text.

**Measured with `tools/v1/ui/capture.mjs`** on the staging dataset (cache disabled):
- before: `main` 93fe9eec on port 8078;
- after: this branch on port 8077;
- raw files: [`v1/ui/phase9-network-before.json`](v1/ui/phase9-network-before.json) and [`v1/ui/phase9-network-after.json`](v1/ui/phase9-network-after.json).

| Page | Before | After |
|---|---|---|
| Loan detail | 8 requests, 992.9 KiB | 9 requests, 1 024.0 KiB |
| Client KYC | 11 requests, 1 067.3 KiB | 12 requests, 1 098.5 KiB |
| Platform dashboard | 10 requests, 1 859.0 KiB | 11 requests, 1 890.2 KiB |
| Every captured page | — | +1 request (`icons.css`), +31.6 KB uncompressed, +3.1 KB gzipped |

| Measure | Before | After |
|---|---|---|
| Icon width on `/loans/applications` | 0 px (`mask: none`) | 16 px (mask) |

**Screenshots** (`docs/v1/ui/`):

| File | Shows |
|---|---|
| `phase9-icon-before.png` / `phase9-icon-after.png` | the same toolbar without and with icons |
| `phase9-loan-detail-desktop.png` | loan detail, desktop |
| `phase9-provider-reconciliation-mobile.png` | provider reconciliation, 390 px |
| `phase9-bank-reconciliation-desktop.png` | bank reconciliation, desktop |
| `phase9-two-factor-challenge-mobile.png` | two-factor challenge, 390 px |

The brand reads "Laravel" in the screenshots because the staging `APP_NAME` is the framework default. Set `APP_NAME` in production.

## 8. Release checklist (operator)

1. Build the archive from the merged, approved commit (`V1_OPERATIONS.md` §1). Verify `SHA256SUMS`.
2. Upgrade: §3, including the backup, the maintenance window, the schema audit, `migrate`, the fingerprint, control totals, the platform role of the owner (`v1:platform-role`, D‑5) and the smoke test. Fresh install: §2.
3. Cron entries (§4), first backup (§5), uptime monitor on `/up` (§7).
4. Platform owner turns on two-factor sign-in.
5. Configure SMTP; test a password reset to a real mailbox.
6. Train finance staff with `V1_OPERATIONS.md` §8 and the in-app *Reconciliation and period close* guide, on a staging copy.

## 9. Known limitations

- **No provider integration was accepted against a real provider (D‑1).** Settlement callbacks, retries and reconciliation were proven with signed fakes and manual confirmation only.
- **Tenants 1–3 in the production export (D‑44, with D‑7 and D‑33):**
  - they have no GL mappings;
  - their journals carry the pre-V1 status `active`;
  - their sub-ledger and GL control totals cannot be compared until the institution configures the mappings and posts reviewed opening journals (`v1:legacy-ledger`, [`V1_OPERATIONS.md`](V1_OPERATIONS.md) §8.8; D‑44 decided in Phase 9B). Nothing is rewritten automatically;
  - their loans have no repayment schedule: the opening journal puts the principal on the GL, but servicing needs a schedule the institution enters.
- **Period close does not check reconciliations (D‑46, decided: keep the checklist).** It refuses unposted journals only; the reconciliation steps are a documented checklist.
- **Two-factor sign-in is optional (D‑45)**, and an administrator cannot reset another user's second factor from the screens. The reset is a documented database operation.
- **Plan quotas block new additions by default; existing excess is kept (D‑40, decided in Phase 9C).** Scheduled institution tasks run for every active institution under the system identity (D‑41, decided in Phase 9C).
- **No cPanel rehearsal.** The procedures were rehearsed with the same commands on local MariaDB 10.11. Hosts differ in PHP binary paths and cron limits; `v1:install --check` reports what a host lacks.
- **Backups are not encrypted by the script.** They are written with mode 0700/0600 under `storage/app/private/backups`; off-site copies must be encrypted by the operator's storage.
- **Laravel Boost is not installed (D‑6).**
- **Defaults awaiting owner confirmation:** D‑45 and earlier open decisions in matrix §8 (D‑40…D‑43 decided in Phase 9C).

## 10. External acceptance still pending

| Item | Who | Blocks |
|---|---|---|
| Provider sandbox, then production, callbacks and statements (D‑1) | owner and provider | sign-off of electronic settlement |
| Run the D‑44 procedure for tenants 1–3 on production (mappings, `v1:legacy-ledger --prepare`, second-user posting); `v1:seed-residue --apply` decision (D‑7) | institution accountant and owner | production control totals |
| Qualified review of the accounting and regulatory calculations | institution's accountant or auditor | statutory use of reports |
| SMTP, SPF/DKIM and SMS delivery from the production sender | operator | notifications |
| Production deployment, cron and tagging | owner (separate instruction) | go-live |
| Confirmation of default D‑45 | owner | — |
| Assign platform roles after the production upgrade (`v1:platform-role`, D‑5) | operator | platform access |
