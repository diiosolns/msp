# Administrator Setup and Support Operations

## Roles and scope

- **Platform administrator**: controls platform-wide users, institution provisioning, support contacts, subscription operations and system health according to the platform roles they hold (decision D‑5).
- **Institution owner**: manages the institution and its branches, assigned users and institution-wide reports, subject to configured approval and monetary controls.
- **Branch manager**: operates within the branches granted by the institution.
- **Loan officer, cashier, accountant and other users**: access only the workflows and branches authorized for their account.

This help module does not alter any roles or permissions. For exact access rights, open **My Profile**; the existing authorization middleware/services remain authoritative.

## Content maintenance

All articles are defined in `config/microfinance_docs.php`. Each entry has a unique `slug`, `title`, `category`, `subtitle`, `intro`, `audience`, and `sections` containing `heading` and `steps`. Edit these values as procedures change, then clear configuration cache.

## Support contact management

The support directory reads active platform administrators from `sys_users` using `is_platform_admin=1` and, where available, `status=active`. Administrators can be filtered with `MSP_SUPPORT_ADMIN_USER_IDS`. The `phone` column is not displayed unless expressly enabled. A dedicated mailbox and WhatsApp Business number are recommended over publishing individual staff contacts.

## Support email flow

1. Signed-in user opens `/help/support`.
2. User selects category, subject and message.
3. Laravel validates the form and rate limits requests.
4. The controller identifies the server-configured support recipient and sends via Laravel Mail.
5. On successful handoff to the mail transport, the user sees a confirmation. On failure, the form shows an error without exposing transport credentials.

No messages are persisted as tickets. If ticketing is required later, add a `support_tickets` table with tenant scoping, assignment, audit history, status and attachment policies.

## Deployment checks

- Check that `routes/help.php` is registered once.
- Check `/help/support` works for a platform admin, tenant owner and branch user.
- Verify no administrator private phone numbers appear unless explicitly enabled.
- Test mail to a real shared inbox; verify SPF/DKIM/DMARC for your sender domain.
- Test WhatsApp deep link and destination.
- Check throttle behavior, CSRF and required field validation.
- Confirm printed guides have no sensitive live data.

## V1 access bootstrap (Phase 3)

- First platform administrator on an empty install: use `php artisan v1:install` (§ *Installation and handover* below), which runs the migrations, the reference seeders and `v1:platform-admin`. `php artisan v1:platform-admin admin@example.org --name="Name"` on its own still works. The password is prompted, or read from `--password-file` (mode 0600 or stricter) or `--password-stdin`; it is never passed on the command line. A second administrator needs `--additional`.
- `php artisan db:seed` loads reference data, the permission catalogue and default institution roles only. Development sample data requires `MF_SEED_DEVELOPMENT_DATA=true` in a local or testing environment.
- Self-registration: `MF_SELF_REGISTRATION=pending` (default; the institution stays `pending` until platform staff holding `platform.tenants.change_status` set it `active`) or `disabled` (decision D‑4; there is no value that skips the approval).
- Platform roles (decision D‑5): the `is_platform_admin` flag only admits a login to the platform area; each page needs a platform role (Platform Super Administrator, Platform Administrator, Platform Billing Manager, Platform Support Agent, Platform Security Auditor). `v1:install` gives the first owner the Super Administrator role. Assign others on *Platform › Users › user › Platform roles* or with `php artisan v1:platform-role <email> --role="Platform Support Agent"`. **After an upgrade, run `php artisan v1:platform-role <owner email> --role="Platform Super Administrator"` once**, otherwise every platform page answers 403.
- Owners are bound by explicit denies (`MF_OWNER_BOUND_BY_DENIES=true`). API rate: `MF_API_RATE_PER_MINUTE` (60).
- Rules and the persona matrix: `docs/V1_ACCESS.md`.

## Clients, KYC and loan decisions (Phase 4)

Before an institution lends, its administrator should configure the following (details in [`V1_CLIENTS_KYC_LENDING.md`](V1_CLIENTS_KYC_LENDING.md)):

1. **Settings → KYC requirements.** List the documents a client needs, using the exact names staff will type (for example `NIDA`). Remove factory rows such as "Document Type 1".
2. **Loan products → fees.** Each fee must use method `fixed` or `percentage` and one of the charge events `application`, `approval`, `disbursement`, `repayment` or `closure`. Otherwise the product is refused.
3. **Settings → Approval limits** (`/settings/approval-limits`): transaction type exactly `loan_approval`, in the product currency. Grant them to the approver roles or users. Without a limit, a user can return or reject but not approve.
4. **Settings.** Set `loans.approval_levels`, `loans.require_appraisal`, `kyc.owner_override` and `kyc.legacy_verified_eligible`. Empty values use the `MF_LOAN_*` / `MF_KYC_*` installation defaults.
5. **Migrations.** Run `php artisan migrate --force` to apply `2026_12_13_000001_client_group_membership_periods`. It changes an index only; no rows are touched.

