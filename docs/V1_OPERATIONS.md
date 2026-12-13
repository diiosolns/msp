# V1 Operations Runbook

These are the procedures for installing, upgrading, running and recovering the V1 microfinance application. Each procedure says how it was rehearsed. Evidence for each step is in [`V1_RELEASE_HANDOVER.md`](V1_RELEASE_HANDOVER.md).

**Conventions:**
- `APP` is the application directory on the server, for example `/home/<cpanel-user>/msp`.
- Run every command from `APP` as the account that owns the files, never as root on cPanel.
- The cPanel steps use the standard cPanel screens: *MySQL Databases*, *MultiPHP Manager*, *Select PHP Version*, *Cron Jobs* and *File Manager*.
- The rehearsals ran on local disposable MariaDB 10.11 databases, using the same commands as a server. No real cPanel host and no production database were touched (§12).

| § | Procedure |
|---|---|
| 1 | Release archive and platform requirements |
| 2 | Fresh installation |
| 3 | Upgrade of an existing cPanel installation |
| 4 | Queue worker and scheduler |
| 5 | Backup and restore |
| 6 | Schema conversion (MyISAM → InnoDB, keys, indexes) |
| 7 | Monitoring |
| 8 | Reconciliation operations and training |
| 9 | Incident recovery |
| 10 | Rollback |
| 11 | Frontend assets |
| 12 | What was rehearsed |

---

## 1. Release archive and platform requirements

**Build** (from a clean checkout of the approved commit, on a machine with Composer):

```bash
tools/v1/build_release.sh <commit> storage/app/private/release
```

The builder produces `msp-<version>.zip`, `msp-<version>.tar.gz`, `MANIFEST.txt` and `SHA256SUMS`.

**What the archive contains:**
- tracked files only, taken from `git archive`. A host `.env`, logs, uploaded documents, caches, database dumps and `node_modules` cannot be included;
- production Composer dependencies only (`--no-dev`, optimised autoloader);
- an empty `bootstrap/cache`;
- `REVISION`, which records the commit.

**What is removed:** tests, agent and IDE tooling, browser-test scripts, the dump sanitiser, and unused Tabler icon formats (EPS, PDF, PNG and the webfont).

**Checks before packaging:**
- the builder scans for forbidden content (`.env`, `*.sql`, `*.log`, keys, `APP_KEY=` values, runtime files under `storage`), and the build fails if any is found;
- it boots the archive (`route:list`, `v1:install` present, no dev packages) before packaging.

Verify the download on the server:

```bash
sha256sum -c SHA256SUMS
```

**Requirements** (checked by `php artisan v1:install --check`):

| Item | Requirement |
|---|---|
| PHP | 8.4.1 or later (`composer.json`: `^8.4.1`); CLI and web on the same version (cPanel: *MultiPHP Manager* for the domain, and `/opt/cpanel/ea-php84/root/usr/bin/php` or the `php` alias for cron) |
| PHP extensions | ctype, curl, dom, fileinfo, gd, iconv, json, libxml, mbstring, openssl, pdo, pdo_mysql, simplexml, tokenizer, xml, xmlreader, xmlwriter, zip, zlib |
| Database | MariaDB 10.6+ (rehearsed on 10.11) or MySQL 8.0+; InnoDB; `utf8mb4` |
| Disk | about 95 MB for the unpacked application (36 MB zip), plus backups and uploaded documents |
| Web server | Apache with `.htaccess` (`public/.htaccess` is shipped) or Nginx; the document root **must** be `APP/public` |
| Cron | one entry every 5 minutes (§4) |
| Mail | an SMTP account for password resets and notifications |
| Not needed on the server | Node.js, npm, Composer (dependencies are in the archive), root access |

---

## 2. Fresh installation

Rehearsed: `InstallBootstrapTest` (3 tests), plus `v1:install` from the release archive on an empty database (§12).

**Prepare on cPanel:**
1. *MySQL Databases*:
   - create a database and a user with a long random password;
   - grant the user ALL PRIVILEGES on that database only.
2. *MultiPHP Manager*: set PHP 8.4 for the domain. *Select PHP Version*: enable the extensions in §1.
3. Upload `msp-<version>.zip` above the web root, for example to `/home/<user>/msp`. Extract it in *File Manager*, then check it with `sha256sum -c` in the terminal if one is available.
4. Point the domain's document root at `APP/public`:
   - *Domains* → *Manage* → *Document Root*;
   - if the main domain's root cannot be changed, use a subdomain, or replace `public_html` with a symlink to `APP/public`.
   - Never serve `APP` itself: `.env` and `storage` would be reachable.

