# Administrator Setup and Support Operations

## Roles and scope

- **Platform administrator**: controls platform-wide users, institution provisioning, support contacts, subscription operations and system health according to the platform's existing permission system.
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

- First platform administrator on an empty install: `php artisan v1:platform-admin admin@example.org --name="Name"` (password prompted, never passed on the command line). A second one needs `--additional`.
- `php artisan db:seed` loads reference data, the permission catalogue and default institution roles only. Development sample data requires `MF_SEED_DEVELOPMENT_DATA=true` in a local or testing environment.
- Self-registration: `MF_SELF_REGISTRATION=pending` (default; platform approval required), `active`, or `disabled`.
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