## Interface assets and deployment (Phase 7B)

Details, measurements and the asset inventory are in [`V1_INTERFACE.md`](V1_INTERFACE.md).

- There is no front-end build. All styles and scripts are static files under `public/assets/`. Upload the changed files, including `public/assets/msp/` and `public/.htaccess`, then run `php artisan view:clear` and `php artisan view:cache`.
- When the domain's document root is not `public/`, copy `public/assets/msp/` and the `.htaccess` compression and expiry rules to the folder that is served.
- Asset URLs carry `?v=<modification time>`, so browsers fetch a new copy after each upload; no manual cache clearing is needed.
- `.htaccess` turns on compression (`mod_deflate`) and browser caching of CSS/JS (7 days) and images/fonts (30 days) when the host provides those modules. HTML is never cached.
- Chart and select libraries load only on the pages that use them. A page that needs a library includes `partials/assets/charts` or `partials/assets/tom-select` and pushes its initialiser with `@push('scripts')`.
- To check a deployment: sign in, open a reconciliation, and confirm in the browser's network panel about 8 requests and no 404s.
- Browser acceptance against a disposable staging copy: `tools/v1/ui/acceptance.mjs`. It refuses databases whose name does not end in `_test`. Never run it against live data: it creates and decides refund requests.


## Scheduler, workers and callbacks (Phase 8)

Evidence and the acceptance record are in [`V1_RELEASE_ACCEPTANCE.md`](V1_RELEASE_ACCEPTANCE.md).

**Host cron (one line, as the web user).** cPanel's shortest interval is 5 minutes, and every task below fires on a minute divisible by 5, so this is enough:

```
*/5 * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

The schedule is in `routes/console.php`. Every entry is `withoutOverlapping`, so a slow run is never started twice.

| Task | When | What it does |
|---|---|---|
| `communications:dispatch --limit=500` | every 5 minutes | sends queued email/SMS (up to 500 a run) |
| `loans:refresh-overdue` | daily `MF_SCHEDULE_OVERDUE_AT` (01:10) | days past due and delinquency |
| `loans:assess-penalties` | daily `MF_SCHEDULE_PENALTIES_AT` (01:40) | the product's penalty rule |
| `savings:accrue-interest` | daily `MF_SCHEDULE_ACCRUAL_AT` (02:10) | accrual through yesterday |

Times are in the application time zone. A time that is not on a 5-minute boundary is floored to one (01:12 runs at 01:10), because a `*/5` cron would never reach it.

**Every active institution, system identity (decision D‑41, Phase 9C).** The three daily tasks run for every institution whose status is `active`; there is no opt-in setting any more (the former `scheduler.*` institution settings are ignored). They run as the built-in login **System (scheduled tasks)** (`system.scheduler@msp.invalid`, status `system`), created by migration `2026_12_20_000001_v1_system_identity`. That identity:
- holds no membership, role or password that can be used, so it cannot sign in;
- receives, only while a task runs, the one permission the task needs (`loans.collections.manage`, `loans.penalties.assess` or `savings.interest.post`) in that one institution, across all its branches;
- cannot be edited or deleted from the screens or the models;
- appears as the actor in the audit trail and as `run_as_user_id` in `sys_scheduled_task_runs`.

Each run is recorded in `sys_scheduled_task_runs`, with one of these outcomes:
- `completed`, with a summary;
- `skipped`, with the reason: the institution is not active (pending, suspended…);
- `failed`, including a refusal (`Refused (HTTP 403): …`);
- `interrupted`, for a run that a killed process left `running`.

**Queue worker.** Queued jobs use the `database` connection. Run one worker under a process supervisor, for example:

```
php artisan queue:work database --tries=1 --max-time=3600
```

Failed jobs are stored in `sys_failed_jobs` (`QUEUE_FAILED_TABLE`). They appear under **Platform → Monitoring → Failed jobs**, where *Retry* requeues a job once and *Forget* removes it. Retry only jobs that are safe to repeat.

**Notification delivery** (`config/communications.php`, `config/scheduler.php`):

| Setting | Default | Meaning |
|---|---|---|
| `MF_NOTIFY_MAX_ATTEMPTS` | 3 | attempts on a provider 5xx or a refused connection, with 5/15/60-minute backoff |
| `MF_NOTIFY_STALE_MINUTES` | 15 | a message `processing` longer than this is failed as "delivery is unknown" and is not resent, because it may have been delivered |

- A rejection (4xx) and a timeout fail at once. A timeout, like an interrupted send, is marked "Delivery is unknown" and its delivery log has `outcome: unknown`.
- Decision D‑43 (Phase 9C): this automatic policy is confirmed. Staff with `notifications.retry` may resend a message whose delivery is unknown from the message page, only after ticking that they checked the provider log and giving a reason (10–500 characters). The resend is audited as `communications.message.resent_unknown` with the reason; a failure the provider refused is retried as before (`communications.message.retried`).
- Messages of a suspended institution stay queued.

**SMS delivery reports.** Give the provider this URL:

```
POST https://<central domain>/api/v1/communications/webhooks/sms
```

- Set `SMS_WEBHOOK_SECRET`. The provider signs the raw body as `X-Communications-Signature: <hex HMAC-SHA256 of the body with the secret>`.
- Unsigned or mis-signed calls get 401.
- Without a secret the endpoint answers 503.
- Payment provider callbacks are unchanged (Phase 5).

**Plan quotas (decision D‑40, Phase 9C).** `MF_QUOTA_ENFORCEMENT`:
- `block` (default): adding a branch, client or active staff member, or reactivating a staff member, beyond the subscription plan's limit is refused with a message. A limit of 0 or empty means unlimited. Existing excess is grandfathered: records already above the limit (created before enforcement or kept after a downgrade) are never removed, deactivated or refused for edits; the usage page shows them as "kept (grandfathered)". Additions are serialised per institution, so two requests cannot both take the last place;
- `report`: the pre-V1 behaviour, limits shown on the platform usage page only.

**Control totals.** `php artisan v1:control-totals [--tenant=ID] [--as-of=YYYY-MM-DD] [--json=file]` is read-only. It compares, per institution, branch and currency:
- loan principal with the GL account mapped to `loan.disbursement`;
- savings ledger balances with the GL account mapped to `savings.deposit`;
- the posted trial balance.

It also lists journals that are not posted. Run it before and after an upgrade and keep both outputs.

**Upgrade check.** `tools/v1/upgrade_rehearsal.sh <copy-of-production>` runs the upgrade twice with interruptions and restores the copy. It then runs `tools/v1/original_columns_check.sh`, which fails if any original column of any original row changed. Run it only on a disposable copy.

**Staging browser acceptance.** These scripts need `APP_URL` set to the served address, so that the host is the central domain:
- `tools/v1/ui/reconciliation_acceptance.mjs`
- `tools/v1/ui/acceptance.mjs`
- `tools/v1/ui/phase8_acceptance.mjs`

Each refuses a database whose name does not end in `_test`. Rebuild the staging copy before each, because they approve records.

## Photos, logos and branding (Phase 9D)

- Profile photos and institution logos are stored in `storage/app/private` (`avatars/`, `tenant-logos/`) and served by the application at `/media/avatars/{user}` and `/media/logos/{institution}` to signed-in members of the institution and platform staff only. They no longer depend on `php artisan storage:link` or `APP_URL`. Logos uploaded before Phase 9D stay in `storage/app/public` and are still served; the next upload replaces them. `tools/v1/backup.sh` already includes both folders.
- Decision D‑39: institution branding (accent colour, font, grey tone, corner radius) is stored in `tenant_settings` as `branding.*` and changed only from the *Institution branding* panel by users with `tenant.settings.update` (audited as `tenant.branding.updated`).

## Security, data hygiene and dependencies (Phase 9)

Evidence is in [`V1_RELEASE_ACCEPTANCE.md`](V1_RELEASE_ACCEPTANCE.md#9-phase-9-defect-register-closure).

**Two-factor sign-in (V1‑D10).**
- Migration `2026_12_18_000001_v1_two_factor_authentication` adds four nullable columns to `sys_users`. It is additive; existing logins are unaffected until each user turns it on from *Profile → Two-factor sign-in*.
- The secret and the hashed recovery codes are encrypted with `APP_KEY`. Rotating `APP_KEY` without re-encrypting makes every enrolled user unable to pass the second step. Keep `APP_KEY` with the database backup.
- Nothing forces two-factor for any role (decision D‑45). If a user loses both the app and the recovery codes, the operator resets it after verifying the person, on the production database:
  ```
  UPDATE sys_users SET two_factor_secret = NULL, two_factor_recovery_codes = NULL,
         two_factor_confirmed_at = NULL, two_factor_last_used_step = NULL WHERE id = <user id>;
  ```
  Record the reset in the institution's change log; the user sets it up again on the next sign-in.
- The second step allows 5 wrong codes per login per minute and 10 attempts per IP per minute (`throttle:two-factor`).

**Rate limits (V1‑D97).** Each numeric `throttle:N,M` now has its own counter, keyed by the route name, so sign-in, password reset and each tenant action count separately. Limits per route are unchanged.

**Sign-in limit (decision D‑42, Phase 9C).** The sign-in form uses the named limiter `throttle:login`: 5 attempts a minute per email **and** address (so staff of one branch behind a shared address no longer block each other), plus a ceiling per address, `MF_LOGIN_PER_IP_PER_MINUTE` (default 60), that stops one address trying many emails. The per-email lockout after 5 wrong passwords is unchanged.

**Record-tenant check (V1‑D96).** Tenant and API routes run `tenant.records` (`App\Http\Middleware\EnsureTenantRecord`) after `tenant`. It answers 404 before any validation when a record id in the URL is malformed, unknown, or another institution's. The parameter → table map is `config/record_parameters.php`; add an entry when a new tenant route takes a record id (the route sweep fails otherwise).

**Configuration residue (V1‑D24, V1‑D47, decision D‑7).** On a copy first, then on production only after review and a backup:

```
php artisan v1:seed-residue --json=storage/app/private/v1-upgrade/residue.json
php artisan v1:seed-residue --apply
```

- Without `--apply` nothing changes.
- `--apply` only switches off configuration rows that match every factory signature (no timestamps, generated codes/names): on the production data that is tenant 1's fee `LOAN_P-0001` (`cash` / `Charge Event 1`, `active` → 0) and KYC requirement "Document Type 1" (`is_required` → 0). Nothing is deleted or renamed.
- Each change is an `audit_logs` row (`v1.seed_residue.deactivated`, before/after values). `php artisan v1:seed-residue --revert` restores every row still at the value the command set.
- `Effect n` grants, `Scope n` roles, `SYS_PE-*` permissions and the ids 1–3 financial rows with status `active` are listed only. The resolver already ignores the unknown effects; the financial rows wait for D‑44.

**Dependencies (V1‑D20, decision D‑3).** `maatwebsite/excel` was removed (unused; it brought the abandoned `phpoffice/phpexcel`). The lock was updated within the existing constraints (Laravel 13.46). Exports still use PhpSpreadsheet and dompdf directly. Run `composer audit` before every release.

## Installation and handover (Phase 9)

The procedures are in [`V1_OPERATIONS.md`](V1_OPERATIONS.md). Release contents and evidence are in [`V1_RELEASE_HANDOVER.md`](V1_RELEASE_HANDOVER.md).

| Task | Command / place |
|---|---|
| Check a server before installing | `php artisan v1:install --check` (changes nothing) |
| Fresh install and first platform owner | `php artisan v1:install --admin-email=… --admin-name=…` (password interactive, `--password-file`, or `--password-stdin`). There is no default password, and no institution, client or money row is created |
| Upgrade an existing installation | `V1_OPERATIONS.md` §3. `v1:install` refuses a database that already has institutions, clients, loans, savings, payments or journals |
| Backup | `tools/v1/backup.sh` (database dump, fingerprint, uploaded files, checksummed MANIFEST; `.env` excluded) |
| Restore | `tools/v1/restore.sh <backup> <existing empty db> [--replace] [--files]`. It verifies checksums and fails unless the restored fingerprint matches |
| Build the release archive | `tools/v1/build_release.sh <commit>` on a build machine with Composer. The archive excludes `.env`, logs, uploads, caches, dumps and development files |
| Regenerate the icon stylesheet after changing icons in views | `php tools/v1/ui/build_icons.php` |
| Cron (cPanel) | `schedule:run` every 5 minutes, and `queue:work database --stop-when-empty --max-time=50 --tries=1` every 5 minutes |

Set `APP_NAME` to the institution or product name. The header and mails show it, and the default is `Laravel`.

Development sample data is never loaded in production: `v1:install --check` fails when `MF_SEED_DEVELOPMENT_DATA=true`. The four duplicate `ComprehensiveDevelopmentSeeder_*` copies and the broken `PermissionCatalogSeeder` were removed (V1‑D101). `Development\ComprehensiveDevelopmentSeeder` remains for local and testing environments.