**Configure:**

1. Create the environment file and lock it down:

   ```bash
   cp .env.example .env && chmod 600 .env
   ```

2. Edit `.env`:

   | Key | Value |
   |---|---|
   | `APP_NAME` | your product or institution name, shown in the header and in mails |
   | `APP_ENV` | `production` |
   | `APP_DEBUG` | `false` |
   | `APP_URL` | `https://…` |
   | `DB_CONNECTION` | `mysql` |
   | `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | the cPanel database and user |
   | `MAIL_MAILER` | `smtp`, plus the `MAIL_*` settings |
   | `QUEUE_CONNECTION` | `database` |
   | `SESSION_DRIVER` | `database` |
   | `SESSION_SECURE_COOKIE` | `true` |
   | `CACHE_STORE` | `database` |
   | `SMS_*`, `SMS_WEBHOOK_SECRET` | when SMS is used |

3. Generate the application key:

   ```bash
   php artisan key:generate
   ```

   Store a copy of `.env`, which holds `APP_KEY`, in the institution's password vault. Without the same key, encrypted values cannot be read: two-factor secrets, provider credentials and signed exports.

**Preflight.** Run:

```bash
php artisan v1:install --check
```

Every line must be `OK` or a `WARN` you accept. Nothing is changed by this step.

**Install the platform owner.** The password is never typed on the command line. Choose one:

- interactive:

  ```bash
  php artisan v1:install --admin-email=owner@example.org --admin-name="Platform Owner"
  ```

- unattended, from a file only the account can read. Delete the file afterwards:

  ```bash
  umask 077; printf '%s\n' '<password>' > ~/owner.pw
  php artisan v1:install --admin-email=owner@example.org --admin-name="Platform Owner" --password-file=~/owner.pw --no-interaction
  shred -u ~/owner.pw
  ```

- unattended, from standard input (for example from a deployment vault):

  ```bash
  vault-read owner-password | php artisan v1:install --admin-email=owner@example.org --admin-name="Platform Owner" --password-stdin --no-interaction
  ```

**What `v1:install` does:**
1. Preflight.
2. It refuses a database that already holds institution data; that is an upgrade (§3).
3. `migrate --force`.
4. Reference data only: the permission catalogue and the default role definitions. **No institution, client, user or money row.**
5. The first platform owner, with the **Platform Super Administrator** role (decision D‑5). The password must have at least 12 characters, upper and lower case, a number and a symbol. There is no default password.
6. Post-checks: every table is InnoDB, no institution or money rows, one active owner holding the Super Administrator role, catalogue present.

It is safe to re-run: completed steps are skipped and a second owner is never created.

**Finish:**

```bash
php artisan storage:link
php artisan optimize
```

Then add the cron entries (§4), take the first backup (§5), and sign in at `https://<domain>/login`. Then:
- turn on two-factor sign-in for the owner (*Profile → Two-factor sign-in*);
- give other platform staff only the platform role they need (*Platform → Users → user → Platform roles*; [`V1_ACCESS.md`](V1_ACCESS.md) *Platform roles*);
- create the first institution under *Platform → Institutions* (onboarding), or approve a self-registered one (status `pending` → `active`, decision D‑4);
- create the institution owner, branches, fiscal year, chart of accounts, GL mappings, products and staff, as described in [`ADMIN_SETUP.md`](ADMIN_SETUP.md) and [`USER_MANUAL.md`](USER_MANUAL.md);
- follow **Platform Setup** (`/platform/setup`) until every step is ticked, and each institution's **Setup guide** (`/platform/tenants/{id}/setup`, also linked from *Institution onboarding*); the institution owner sees the same checklist under **Setup Guide** (`/setup`) and on the dashboard until it reaches 100 % (Phase 9C).

The health endpoint `GET /up` answers 200 when the application boots.

---

## 3. Upgrade of an existing cPanel installation

Rehearsed on `msp_upgrade`, the sanitised pre-V1 production export:
- `tools/v1/upgrade_rehearsal.sh` with two injected interruptions, a resume, a re-run as no-op, and a restore with 0 differences;
- `tools/v1/original_columns_check.sh`: every original row and column unchanged;
- the same upgrade from the release archive on a restored backup (§12).

1. **Announce a window.** The upgrade converts 62 MyISAM tables. `migrate` took about 36 s on a copy of the production export, run from the release archive on local MariaDB 10.11. Plan 30 minutes, including checks.
2. **Back up** (§5): `tools/v1/backup.sh`, then copy the backup off the server. Also copy the current `APP` directory, for example in *File Manager*: compress → download.
3. Maintenance mode, and stop the background work:

   ```bash
   php artisan down --retry=60
   ```

   Disable the cron entries in cPanel *Cron Jobs* (comment them out).
4. Fingerprint, and audit the existing schema:

   ```bash
   php artisan v1:fingerprint --output=storage/app/private/v1-upgrade/before.json
   php artisan v1:schema-audit --persist
   ```

   Before the upgrade, the only expected blockers are `engine` (non-InnoDB tables) and `hash_index` (`USING HASH` unique keys). The upgrade converts them; the production export has 62 and 24. Stop and review any other blocker first. `warning` findings are reviewed, not changed ([`V1_DATABASE_UPGRADE.md`](V1_DATABASE_UPGRADE.md) §1).
5. **Replace the code; keep the data:**
   - extract the new archive next to the old one, for example `APP.new`;
   - copy `.env` and `storage/app` from the old directory into the new one;
   - swap the directories: `mv APP APP.old && mv APP.new APP`. On cPanel, rename in *File Manager*. The document root keeps pointing at `APP/public`.
6. Migrate:

   ```bash
   php artisan migrate --force
   ```

   If it stops (timeout, lost session), run it again: each schema step is recorded in `sys_db_upgrade_steps` and resumes. `php artisan v1:schema-upgrade --force` applies the same steps outside a migration.
7. Verify:

   ```bash
   php artisan v1:fingerprint --output=storage/app/private/v1-upgrade/after.json
   php artisan v1:schema-audit
   php artisan v1:control-totals --json=storage/app/private/v1-upgrade/control-totals.json
   ```

   After the upgrade, the schema audit must show no blocker (rehearsal: 0 blockers, 65 warnings, 182 info). Keep the control-totals output. The fingerprint comparison lists only the added columns, tables and catalogue rows; `tools/v1/original_columns_check.sh` proves that original rows are unchanged when run on a copy.
8. **Give the platform owner a platform role (decision D‑5).** The upgrade creates the five platform roles but assigns none, so every platform page answers 403 until this runs:

   ```bash
   php artisan v1:platform-role owner@example.org --role="Platform Super Administrator"
   ```

   The owner then assigns roles to other platform staff on *Platform › Users › user › Platform roles*.
9. `php artisan optimize`, `php artisan up`, re-enable cron.
10. Smoke test:
   - `GET /up` answers 200;
   - sign in as the platform owner (the platform dashboard opens) and as one institution user;
   - open a loan, a savings account and a reconciliation;
   - *Platform → Monitoring* (system health).
11. **Data hygiene (optional, decision D‑7).** Run `php artisan v1:seed-residue` and review the list. Run `--apply` only after the owner approves it ([`ADMIN_SETUP.md`](ADMIN_SETUP.md)).
12. **Pre-V1 balances (decision D‑44).** Run `php artisan v1:legacy-ledger` and bring the listed balances in with reviewed opening journals (§8.8).
13. **Phase 9C defaults.** Plan limits now block new additions by default (D‑40; set `MF_QUOTA_ENFORCEMENT=report` only to keep the old behaviour); the daily tasks start running for every active institution after `migrate` creates the system identity (D‑41); `MF_LOGIN_PER_IP_PER_MINUTE` (default 60) is optional (D‑42).

The upgrade never deletes or rewrites customer or financial rows. Rows that need a business decision are reported and refused by the workflows until they are reconciled: legacy `active` statuses, unbacked balances (D‑33, D‑44, §8.8).

---

## 4. Queue worker and scheduler

The scheduler is in `routes/console.php`: `communications:dispatch` every 5 minutes, plus the daily tasks (overdue refresh, penalties, savings accrual), which run for every active institution under the system identity *System (scheduled tasks)* (decision D‑41, Phase 9C; [`ADMIN_SETUP.md`](ADMIN_SETUP.md#scheduler-workers-and-callbacks-phase-8)). There is no institution opt-in. Every task is `withoutOverlapping`. Rehearsed by `SchedulerCommunicationsTest` and the Phase 8 browser run, which used a real worker.

**cPanel *Cron Jobs*** (two entries, every 5 minutes, cPanel's shortest interval; every task fires on a minute divisible by 5). Use the PHP 8.4 binary path the host gives for cron:

```
*/5 * * * * cd /home/<user>/msp && php artisan schedule:run >> /dev/null 2>&1
*/5 * * * * cd /home/<user>/msp && php artisan queue:work database --stop-when-empty --max-time=50 --tries=1 >> /dev/null 2>&1
```

The second line drains the queue and exits within a minute. Shared hosting cannot keep a long-running process. The command form was rehearsed: an empty queue exits with `Worker STOPPED Queue empty`, exit code 0.

**VPS with a process supervisor:** run one long-lived worker instead of the second cron line:

```
php artisan queue:work database --tries=1 --max-time=3600
```

After every deployment, run `php artisan queue:restart` so workers load the new code.

**Checks:**
- *Platform → Monitoring → Jobs* and *Failed jobs*;
- `sys_scheduled_task_runs`: each daily run is `completed`, or `skipped` with a reason;
- a message stuck in `processing` longer than `MF_NOTIFY_STALE_MINUTES` (15) is failed as "delivery unknown" and is never resent automatically.

---

## 5. Backup and restore

Rehearsed on a copy of the upgraded production database (123 tables, 4 058 rows):
- backup → restore into an empty database: fingerprint 0 differences;
- a second restore was refused without `--replace`;
- `--replace` restored again with 0 differences;
- a tampered backup was refused (checksum mismatch);
- a missing target database was refused.

**Backup** (daily, and before every upgrade):

```bash
tools/v1/backup.sh                       # → storage/app/private/backups/<UTC timestamp>/
```

| File | Content |
|---|---|
| `db.sql.gz` | consistent `mariadb-dump --single-transaction`; no downtime |
| `fingerprint.json` | row counts, content hashes and money totals of every table |
| `files.tar.gz` | uploaded client documents and exports (`storage/app/private`, `storage/app/public`) |
| `MANIFEST` | version, commit, migration count, sha256 of each file |

**Notes:**
- The database password is read from `.env` into a temporary 0600 option file. It never appears on a command line.
- `.env` is not in the backup. Keep it, and especially `APP_KEY`, separately.
- Copy each backup off the server (cPanel *Backup* download, `rsync`, or the host's off-site backup) and keep at least 7 daily and 4 weekly copies.
- A cron line for a nightly backup:

  ```
  15 2 * * * cd /home/<user>/msp && tools/v1/backup.sh >> storage/logs/backup.log 2>&1
  ```

- Prune old directories after copying them off.

**Restore:**
1. Create the target database first (cPanel *MySQL Databases*); the script never creates or drops databases.
2. Restore:

   ```bash
   tools/v1/restore.sh storage/app/private/backups/<stamp> <target_db>            # target must be empty
   tools/v1/restore.sh storage/app/private/backups/<stamp> <live_db> --replace    # incident recovery only
   tools/v1/restore.sh <dir> <db> --files                                         # also restore uploaded files
   ```

The script:
- verifies every checksum;
- refuses a non-empty target unless `--replace` is given;
- loads the dump;
- compares the restored fingerprint with the backup's and **fails unless there are 0 differences**.

**Restore drill.** Once a quarter, restore the latest backup into a scratch database (for example `<prefix>_restorecheck`), keep the "0 differences" line as evidence, and drop the scratch database.

---

## 6. Schema conversion (MyISAM → InnoDB, keys, indexes)

The conversion is part of the upgrade migration `2026_12_11_000001_v1_database_compatibility`. Details are in [`V1_DATABASE_UPGRADE.md`](V1_DATABASE_UPGRADE.md).

**What it does, per table, in a resumable ledger (`sys_db_upgrade_steps`):**
- converts the engine to InnoDB;
- replaces HASH unique keys;
- adds the missing indexes and foreign keys only when the existing rows satisfy them. Orphans and duplicates are reported with their ids and **not** changed; their constraint waits for a reviewed correction.

**Before:**
- a backup (§5);
- `v1:schema-audit --persist`;
- enough free disk for a copy of the largest table.

**During:** maintenance mode. An interruption is safe: re-run `php artisan migrate --force`.

**After:**
- `v1:schema-audit` shows no blocker;
- every table is InnoDB:

  ```sql
  SELECT engine, COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() GROUP BY engine;
  ```

A fresh installation creates InnoDB tables directly (`DB_ENGINE=InnoDB`). `v1:install --check` fails if `DB_ENGINE` is anything else.

---

## 7. Monitoring

| What | Where | Act when |
|---|---|---|
| Application up | `GET /up` (HTTP 200); add it to an external uptime monitor every 5 minutes | not 200 |
| Errors | `storage/logs/laravel.log` (daily rotation recommended: `LOG_CHANNEL=daily`; `LOG_DAILY_DAYS` defaults to 14) | any `ERROR` or `CRITICAL` |
| Queue and failed jobs | *Platform → Monitoring → Jobs / Failed jobs* | failed jobs present: read the exception; *Retry* only jobs that are safe to repeat |
| Scheduler | *Platform → Monitoring* (system health); `sys_scheduled_task_runs` | no run for a day, `failed`, or `interrupted` |
| Notifications | *Notifications → Delivery logs*; messages `failed` with "delivery unknown" | contact the provider before resending manually |
| Provider integrations | *Platform → Monitoring → Integrations* | errors or a suspended integration |
| Security | *Audit → Security events*; sign-in throttling (429) and two-factor locks in the log | repeated failures for one account or address |
| Money integrity | `php artisan v1:control-totals --json=…` weekly and at period end | a sub-ledger and GL difference, or unposted journals at period end |
| Disk and backups | cPanel *Disk Usage*; newest `storage/app/private/backups/*/MANIFEST` | backup older than 1 day, disk above 80 % |
| Dependencies | `composer audit` on the build machine before each release | any advisory |

---

## 8. Reconciliation operations and training

This section is training material for preparers, checkers, branch managers and accountants. The screens enforce every rule below on the server. The procedures are specified in [`V1_PAYMENTS_LEDGER_RECONCILIATION.md`](V1_PAYMENTS_LEDGER_RECONCILIATION.md) §3–§4. They are proven by `ProviderReconciliationTest` and `BankReconciliationTest`, and in the browser (17/17, repeated in Phase 9).

### 8.1 Roles (defaults; owners can change grants)

| Step | Provider reconciliation (*Payments → Payment Reconciliation*) | Bank reconciliation (*Cash & Banking → Bank Reconciliation*) |
|---|---|---|
| Prepare, import, match, recompute | Accountant or Branch Manager with `payments.reconciliations.create` | Accountant with `accounting.bank_reconciliations.create` |
| Investigate | holder of `…investigate` in the branch | holder of `…investigate` in the branch |
| Return, approve | **another** person with `…approve` in the reconciliation's branch (Branch Manager) | **another** person with `…approve` (Branch Manager / Accountant) |
| Export | holder of `…export`; approved or superseded only | holder of `…export`; approved or superseded only |

The preparer, the submitter and the approver must be different people. The server refuses self-approval.

### 8.2 Provider reconciliation, step by step

1. **Prepare:** provider account, branch (or institution-wide), currency, direction, settlement window in the statement's time zone, cut-off grace (minutes), source evidence name.
2. **Import the provider statement** (CSV upload or paste):

   ```
   reference,transaction_time,type,direction,currency,gross_amount,fee_amount,net_amount[,external_id]
   ```

   - the same file twice is refused;
   - an overlapping window is refused: supersede the existing window instead.
3. **Read the result.** Each statement line and each internal payment gets a status. `matched` needs no action; everything else is an **exception**:

   | Exception | What it usually means | What to do |
   |---|---|---|
   | `statement_only` | the provider took money we have no payment for | find the payment (wrong reference?) and **rematch** with a reason; or investigate with the provider |
   | `internal_only` | we completed a payment the provider did not report | if it falls inside the cut-off grace, mark **timing** (once): it is carried to the next window; otherwise investigate |
   | `amount_mismatch`, `currency_mismatch`, `direction_mismatch`, `date_mismatch`, `type_mismatch` | one attribute disagrees | correct the payment through its own workflow, or ask the provider for a corrected statement and **supersede** |
   | `reversal_unrecorded` | the provider reversed a payment that is still completed here | reverse the payment through its maker/checker workflow |
   | `duplicate_in_import`, `duplicate_across_imports`, `ambiguous_reference` | the same reference appears more than once | investigate; never delete lines, rematch to the right payment |
   | `fee` | provider fee line | **Draft fee journal** (`payment.provider_fee`); the line clears when that journal is **posted** for exactly the fee total |
   | `out_of_scope` | payment belongs to another branch | prepare the reconciliation at the right scope |

4. **Recompute** after every correction. There is **no "edit status" and no balancing plug**: an exception disappears only when the facts match.
5. **Submit.** This is refused while any exception exists or `unexplained ≠ 0`.
6. **Checker:**
   - opens the submitted reconciliation and reviews the totals (gross, fees and net are separate) and the exception history;
   - then **approves**, or **returns** it with a reason.

   Approval recomputes the reconciliation and is refused if the evidence changed since submission. A screen left open while someone else acted gets HTTP 409: reload it.
7. **Export.** The approved CSV is signed (`content_sha256` and an `hmac_sha256` line). File it as the period's evidence. Do not edit it: the signature then no longer verifies.

### 8.3 Bank reconciliation, step by step

1. **Prepare:**
   - choose the bank account, which fixes the branch, currency and GL account;
   - enter the period, the statement opening and closing balances, and the source evidence;
   - import the statement lines: `date,description,reference,debit,credit[,type]`. On a bank statement, debit decreases the balance.

   These checks run at import:
   - opening + credits − debits = closing, exactly;
   - every line date is inside the period;
   - the period is inside a fiscal period;
   - **opening continuity**: this period starts the day after the previous approved period ended, and its opening balance equals that period's closing.
2. **Match.** Automatic matching uses the reference first, then a single candidate with the same amount and side within 7 days. A manual match needs a note and must have the same amount and side.
3. **Exceptions:**

   | Exception | Action |
   |---|---|
   | `unrecorded_fee` / `unrecorded_interest` | **Draft adjustment** (`bank.fee` or `bank.interest`); it clears only after the journal is posted through the journal workflow |
   | `statement_only` | find and post the missing transaction through its workflow, or investigate with the bank |
   | `ambiguous` | match manually with a note |
   | timing item older than 180 days | investigate: an uncleared cheque or deposit that old needs a decision, not a carry |

4. **Read the difference:**

   ```
   adjusted bank = statement closing + deposits in transit − outstanding payments
   adjusted book = book closing − unrecorded fees + unrecorded interest
   difference    = adjusted bank − adjusted book
   ```

   The difference must be 0.0000 and there must be no exception before you submit.
5. Submit, then independent approval and export, as in §8.2 steps 5–7.

### 8.4 Period cut-off (month end)

Do these in order for each institution:

1. Stop back-dated entry. Cashiers and officers finish the day's postings; every settlement for the period is confirmed or cancelled.
2. Every journal dated in the period is **posted** or **rejected**. *General Ledger → Journal Entries*, filtered to the period, must show none in draft or pending approval. The system refuses to close a period that still has unposted journals.
3. **Provider reconciliations:**
   - every settlement window up to the period end is approved;
   - internal-only payments inside the grace period are marked timing; they carry forward;
   - provider fee journals are posted.
4. **Bank reconciliations:**
   - each bank account has an approved reconciliation whose period ends on the period end, with difference 0;
   - deposits in transit and outstanding payments are listed on it;
   - bank fee and interest journals are posted.
5. Run `php artisan v1:control-totals --as-of=<period end> --json=…`. The loan and savings sub-ledgers must agree with their GL accounts per branch and currency. Keep the output.
6. Export and file the signed reconciliation CSVs, the trial balance and the period reports. Reports are under *Reports*, one currency per figure.
7. Platform staff holding `platform.tenant_accounting.close_periods` (Platform Super Administrator or Platform Administrator, D‑5) close the fiscal period: *Platform → Institutions → <institution> → Accounting Operations → Fiscal → Periods → Close period*.

   Closing:
   - is refused while unposted journals exist;
   - is recorded with the user and the time;
   - cannot be undone from the screen;
   - makes the journal service refuse any posting dated inside the closed period.

The system does **not** check steps 3–4 before closing. Decision D‑46 (decided, Phase 9B): they stay a checklist that the person closing the period confirms; they are not enforced in code.

### 8.5 Next-period carry-forward

Nothing is copied by hand. The next reconciliation reads the previous **approved** one:

| Item | How it carries |
|---|---|
| Bank opening balance | the next bank reconciliation must start the day after the last approved one, with an opening equal to its statement closing, or the import is refused |
| Deposits in transit, outstanding payments | brought into the next bank reconciliation as carried book items; each clears exactly once when the statement shows it |
| Provider timing items | internal-only payments marked timing are carried into the next window once (`matched_carried` when they arrive, `carried_unsettled` if they still have not) |
| Corrections to an approved period | never edited. **Supersede** creates version n+1. The approved version stays in force until the successor is approved, and clearances move to it. A later approved bank period blocks superseding an earlier one |

### 8.6 Exception handling rules (for everyone)

- Never "make it balance": no plugs, no status edits, no deleting statement lines. The server prevents all three.
- Every action on an exception needs a note or reason. The history shows who did what and when (`reconciliation_events`, `audit_logs`).
- A refused submit or approve is the system doing its job: read the message, fix the underlying record, recompute.
- If the provider or bank statement itself is wrong, obtain a corrected statement and supersede. Keep the original as evidence.
- Escalate to the Branch Manager any exception older than 5 working days, and any difference at the period end.

### 8.7 Training exercise (staging copy)

Use the disposable staging dataset. Never use production.

1. Build it:

   ```bash
   V1_UI_STAGING=1 vendor/bin/pest -c phpunit.mariadb.xml --filter=UiStagingDatasetTest
   ```

   This needs the development tree, not the release archive.
2. Serve it locally with `APP_URL` set.
3. As a preparer, reproduce the provider fixture: receipts 100 and 50, statement only 100 → one `internal_only` exception.
4. Mark the 50 as timing if it falls inside the grace period, or investigate it.
5. Submit, have a second user approve, then export.
6. Repeat with the bank fixture: cheque CHQ‑100 outstanding, deposit DEP‑200 cleared, a bank fee drafted and posted.

The expected values are in `V1_PAYMENTS_LEDGER_RECONCILIATION.md` §6.

### 8.8 Pre-V1 journals and balances (decision D‑44, with D‑7 and D‑33)

Institutions carried over from before V1 can hold journals with a pre-V1 status (`active`) and loan or savings balances that no V1 journal backs (production tenants 1–3). V1 never posts, edits or deletes those rows: pre-V1 journals stay outside every total, and unbacked savings accounts refuse deposits, withdrawals, holds and interest. A balance is brought in only by an opening journal that one person drafts and another posts.

1. **List** (read-only):

   ```bash
   php artisan v1:legacy-ledger --tenant=1 --json=storage/app/private/legacy-1.json
   ```

   It shows the GL mappings, each pre-V1 journal (with a note when it is not a postable double entry), each open loan whose principal is not on the GL, and each savings account whose stored balance is not backed by V1 transactions. Interest outstanding on pre-V1 loans is shown but not booked (decision D‑24: interest is income when received).
2. **The institution confirms the balances** (statement, ledger card, auditor sign-off). Record the reference (e.g. a board minute).
3. **Configure the mappings** on *Platform › Institutions › <institution> › Accounting operations › GL mappings* (needs `platform.tenant_accounting.manage`):

   | Event | Debit | Credit |
   |---|---|---|
   | `loan.disbursement` | loan portfolio (control) | cash/channel, as for new loans |
   | `savings.deposit` | cash/channel | client savings (control) |
   | `legacy.opening.loan` | the **same** loan portfolio account | the opening-balance account chosen by the institution (e.g. equity *Opening balances (pre-V1)*) |
   | `legacy.opening.savings` | the opening-balance account | the **same** client savings account |

   Drafting is refused when an opening mapping does not land on the control account, so the control totals agree after posting.
4. **Draft** the opening journals as a named accountant (holding `accounting.journals.create` and access to the branch); the posting date must be in an open fiscal period:

   ```bash
   php artisan v1:legacy-ledger --tenant=1 --prepare --maker=accountant@inst.example --date=2026-12-31 --reference="Board minute 12/2026"
   ```

   Add `--loan=ID` or `--savings=ID` (repeatable) to limit it. One draft is created per account (`OPEN-…`), tagged with the client and loan; running it again creates nothing new.
5. **Review and post** in *General Ledger → Journal Entries*: the maker submits each draft to a different accountant, who checks the amount against the confirmed balance and posts it (or rejects it with a reason).
6. When a savings opening journal is posted, one `opening_balance` transaction for the reviewed amount is added to the account; from then on its balance is backed and the account can be used. If the stored balance changed after drafting, nothing is added and an audit entry `savings.journal_follow_up.pending` explains why; resolve it and run step 4 again (it applies the follow-up without drafting twice).
7. Run `php artisan v1:control-totals --tenant=1`: the savings and loan portfolio lines show `agrees`; the pre-V1 journals stay listed under *journals not posted*.

A wrong opening balance is corrected by **reversing** its journal in Accounting (reason required, second user posts). The savings account then returns to its pre-V1, blocked state with the stored balance unchanged, and a new opening journal can be drafted. Pre-V1 loans have no repayment schedule; the opening journal puts their principal on the GL, but servicing them (repayments, overdue) needs a schedule that the institution enters; nothing is generated automatically.

---

## 9. Incident recovery

| Incident | Immediate action | Recovery |
|---|---|---|
| Site down / HTTP 500 everywhere | `php artisan down`; read `storage/logs/laravel.log` | fix the configuration (`.env`, PHP version, extensions, permissions on `storage` and `bootstrap/cache`); `php artisan optimize:clear && php artisan optimize`; `php artisan up` |
| Bad deployment | `php artisan down` | rollback (§10) |
| Migration stopped part-way | stay in maintenance | re-run `php artisan migrate --force` (resumable). If it fails again, restore the pre-upgrade backup (§5) and the old code (§10) |
| Database corruption or wrong bulk change | `php artisan down`; take a backup of the damaged state for analysis | restore the last good backup with `restore.sh … --replace`. Transactions entered after that backup must be re-entered from source documents; list them from the damaged copy |
| Lost `APP_KEY` | none | restore `.env` from the vault. Without it, two-factor secrets and encrypted provider credentials are lost: reset two-factor for the affected users (ADMIN_SETUP) and re-enter the credentials |
| Suspected account compromise | suspend the user (*Users* or *Platform → Users*); reset the password; reset two-factor | review *Audit → Security events* and `audit_logs` for the account; reverse wrong financial actions through their maker/checker workflows (never by editing rows) |
| Provider outage / duplicate callbacks | nothing to do in the database: callbacks are idempotent (a replay answers `duplicate`), and late or conflicting events put the settlement in `exception` (before confirmation) or `disputed` (after it, which blocks posting) | after confirming with the provider, an independent user with `payments.settlements.confirm` resolves it with a note on the settlement register (`/payments/settlements`) |
| Queue stuck | *Platform → Monitoring → Jobs*; check that the cron entry runs | fix the cron entry; retry safe failed jobs |

After any incident:
- record what happened, the time window, the affected institutions and the actions taken;
- run `v1:control-totals`, and compare it with the last good output.

---

## 10. Rollback

**Code only** (no migration in the release, or migrations are compatible):

```bash
php artisan down
mv APP APP.bad && mv APP.old APP            # the previous release directory kept in §3 step 5
php artisan optimize:clear && php artisan optimize && php artisan queue:restart && php artisan up
```

**Code and database** (the release ran migrations): restore the pre-upgrade backup taken in §3 step 2, then put the old code back:

```bash
php artisan down
tools/v1/restore.sh storage/app/private/backups/<pre-upgrade stamp> <live_db> --replace
mv APP APP.bad && mv APP.old APP
php artisan optimize:clear && php artisan up
```

**Notes:**
- Transactions entered between the upgrade and the rollback are lost from the database and must be re-entered. That is why the upgrade runs in a maintenance window, and why the smoke test in §3 step 9 comes before reopening.
- `migrate:rollback` is **not** a supported rollback for the V1 upgrade. The compatibility migration is intentionally irreversible: its `down()` does nothing, so the database would stay converted while the migration record disappears. Use the backup.
- The Phase 4 and Phase 7 migrations were rehearsed with `migrate:rollback --step=1` and re-migrate on a copy ([`V1_DATABASE_UPGRADE.md`](V1_DATABASE_UPGRADE.md)). That is evidence that their `down()` is safe on an empty upgrade, not a production rollback method.

---

## 11. Frontend assets

There is **no build step on the server and no Node.js requirement**:
- the interface uses the Tabler distribution under `public/assets/tabler/dist`;
- two small files, `public/assets/msp/msp.css` and `msp.js`;
- the generated icon set `public/assets/msp/icons.css`.

`App\Support\Ui\Asset::url()` adds the file time as a version, so a deployed change is fetched at once.

| Task | Command |
|---|---|
| A view gains or loses a `ti ti-<name>` icon | `php tools/v1/ui/build_icons.php`, then commit `public/assets/msp/icons.css` (`ReleaseHandoverTest` fails if it is stale) |
| Change styles or behaviour | edit `public/assets/msp/msp.css` / `msp.js` directly (plain CSS/JS, no bundler) |
| Measure page weight | `node tools/v1/ui/capture.mjs <base-url> <out-dir> <label>` on the staging dataset (needs Node.js and Playwright on the developer machine only) |

`package.json` and `vite.config.js` are the Laravel scaffold and are **not used** by any page: no view calls `@vite`. `npm run build` is not part of a release.

---

## 12. What was rehearsed (Phase 9)

See [`V1_RELEASE_HANDOVER.md`](V1_RELEASE_HANDOVER.md) §6 for the outputs. In short:

| Procedure | Rehearsal |
|---|---|
| Clean install | `v1:install` on an empty database, from the built release archive |
| Upgrade | on a restored backup of the upgraded production copy and on `msp_upgrade`, with interruptions, from the release archive |
| Backup and restore | as §5 |
| Queue worker | as §4 |
| Browser acceptance | on the staging dataset served from the release candidate |

None of these ran on a real cPanel account. The cPanel screen names follow cPanel's standard interface. The commands are the same ones that were rehearsed.
