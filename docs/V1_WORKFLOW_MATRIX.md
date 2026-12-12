# V1 Workflow Matrix — Phase 1 (Reproduce and map)

Status: **Phase 1 deliverable**. Baseline: release archive `msp.nizybit.pw.zip` imported as commit `7bf2a77` (sanitised: no `.env`, logs, debug captures, private client documents, report exports or session data). Database baseline: production MariaDB export dated 2026‑12‑10 (`nizyxhmy_msp`, server 11.4.13), restored only into disposable, masked local databases.

Machine-readable companions (generated; do not edit by hand):

| File | Content | Generator |
|---|---|---|
| `docs/v1/route_role_matrix.json` | Every route **registration** (including ones Laravel overwrites), resolved action, middleware, context, permission codes checked, tenant/branch handling, writes, response type, static role evaluation for the 13 seeded tenant roles, order captures | `php tools/v1/route_inventory.php` |
| `docs/v1/ROUTE_TABLE.md` | Human-readable rendering of the above per module, with observed HTTP status per probe user | `php tools/v1/render_matrix.php` |
| `docs/v1/runtime_probe.json` | Observed GET status for 7 real users of the sanitised dump (guest, platform admin, owner, branch manager, loan officer, collections officer) | `tools/v1/runtime_probe.php tools/v1/probe_users.json` |
| `docs/v1/runtime_probe_cross_tenant.json` | Same, with every route id taken from **another** tenant | `tools/v1/runtime_probe.php tools/v1/probe_cross_tenant.json` |
| `docs/v1/blade_forms.json` | All 285 Blade forms and 16 dangling `route()` references cross-checked against the route table | `php tools/v1/blade_forms.php` |

`tests/Feature/V1/RouteInventoryTest` fails if the committed matrix no longer matches the code.

---

## 1. Environment and reproduction

| Item | Result |
|---|---|
| PHP | `composer.lock` requires **PHP ≥ 8.4.1** (symfony 8.1, sebastian/* 8–9) although `composer.json` declared `^8.3`; installs fail on 8.3. Fixed: `composer.json` now declares `^8.4.1` (lock hash refreshed, no package versions changed). Reproduced on PHP 8.4.28. |
| Dependencies | `composer install` from lock: 160 packages, Laravel **13.35.0**. `composer audit`: **73 advisories in 11 packages** (laravel/framework 29 incl. 2 high; phpoffice/phpexcel 20 incl. 10 high, abandoned, pulled by `maatwebsite/excel ^1.1`; symfony/http-kernel and symfony/yaml 1 high each). Not upgraded in Phase 1 — see §8 decision D‑3. |
| Database | MariaDB **10.11.14** locally (production 11.4.13). Engine, lock and FK behaviour relevant here is identical; JSON/collation differences not exercised. |
| DB driver | Production `.env` uses `DB_CONNECTION=mysql` against MariaDB. Two migrations and five services test `DB::getDriverName() === 'mysql'`; with Laravel's `mariadb` driver `2026_11_22_000001_client_onboarding_kyc_workflow` **throws** and the engine safeguards in `AccessManagementService`, `NotificationAccess`, `BranchAssignmentService`, `AuditAccess`, `TenantManagementAccess` are silently skipped (V1‑D16). Reproduction uses `mysql`. |
| Empty install (`msp_empty`) | `migrate` (19 migrations) + `MicrofinanceBootstrapSeeder`: OK. 118 tables, all InnoDB, **249 foreign keys**, 231 permissions, 0 tenants, **no way to create the first platform administrator** other than SQL (V1‑D18). |
| Dump upgrade (`msp_upgrade`) | Restored and masked with `tools/v1/sanitise_dump.sh`. `migrate:status`: all 19 recorded as run; `migrate --pretend`: nothing to run. Schema drift vs. empty install in §6. |
| AGENTS.md / CLAUDE.md | Both contain only the Laravel Boost bootstrap. `laravel/boost` is already in `require-dev`; `boost:install` was **not** run because it rewrites both files (decision D‑6). |
| Audit / evidence files | No separate audit or evidence files were supplied beyond `docs/ROUTE_FIXES.md`, `docs/ROLE_SCOPING.md` and `tests/Feature/MANUAL_TEST_MATRIX.md`. Every item in `ROUTE_FIXES.md` was re-verified at runtime (§7). |

### Commands

```bash
composer install
cp .env.example .env   # DB_CONNECTION=mysql, DB_DATABASE=msp_empty, local credentials
php artisan key:generate
php artisan migrate --force
php artisan db:seed --class='Database\Seeders\MicrofinanceBootstrapSeeder' --force
tools/v1/sanitise_dump.sh /path/to/export.sql msp_upgrade -uroot
vendor/bin/pest                          # SQLite suite (MariaDB tests skip)
vendor/bin/pest -c phpunit.mariadb.xml   # same suites on disposable MariaDB msp_test
```

`sanitise_dump.sh` refuses any database name not matching `msp_*`, restores into a new database and masks: user/client/guarantor/contact names, emails, phones, DOB, national-ID hashes, addresses, employers, document/report paths, encrypted credentials and webhook secrets (encrypted with the production key, which is not used outside production), provider payloads, audit IPs/user agents, sessions, caches, tokens, queued jobs. Passwords are reset to a local development hash. Amounts, statuses, ids and tenant/branch keys are kept.

---

## 2. Entry points actually present

534 runtime routes from 596 registrations (62 registrations are silently replaced by later ones with the same verb + URI).

| Context | Runtime routes | Middleware | Tenant resolution | Who |
|---|---|---|---|---|
| Public marketing | 12 (`/`, about, features, solutions, pricing, testimonials, contact GET/POST, `/up`, sanctum csrf, `storage/{path}` GET/PUT) | `web` (+`throttle:5,60` on contact POST) | none | anyone |
| Guest auth | 9 (login, register, forgot/reset password, terms, privacy) | `web`, `guest`, `throttle:5,1` on POSTs | none | unauthenticated |
| Authenticated (any context) | 16 (profile, password, logout, locale, notifications read, help centre, 2FA/verify/confirm placeholders) | `web`, `auth` | none | any active session |
| Platform | 174 under `/platform/*` | `web`, `auth`, `platform.admin` | not required; `EnsurePlatformAdmin` → `sys_users.is_platform_admin`, then (since Phase 9B, D‑5) the route's `platform.*` code from a platform role | platform staff by role |
| Tenant workspace | 321 web + 2 API | `web`, `auth`, `tenant` (API: `api`, `auth:sanctum`, `tenant`, `throttle:api`) | `ResolveTenant`: verified custom domain → `{tenant}` route param (central host only) → `session.active_tenant_id` (dropped if no active membership) → single active membership (409 if several); then active membership + `tenant.status = active` required | institution members |
| Client-facing (borrower/saver self-service) | **none** | — | — | No client portal, client login or client API exists; clients appear only as records. |
| Provider callbacks | **none reachable**: `POST api/v1/communications/webhooks/sms` requires a Sanctum *user* token and tenant membership, and 500s (missing `api` limiter). No payment provider callback route exists; `PaymentWebhookService::ingestVerified()` has no caller. | | | |
| Console | `access:diagnose {tenantId} {userId} {--branch=}`, `communications:dispatch {--limit=50}`, `inspire` | | explicit args | operators |
| Scheduler / jobs / events / listeners / observers | **none defined**. `communications:dispatch`, overdue and penalty runs are never scheduled; there are no queued jobs, events or observers. | | | |

Authorisation layers in force (verified at runtime):

1. `ResolveTenant` (membership + tenant status) — effective; cross-tenant probes found **no** tenant record readable by id from another tenant (§5).
2. `TenantAccess::manage($code)` / `canManage()` and per-module wrappers (`SavingsAccess`, `PaymentsAccess`, `LoanCollectionsAccess`, `BankingAccess`, `JournalWorkflowAccess`, `ApprovalQueueService`, `AuditAccess`, `NotificationAccess`, `TenantManagementAccess`): `tenant_users.is_owner` → allow; else direct `sys_user_permissions` deny → allow → role grant via `sys_user_roles`/`sys_role_permissions` (tenant-matched). Branch restriction comes from `branch_user_assignments` (active rows) in `LoanAccountService::accessibleBranchIds()` and equivalents.
3. Laravel Gate/policies: **not active** — `AuthServiceProvider` is not in `bootstrap/providers.php`, so the 11 policies and `Gate::before` never run and `$user->can()` is false for every ability (V1‑D01). The platform sidebar relies on `can()`, so non-owner platform admins see no platform menu.

---

## 3. Role model

13 tenant role templates are seeded per institution from `config/microfinance_access.php` (Institution Owner, Institution Administrator, Branch Manager, Loan Officer, Credit Analyst, Credit Approver, Cashier, Savings Officer, Accountant, Collections Officer, Compliance Officer, Institution Auditor, Read Only); the dump additionally carries a legacy `tenant_admin` role per tenant. `tenant_users.is_owner` bypasses permission checks inside `TenantAccess`. Platform administrators were a flag, not a role (Phase 1); since Phase 9B (D‑5) the flag only admits a login to the platform area, and each platform page needs the `platform.*` code that one of the five platform roles grants (`PlatformPermissionResolver`, `config/platform_route_permissions.php`).

**Permission-code drift (V1‑D05, highest impact).** Controllers check 23 codes that are not in the catalogue the seeders install, and no role in either database grants them:

`loans.create`, `loans.update`, `savings.create`, `savings.update`, `savings.transact`, `savings.approve`, `savings.holds.manage`, `accounting.view`, `accounting.update`, `payments.update`, `payments.approve`, `communications.view`, `communications.manage`, `audit.manage`, `branches.assignments.view`, `branches.assignments.manage`, `dashboard.export`, `access.roles.view`, `access.roles.manage`, `access.permissions.view`, `access.grants.view`, `access.grants.manage`, `settings.approval-limits.view|manage` (the last seven exist as rows in production but are granted to no role).

207 route registrations check at least one of them. Where it is the only check, **only institution owners and owner-platform-admins can use the screen**. Observed with the real dump users (GET): Branch Manager 403 on 181 of 323 tenant GET routes, Loan Officer 190, Collections Officer 206; e.g. `loans/applications/create`, `loans/repayments/create`, `savings/deposits/create`, `accounting/journals` are 403 for every non-owner role, although the roles hold `loans.applications.create`, `loans.repayments.create`, `savings.deposits.create`, `accounting.journals.view`.

The full static role × route evaluation is in `docs/v1/ROUTE_TABLE.md` (`A`/`S`/`·` per role) and `route_role_matrix.json → routes[].roles`; observed outcomes are alongside.

---

## 4. Workflow traces

Each row: user action → route → tenant/branch resolution → permission actually checked → data written → downstream action → visible result. "Owner-only" means the check uses an uncatalogued code (§3). Write targets are from source tracing of the controller and the services it reaches (`writes` in the JSON lists literal `DB::table()` writes; Eloquent writes are listed here from reading the services).

### 4.1 Platform

| Action | Route | Check | Writes | Result / gap |
|---|---|---|---|---|
| Onboard institution | `POST platform/tenants` → `TenantController@store` → `PlatformTenantService` | `platform.admin` flag | `tenant_institutions`, `tenant_settings`, domains, owner membership | Redirect to tenant. Needs `platform.tenants.onboard` through a platform role (D‑5, enforced since Phase 9B). |
| Change tenant status | `PATCH platform/tenants/{tenant}/status` | flag | `tenant_institutions.status`, audit | Suspended tenant → members get 403 (`TenantAccessBaselineTest::test_suspended_institution_is_refused`). |
| Users / memberships / branches | `platform/users/*` | flag | `sys_users`, `tenant_users`, `branch_user_assignments` | Works (200). The tenant-side `users/{user}` 500s when `last_login_at` is null (Carbon `gt(null)`, V1‑D11). |
| Billing | `platform/invoices`, `platform/payments` (store, void, reverse) | flag | `sub_invoices`, `sub_payments` | Manual entry; no provider settlement. |
| Monitoring | failed jobs retry/forget, integrations status | flag | `sys_failed_jobs`, `tenant_integrations` | No queue workers or jobs exist to monitor. |
| Tenant accounting view | `platform/tenants/{tenant}/accounting(/operations)` | flag | none | Cross-tenant read by platform admins, intended. |

### 4.2 Registration and authentication

| Action | Route | Behaviour |
|---|---|---|
| Self-register institution | `POST /register` (`register.store`) | Creates a `pending` institution (`onboarding_status = pending_approval`), a `sys_users` owner and `tenant_users.is_owner = 1`; the institution is unusable until platform approval (V1‑D09 fixed; D‑4 decided in Phase 9B). |
| Log in | `POST /login` | `Auth::attempt`, session regenerate, redirect to platform or tenant dashboard. Throttled 5/min. |
| Forgot password | `GET /forgot-password` **500** (`verification.send` route missing); `POST /forgot-password` is routed to `LoginController@store` and therefore fails validation (needs a password) — **password reset cannot work** (V1‑D06). |
| 2FA / verify email / confirm password / reset password | `Route::view` placeholders; their forms post to `#`. `TwoFactorController` exists without routes (V1‑D10). |
| Profile / password | `PATCH /profile`, `PUT /profile/password` (throttled) | `sys_users`. |

### 4.3 Clients

| Action | Route | Check | Writes | Result |
|---|---|---|---|---|
| Register client | `POST clients` → `ClientService` | `clients.create` | `client_profiles`, addresses, contacts, employment, businesses, `audit_logs` | Branch must be accessible. |
| KYC review / verify | `clients/{client}/kyc/*` → `ClientKycWorkflowService` | `clients.kyc.view|verify` | `client_kyc_reviews`, `client_kyc_events`, profile `kyc_status` | `clients/kyc/create|edit` views reference `clients.kyc.store|update`, which do not exist (form cannot render/submit, V1‑D12). |
| Documents / collateral / guarantors / next of kin | `clients/documents|collaterals|guarantors|…` | `clients.documents.*` etc. | rows + private disk files | Files stored under `storage/app/private/...` per tenant. |
| Groups & members | `clients/groups/*` | `clients.groups.*` | `client_groups` | Member add/update/remove forms reference `clients.groups.members.*` routes that do not exist (V1‑D12). |
| Client statement | none routed | — | — | `Clients/ClientStatementController` and 9 other controllers (`Payments/ReconciliationController`, `Settings/SettingController`, `Branches/BranchReportController|BranchUserController|CashboxController`, `Loans/LoanDashboardController`, `Tenants/ConfigurationController|ProfileController|BrandingController`) are **not routed**. They use `ScopedRecords::tenantId()`, which reads a `tenant_id` request attribute that `ResolveTenant` never sets, so they would always 403 if routed (V1‑D13). **Phase 9:** these unrouted controllers and `ScopedRecords` were removed (V1‑D101); the client statement is part of the client and loan detail screens. |

### 4.4 Lending (core lifecycle)

| Step | Route (active handler) | Check actually applied | Writes | Downstream | Gap |
|---|---|---|---|---|---|
| Products | `loans/products` create/update | `loans.create` / `loans.update` | `loan_products`, fees | — | Owner-only (D05). |
| Application | `POST loans/applications` → `LoanApplicationService` | `loans.create` | `loan_applications`, documents, guarantors, collaterals, audit | draft | Owner-only (D05). |
| Submit | `POST loans/applications/{application}/submit` | `loans.update` | status → submitted, audit | approval queue | Owner-only. |
| Appraisal | `POST loans/appraisals` | `loans.update` | `loan_appraisals` | — | Owner-only. |
| Approval | `POST loans/applications/{application}/approval` → **`LoanApprovalController@store`** (the earlier `LoanApprovalRegisterController@decide` registration is shadowed, V1‑D04) | `loans.approve` + `ApprovalLimitResolver` amount limits + maker ≠ checker + branch | `loan_approvals`, application status, audit | approved | `loans.approve` is a legacy code granted to some roles; `loans.approvals.decide` (catalogue) is what `ApprovalQueueService` checks — the two paths disagree (V1‑D05). `loans/approvals/index.blade.php` guards its decide button with `Route::has('loans.approvals.decide')`; that name was overwritten, so the button is **silently hidden** and approvers cannot decide from the approvals register. |
| Disbursement | `POST loans/applications/{application}/disburse` → `LoanDisbursementService::initiate` → `approve` | `loans.update` | `loan_disbursements` (pending/approved), `loan_accounts` | **none**: `finalizeConfirmedSettlement()` (creates schedule, posts GL) has **no caller** and no provider callback exists | Loan never becomes active through the UI; no schedule, no journal (V1‑D14, decision D‑1). Disbursement views reference missing `loans.disbursements.store|create|approve`. |
| Repayment | `POST loans/repayments` → `LoanRepaymentService::createPending` | `loans.update` | `loan_repayments` (pending, idempotency key) | **none**: `postConfirmed()` (allocation, schedule update, GL link) has no caller | Repayments stay pending (D14). Reverse route → missing method (V1‑D02). |
| Reschedule | `POST loans/reschedules`, `…/{id}/decide` | `loans.update`, `loans.approve` | `loan_reschedules`, audit | — | `GET loans/reschedules/create` 500 (captured by `{reschedule}`, V1‑D03). |
| Collections / write-off / recovery | `loans/collections*`, `loans/write-offs*`, `loans/recoveries` | `LoanCollectionsAccess` (catalogue codes `loans.collections.*`, `loans.write_offs.*`) + `loans.update`/`loans.approve` on create/decide | cases, actions, write-offs (maker-checker on decide), audit | GL write-off posting not wired | Partially usable by Collections Officer (list 200, create 403). |
| Overdue / penalties | `LoanOverdueService`, `LoanPenaltyService` | — | `loan_penalties`, schedules | not scheduled | No runner (V1‑D15). |

**Phase 6 status.** The lifecycle above is connected end to end; see [`V1_LOAN_LIFECYCLE.md`](V1_LOAN_LIFECYCLE.md) §1:
- final approval opens the account, and an approved legacy application resumes through `loans.accounts.open`;
- the payout is settled net of upfront fees, and the loan activates with an initial schedule generated from the sanctioned terms;
- receipts are split into principal and income in the GL, and posted, reversed (maker/checker) and closed exactly once;
- overdue refresh, penalty assessment and waiver, rescheduling, write-off and recovery each have a route, permission and GL path where one applies.

Overdue and penalty runs are manual buttons; there is still no scheduler (V1‑D15).

### 4.5 Savings

Release behaviour:
- open account (`savings.create`, owner only) created the account `active` with no approval;
- deposit and withdrawal (`savings.transact`, owner only) → `SavingsTransactionService::initiate` (pending) → `approve` → `postConfirmed()`, which had **no caller**, so balances never moved through the UI;
- holds (`savings.holds.manage`, owner only) had no expiry;
- interest `recordCalculated()` / `postConfirmed()` had no caller and `postConfirmed` always threw.

**Phase 7** ([`V1_SAVINGS_LIFECYCLE.md`](V1_SAVINGS_LIFECYCLE.md)):
- opening needs a checker's approval and an opening deposit that activates the account;
- deposits and withdrawals post only from their own confirmed settlement and posted journal, atomically with balances and audit;
- available and withdrawable balances are derived from the ledger, unexpired holds, minimum balance, pending withdrawals and the withdrawal fee;
- holds can expire and are released by someone other than the placer;
- interest accrues daily (once per day), is capitalised through the accounting maker/checker, and can be reversed;
- closing happens exactly once;
- legacy unbacked balances are refused until reconciled.

### 4.6 Payments

Methods, refunds (create `payments.update`, decide `payments.approve`), reconciliations (create/approve) — all owner-only by D05. `PaymentTransactionService::initiate` creates pending transactions; `confirmFromProvider()` / `markFailedFromProvider()` have no caller; no inbound provider route. Webhook events table is view-only. Provider integration rows exist per tenant (`tenant_integrations`), credentials encrypted.

### 4.7 Accounting

Chart of accounts, mappings, expenses, categories, vendors, cashboxes: `accounting.view|update` (owner-only). Journals use `JournalWorkflowService` with a full maker-checker workflow (draft → submit → approve → post → reverse; adopt/reassign/reject), row locks, events and `acc_account_balances` on post — the most complete module. `accounting/*` resources and `accounting/journals/{journal}/reverse` are each registered 2–3 times (later wins; same controllers). Bank reconciliation show 500s for the platform admin (`BankingDateFilter::apply()` given a `HasMany`, V1‑D11).

### 4.8 Approvals, users, settings, reports, notifications, audit

| Area | Notes |
|---|---|
| Approvals queue | `/approvals/{id}` registered before `/approvals/mine|history|export`; `ApprovalQueueController@show` compensates by dispatching those literals itself (works, 200). Uses catalogue codes `approvals.*` with per-branch evaluation and amount limits. |
| Users & roles (tenant) | `users/role-assignments`, `users/direct-permissions` 500 (captured by `users/{user}`; `findMembership(int)` given a string, V1‑D03). Role/permission screens check `access.*` codes granted to nobody (owner-only). |
| Settings | approval limits owner-only (`settings.approval-limits.*` ungranted). |
| Reports | `report_exports` with expiry; download of expired export → 410 (correct). Platform-wide exports need `report_exports.tenant_id` NULL — allowed in production, **NOT NULL in a fresh install** (V1‑D17). |
| Notifications | templates/messages/delivery: `communications.*` (owner-only); dispatch only via unscheduled console command. |
| Audit | `audit.view` (catalogue) to view; export/security screens use `audit.manage` (owner-only). |
| Help centre | authenticated; support POST throttled 3/10 min. |

---

## 5. Runtime evidence summary

Probe on a disposable copy of the masked dump (`msp_probe`), GET only, in-process HTTP kernel:

| Probe user | 200 | 302 | 403 | 404 | 500 | skipped (no id) |
|---|---|---|---|---|---|---|
| Guest | 12 | 302 | – | 2 | 1 (`/forgot-password`) | 24 |
| Platform admin (owner of tenant 1) | 291 | 6 | 8 | 5 | 7 | 24 |
| Platform admin, session pointing at non-member tenant 5 | 213 | 6 | 5 | 48 | 6 | 64 |
| Institution owner (tenant 5) | 181 | 6 | 80 | 4 | 5 | 64 |
| Branch Manager (tenant 5, branch 4) | 74 | 6 | 181 | 11 | 5 | 64 |
| Loan Officer (tenant 5, branch 5) | 67 | 6 | 190 | 9 | 5 | 64 |
| Collections Officer (tenant 5, branch 4) | 56 | 6 | 206 | 6 | 3 | 64 |

* **Tenant isolation:** with ids from another tenant, every tenant-owned record route answered 403/404 (owner → tenant 1 ids: 0 leaks; branch manager: 0; platform admin → tenant 5 ids: only platform domain screens, intended). A session pointing at a tenant without membership is discarded and the user silently falls back to their own tenant (no error shown — UX item).
* **500s observed:** `/forgot-password`, `api/v1/me` (missing `api` rate limiter), `loans/approvals/history`, `loans/reschedules/create`, `users/role-assignments`, `users/direct-permissions` (order captures), `users/{user}` (null `last_login_at`), `accounting/bank-reconciliations/{id}` (type error).
* The owner's explicit denies (`roles.*`, `permissions.view`) do **not** take effect: `is_owner` returns before deny rows are read in `TenantAccess::canManage()`.

---

## 6. Data and schema findings (production vs. fresh install)

> Phase 2 outcome: all rows below are handled by `2026_12_11_000001_v1_database_compatibility` except the seed residue (reported only). Evidence and runbook: [`V1_DATABASE_UPGRADE.md`](V1_DATABASE_UPGRADE.md).

| Finding | Evidence | Risk | Planned handling |
|---|---|---|---|
| **62 of 118 production tables are MyISAM**, including every `loan_*`, `savings_*`, `pay_*` table, `sys_permissions`, `report_exports`, `sys_api_clients`, `sys_webhook_*`, `migrations` | `information_schema.tables` on restored dump | `DB::transaction()` and `lockForUpdate()` give **no atomicity or locking** on money tables; partial writes possible on failure | Phase 2: guarded `ALTER TABLE … ENGINE=InnoDB` migration (pre-check, no data change), backup instructions |
| **No foreign keys in production** (fresh install: 249). `add_foreign_keys` is recorded as run but MyISAM ignored the constraints | 0 `FOREIGN KEY` in dump | No referential integrity | Orphan check of all 249 constraints against the dump: **0 orphans**. FKs can be added after engine conversion without touching records |
| 9 indexes exist only in production (audit/security/subscription/invoice) | index diff | Fresh installs slower; unique `sub_invoices.invoice_number` missing in migrations | Add idempotent migration creating them if absent |
| `report_exports.tenant_id` NULL in production (4 platform-wide rows), NOT NULL in migration | column diff | Platform-wide export fails on fresh install | Make nullable in migration |
| Seed/test residue in production: `sys_permissions` `SYS_PE-0001..3`; `sys_user_permissions.effect = 'Effect 1..3'`; three `branch_user_assignments` with `assigned_at = ended_at` | data | Unknown `effect` values are ignored by the resolver (neither allow nor deny) | Report only; never delete customer records. Decision D‑7 |
| `users`, `jobs`, `cache`, `sessions`, `password_reset_tokens` and their `sys_*` twins both exist | table list | Confusion over which is live (`config/auth.php` → `App\Models\User` → `sys_users`) | Document; no change in V1 |

---

## 7. Defect register (Phase 1, updated in Phases 2–9 and the Phase 9 handover)

Severity: **B** = blocks a V1 workflow or causes data-integrity risk, **M** = broken screen/feature, **L** = hygiene. Tests in `tests/Feature/V1/*Baseline*` pin each confirmed defect and are inverted by the fixing phase.

| ID | Sev | Defect | Evidence | Proposed phase |
|---|---|---|---|---|
| V1‑D01 | M | `AuthServiceProvider` not registered: policies, `Gate::before` inert; policies would also fail (type-hint `SysUser` vs auth model `App\Models\User`; `ChecksTenantAccess::permitted()` queries non-existent `sys_permissions.name` / `sys_user_permissions.is_allowed`) | `ReleaseDefectBaselineTest::test_defect_V1_D01…` | 3 ✔ (registered; `codes()` method, resolver-backed) |
| V1‑D02 | M | `POST loans/repayments/{repayment}/reverse` → `LoanRepaymentEntryController@reverse` does not exist | test D02 | 3 ✔ (`reverse` handler); 6 ✔ two-step: the maker drafts a linked compensating journal, an independent checker posts it, and posting applies the reversal once |
| V1‑D03 | M | Literal routes captured by earlier `{param}` routes → 500: `loans/approvals/history`, `loans/reschedules/create`, `users/role-assignments`, `users/direct-permissions` (approvals literals compensated in controller) | `TenantAccessBaselineTest::test_defect_V1_D03…`, probe | 3 ✔ (literals ordered first, numeric constraints) |
| V1‑D04 | B | 62 duplicate registrations; `POST loans/applications/{application}/approval` bound to two controllers (later wins); 61 route names overwritten, incl. `loans.approvals.decide` still used by a view | test D04, matrix flags `X`/`N` | 3 ✔ (0 duplicates; `loans.approvals.decide` single handler) |
| V1‑D05 | **B** | 23 uncatalogued permission codes checked by 207 registrations → staff roles cannot create applications, record repayments/deposits, use accounting, payments, notifications, access screens; only owners can operate | test D05 (×2), probe | 3 ✔ (0 non-catalogue route codes; persona matrix) |
| V1‑D06 | B | Password reset not wired (POST to login handler; page 500 on missing `verification.send`) | test D06 | 3 ✔ |
| V1‑D07 | M | `throttle:api` used but no `api` rate limiter defined → all API routes 500 | test D07, probe | 3 ✔ |
| V1‑D08 | B | `php artisan db:seed` (default `DatabaseSeeder`) loads development sample data incl. financial rows | test D08 | 3 ✔ |
| V1‑D09 | B | Self-registration creates an **active** institution, bypassing platform approval | source `RegisteredUserController::createInstitution` | 3 ✔ (pending by default); 9B ✔ always pending, no bypass value (D‑4 decided), `SelfRegistrationTest` |
| V1‑D10 | M | 2FA / verify-email / confirm-password / reset-password screens are placeholders posting to `#`; `TwoFactorController` unrouted | blade_forms.json | 3 ✔ partly (reset, verify, confirm real; 2FA honest "unavailable"); 9 ✔ TOTP two-factor (RFC 6238; enrol with password confirmation and a matching code; sign-in challenge with replay protection, 5-attempt lock per login, 5-minute window; 8 single-use recovery codes; disable needs a current code) — `TwoFactorAuthenticationTest` |
| V1‑D11 | M | 500s: `users/{user}` with a null date (Phase 8 found the null column is `created_at`, not `last_login_at`); `accounting/bank-reconciliations/{id}` (`BankingDateFilter::apply()` given `HasMany`) | probe | 5 ✔ bank-reconciliation show; 8 ✔ users/{user} (V1‑D86) |
| V1‑D12 | M | Views reference 16 missing route names (client KYC store/update, group member CRUD, disbursement create/store/approve, `verification.send`, …) | blade_forms.json | 3 partly (disbursement create/store/approve, `verification.send`, reset/confirm routes added; KYC create/edit views and group members remain → 4); 4 ✔ group members; 8 ✔ the orphan `clients/kyc/create` and `edit` views (no route; KYC is decided on the client page since Phase 4) removed; 9 ✔ last dead reference (group member *Remove* behind `Route::has`, memberships are ended, never deleted) removed; no view refers to a missing route name — `Phase9RegressionTest` |
| V1‑D13 | L | `ScopedRecords::tenantId()` reads request attribute `tenant_id` never set by `ResolveTenant`; the 10 controllers using it are unrouted dead code and would always 403 if routed | source, matrix (no route) | documented (dead code, not routed); 9 ✔ reads `TenantContext` (request attribute as fallback), membership re-check kept; the 10 controllers stay unrouted — `Phase9RegressionTest`; 9 (handover) ✔ the 18 unrouted controllers and `ScopedRecords` deleted (V1‑D101) |
| V1‑D14 | **B** | Settlement/posting paths have no caller: `LoanDisbursementService::finalizeConfirmedSettlement`, `LoanRepaymentService::postConfirmed|reverseConfirmed`, `SavingsTransactionService::postConfirmed`, `SavingsInterestService::recordCalculated|postConfirmed`, `PaymentTransactionService::confirmFromProvider|markFailedFromProvider`, `PaymentWebhookService::ingestVerified`; no provider callback route | grep: 0 callers | 5 ✔ for repayment, savings, refund and expense through the settlement handoff (`SettlementService`); disbursement waits for D46; real provider waits for D‑1. 6 ✔ disbursement (`finalize` from the settlement) and recovery; real provider still waits for D‑1 |
| V1‑D15 | M | No scheduler: notification dispatch, overdue, penalties, interest never run | `routes/console.php`, no `withSchedule` | 5; 6: overdue refresh and penalty assessment are manual buttons (`loans.overdue.refresh`, `loans.penalties.assess`); 8 ✔ `routes/console.php`: `communications:dispatch` every minute, daily overdue refresh, penalty assessment and savings accrual, all `withoutOverlapping`; institution tasks opt-in with a run-as staff member (D‑41). Host cron still required |
| V1‑D16 | M | Driver checks hard-code `mysql`; `mariadb` driver breaks a migration and skips engine safeguards (11 checks, incl. journal/cashbox InnoDB guards) | migrate under `mariadb` | 2 ✔ (`MySqlFamily`) |
| V1‑D17 | **B** | 62 production tables MyISAM (all loan/savings/payment), 0 FKs; schema drift (9 indexes, `report_exports.tenant_id`) | §6 | 2 ✔ (`2026_12_11_000001`, rehearsed; deploy pending approval) |
| V1‑D18 | M | No supported way to create the first platform administrator on an empty install | empty install | 3 ✔ (`v1:platform-admin`) |
| V1‑D19 | L | `composer.json` PHP constraint did not match lock (**fixed in Phase 1**) | composer install on 8.3 | 1 ✔ |
| V1‑D20 | M | 73 dependency advisories; abandoned `phpoffice/phpexcel` via `maatwebsite/excel ^1.1` | `composer audit` | 5 (needs D‑3); 9 ✔ `maatwebsite/excel` (unused) removed with abandoned `phpoffice/phpexcel`; `composer update` within the existing constraints (Laravel 13.35 → 13.46): `composer audit` reports no advisories (D‑3) |
| V1‑D21 | L | Layouts reference missing `assets/tabler/preview/css/demo.min.css` (404 on every page) | release tree | 7B ✔ (as V1‑D78) |
| V1‑D22 | M | Owner explicit **deny** grants are ignored (`is_owner` short-circuits before deny) | `TenantAccess::canManage`, dump user 5 | 3 ✔ (deny binds owner, D‑2 default) |
| V1‑D23 | L | Test suite cannot exercise the database: `phpunit.xml` uses SQLite and the KYC migration refuses non-MySQL; `TenantIsolationTest` is a placeholder | baseline run | 1 ✔ (MariaDB config added); 8 ✔ placeholder replaced by `V1/TenantIsolationTest` (every record route, 215 refusals) |
| V1‑D24 | M | Production holds factory-generated rows (ids 1–3, tenants 1–3): `Effect n`, `Scope n`, `SYS_PE-0001`, `Provider 1`, and status `active` (never written by code) on ids 1–3 of `loan_repayments`, `loan_disbursements`, `savings_transactions`, `pay_transactions`, `acc_journal_entries` | `v1:schema-audit` (54 seed-like, 11 unexpected values) | reported only (D‑7); 9 ✔ `php artisan v1:seed-residue` lists residue; `--apply` (opt-in) switches off only the configuration rows that match every factory signature, audited and reversible (`--revert`); permission/role/financial residue stays report-only (D‑7) |
| V1‑D25 | **B** | 89 model casts `decimal:2` on DECIMAL(20,4) money and DECIMAL(18,8) rates: reads rounded to cents, rates to two decimals, and rewrites persisted the rounding | `MoneyPrecisionTest` | 2 ✔ |
| V1‑D26 | **B** | Float arithmetic on money: penalties, recoveries, write-offs, schedule replacement (2-dp rounding, ±0.01 tolerance on principal), schedule generator, platform journals (`(int)round(float*10000)` wrong above ~9×10¹¹), journal lines silently truncated a fifth decimal, report/dashboard totals | `DecimalTest`, `ScheduleGeneratorTest` | 2 ✔ |
| V1‑D27 | M | A fresh install on a server whose default engine is MyISAM fails at `2026_11_19_000001` (key > 1000 bytes) — the way production was built | `msp_fresh_myisam` | 2 ✔ (`DB_ENGINE` default InnoDB) |
| V1‑D28 | M | No unique keys for numbers the app treats as unique (`acc_expenses.expense_number`, `acc_expense_categories.code` — validated in code only; `pay_refunds.refund_reference`) → concurrent duplicates | audit `unenforced_reference` | 2 ✔ (added when data passes) |
| V1‑D29 | L | Views format amounts with `number_format((float) …, 2)`: display shows two of four decimals | grep views | 3; 5 ✔ for reconciliation, bank-reconciliation, settlement and expense screens (exact strings); 7B ✔ loan account, client collateral and refund screens (`x-ui.money`, rounding on digits). 146 uses in 88 other views remain; 9 ✔ remaining views: 152 `number_format((float) …)` → `Money::text` (exact decimal strings), 14 arithmetic cases via `Decimal`; no `(float)` cast left in views — `Phase9RegressionTest` |
| V1‑D30 | M | Report summaries (`ReportBuilder::summary`, `PortfolioReportService`) add amounts across currencies | source | 8 ✔ (one figure set per currency, labelled; regulatory one line per currency; exports V1‑D90) |
| V1‑D31 | **B** | KYC decision, document verification and reassignment checked `clients.update` (held by Loan Officer), so the client's maker could approve KYC | `PersonaAccessMatrixTest::test_officer_cannot_decide_kyc_assigned_to_them` | 3 ✔ (`clients.kyc.verify` in client branch) |
| V1‑D32 | M | `config/tenant_management.php` used non-catalogue codes: institution profile, settings, integrations, number sequences, KYC requirements returned 403 for everyone, owners included, while the sidebar showed them | sidebar test | 3 ✔ |
| V1‑D33 | M | Copies of branch-scope logic ignored future assignments, used branch `manager_user_id`, or treated only owners as institution-wide (clients, documents, guarantors, collaterals, branches, approval queue, reports); record scope ignored which permission was exercised (dual-role users) | `test_user_in_two_branches_with_distinct_roles`, `test_ended_and_future…` | 3 ✔ |
| V1‑D34 | M | Client create/update validated before authorizing: refused users received validation feedback (302) instead of 403 | matrix "direct POST" | 3 ✔ |
| V1‑D35 | L | Route inventory reported serialized closures as actions under `route:cache` | `RouteInventoryTest` cached | 3 ✔ |
| V1‑D36 | M | Report hub returned 403 to `reports.view` holders without a specific report code while the sidebar showed it; report export history and institution-wide scope bypassed permissions for owners | sidebar test | 3 ✔ |
| V1‑D37 | **B** | `StoreClientRequest` validated only eight fields, so client type, business name, income, employer and other submitted fields were silently dropped, and organisational clients could not be registered | `ClientKycWorkflowTest::test_registers_individual_and_organisational…` | 4 ✔ |
| V1‑D38 | M | `client_group_members` unique key (tenant, group, client) allowed one membership ever: a client who left could not rejoin (duplicate-key 500). There were no member routes (D12 remainder) | `test_group_membership_dates…` | 4 ✔ (dated member routes; migration `2026_12_13_000001`; upgrader and audit know the retired key) |
| V1‑D39 | **B** | The two loan-decision entry points had separate rules that disagreed. The register read `config('loans.approval_levels')` from a config file that did not exist, checked limits against every role of the user in any branch, and had no InnoDB guard. The queue's limit resolver ignored `institution`-scoped roles. Neither required an appraisal | `LoanDecisionWorkflowTest::test_two_levels_limits_and_both_entry_points` | 4 ✔ (one `LoanApprovalService`; branch-aware `ApprovalLimitResolver`) |
| V1‑D40 | **B** | No protection against stale or simultaneous loan decisions beyond a row lock: a page opened before another approval, appraisal change or resubmission could still be decided. Reject/return notes were enforced only by the forms | `ConcurrentLoanDecisionTest`, stale-token assertions | 4 ✔ (`decision_token`; notes in service) |
| V1‑D41 | **B** | Applications: no client active/KYC check at create, submit, approval, account opening or disbursement. Fees were never computed and browser metadata was stored as-is. The assigned officer was never re-validated. Group membership ignored `joined_at` and inactive groups. Create, update and submit checked the permission anywhere instead of in the application's branch | `test_application_terms_fees_and_officer…`, `test_credit_rule…` | 4 ✔ |
| V1‑D42 | M | An appraisal was locked forever once any decision existed, so a returned and resubmitted application could never be re-appraised. Appraisal checked branch access instead of the appraisal codes in the branch | `test_return_resubmit_new_cycle…` | 4 ✔ |
| V1‑D43 | M | The appraiser of an application could approve it (maker-checker gap) | `test_appraisal_and_maker_checker_rules` | 4 ✔ |
| V1‑D44 | **B** | KYC lifecycle gaps:<br>- no stale-decision check;<br>- documents could change while under review;<br>- profile and document changes invalidated KYC inconsistently;<br>- configured KYC requirements were not enforced at approval;<br>- the page's "can decide" logic differed from the server's | `test_full_kyc_lifecycle…`, `test_self_approval…` | 4 ✔ (`kyc_version`, `KycRequirements`, `ClientKycWorkflowService::invalidate`) |
| V1‑D45 | M | Next-of-kin add/edit lacked the branch-level `clients.update` check; KYC submit/decide/verify/reassign validated input before authorizing | persona matrix | 4 ✔ |
| V1‑D46 | M | `LoanAccountService::openFromApprovedApplication` has no route or caller: an approved application cannot become a loan account from the UI, so disbursement cannot start | grep, route matrix | 6 ✔ (final approval opens the account; `loans.accounts.open` resumes legacy approvals) |
| V1‑D47 | L | Production configuration residue blocks lending for tenant 1: an active fee with method `cash` / event `Charge Event 1`, and KYC requirement "Document Type 1" | `V1_CLIENTS_KYC_LENDING.md` §7 | data fix by institution (no automatic change); 9 ✔ `v1:seed-residue --apply` deactivates fee `LOAN_P-0001` (`cash` / `Charge Event 1`) and makes "Document Type 1" not required for tenant 1 — run by the operator after review, never by the upgrade |
| V1‑D48 | **B** | Direction vocabulary differed between services (`in` in repayment verification, `outbound` in disbursement), so no repayment evidence could ever verify; repayment and savings verification did not bind the payment and journal to the record (`source_type`/`source_id`) | `SettlementHandoffTest` | 5 ✔ (`inbound`/`outbound` everywhere; source binding) |
| V1‑D49 | **B** | `SavingsTransactionService::assertConfirmedEvidence` always threw: savings could never be posted | `test_savings_deposit_posts_only_from_its_own_verified_settlement` | 5 ✔ (real verification) |
| V1‑D50 | **B** | The posting engine refused every system-generated journal, so no settlement or reconciliation adjustment could reach the ledger through maker/checker | `SettlementHandoffTest`, `BankReconciliationTest` | 5 ✔ (`DomainJournalService`, `assertPostable`) |
| V1‑D51 | **B** | Webhook ingest relied on the session's tenant context and a *hashed* webhook secret, which cannot verify a signature; there was no callback endpoint | `test_provider_callbacks_…` | 5 ✔ (tenant from `webhook_key`, secret in `encrypted_credentials`, adapter contract, fail-closed) |
| V1‑D52 | **B** | Provider reconciliation was one-way: no internal-only items, currency, direction, window, fees, import identity or duplicate detection. The header and approval were not branch-scoped. A status edit could "resolve" a line | `ProviderReconciliationTest` | 5 ✔ |
| V1‑D53 | **B** | Bank reconciliation was read-only: no statement import, balance continuity, book-side matching, timing items, adjustments or approval | `BankReconciliationTest` | 5 ✔ |
| V1‑D54 | M | Expenses had no approve or pay flow, although `accounting.expenses.approve` exists | `test_expense_approval_and_bank_settlement` | 5 ✔ (approve by non-requester; paid only through settlement) |
| V1‑D55 | L | Refund decisions did not record `decided_at` | `test_partial_refused_and_over_refunds…` | 5 ✔ |
| V1‑D56 | M | Late or conflicting provider events after a confirmed settlement had no state: a journal could still be drafted and posted | `test_provider_callbacks_…` | 5 ✔ (`disputed` blocks drafting and posting; independent resolve) |
| V1‑D57 | **B** | No initial schedule generator: `LoanDisbursementService` refused to finalise without existing schedules, and nothing created them from the product terms. A disbursed loan could never become active | release code, `LoanLifecycleTest` | 6 ✔ (`ScheduleGenerator::generate` from the sanctioned terms at activation; separate from rescheduling) |
| V1‑D58 | **B** | Repayment journals were single-mapping (principal) while the allocation pays interest, fees and penalty first, so the GL portfolio disagreed with the loan and income was never recognised | `test_partial_late_…` | 6 ✔ (split journal from the allocation preview, re-checked at posting; `domain_lines`) |
| V1‑D59 | **B** | Upfront fees were not handled: the payout was the full principal and no fee income was posted | `test_disbursement_settles_once…` | 6 ✔ (`fee_amount`, `net_amount`; 3-line disbursement journal) |
| V1‑D60 | **B** | `createPending` accepted any amount: overpayment was found only at posting, after the cash was taken | `test_partial_late_…`, `ConcurrentLoanReceiptTest` | 6 ✔ (denied at entry against unpaid schedule less receipts in flight; again at journal and posting) |
| V1‑D61 | **B** | `LoanScheduleService::replaceUnpaidSchedule` checked new principal against the whole outstanding principal, ignoring the unpaid principal of kept (partly paid) installments. It also deleted the schedule rows that penalties pointed to | `test_waiver_reschedule_…` | 6 ✔ (protected rows counted; penalties re-pointed) |
| V1‑D62 | M | The reschedule form offered `annually`, but the service expected `yearly`, so yearly requests failed validation | code review | 6 ✔ (`yearly`; aliases normalised) |
| V1‑D63 | **B** | Write-off required a journal for principal + interest + fees + penalty (memo receivables, not on the books), and no path could draft it (`loans` was not a domain journal module). Recovery had no caller | release code | 6 ✔ (principal-only journal, hook or finalize, recovery through settlement) |
| V1‑D64 | **B** | Penalty assessment and waiver depended on pre-posted journals, had no route and no maker/checker | release code | 6 ✔ (product rule, one per installment, waiver request/decide) |
| V1‑D65 | **B** | The implicit FK indexes lost to InnoDB left no uniqueness on one disbursement per loan or one penalty per installment rule, so a race could duplicate them | migration, `test_disbursement_settles_once…` | 6 ✔ (unique indexes added when existing rows are clean) |
| V1‑D66 | **B** | `SavingsInterestService::postConfirmed` always threw, and accrual had no caller: interest could never be accrued or paid | release code | 7 ✔ (daily accrual, capitalisation journal, `capitaliseConfirmed`; `postConfirmed` delegates) |
| V1‑D67 | **B** | Savings accounts were opened `active` without approval or an opening deposit; `min_opening_balance` was not enforced | release code, `SavingsLifecycleTest` | 7 ✔ (`pending_approval` → checker → opening deposit activates) |
| V1‑D68 | **B** | Available balance was a stored number: holds, their expiry, minimum balance and withdrawals in flight were not derived, so two withdrawals could each pass the check | `ConcurrentSavingsTest` | 7 ✔ (`SavingsBalances`, account lock, re-check at approval and posting) |
| V1‑D69 | M | No reversal, closing or hold-expiry path; a hold could be released by its placer | release routes | 7 ✔ (maker/checker reversal, closing withdrawal and close, `expires_at`, placer refused) |
| V1‑D70 | M | The product withdrawal fee was ignored | `test_withdrawals_respect…` | 7 ✔ (fee snapshot, same journal, separate `fee` transaction) |
| V1‑D71 | **B** | `SettlementService::complete` updated the business record, settlement status and audit in separate statements: a failure between them left money posted on one side only (loans too) | `SavingsRollbackTest` | 7 ✔ (one transaction after locking the payment row) |
| V1‑D72 | M | Product interest terms were free text; unsupported values would be silently treated as something else | `test_product_terms…` | 7 ✔ (`SavingsTerms` vocabulary; unsupported refused, legacy values kept) |
| V1‑D73 | **B** | No default role could approve, post, cancel or reverse savings transactions, nor approve accounts (codes missing from roles or catalogue) | persona matrix | 7 ✔ (codes `savings.accounts.approve`, `savings.transactions.reverse`; D‑34 grants) |
| V1‑D74 | M | Journal follow-up hooks (loans, savings) and automatic settlement completion caught only refusals: an unexpected error after the journal was posted surfaced as a 500 and skipped the remaining hooks | `SavingsRollbackTest` | 7 ✔ (all failures recorded as pending, unexpected ones reported; the record's own button applies them later) |
| V1‑D75 | **B** | Accounts with stored balances not backed by any posted transaction (production tenants 1–3) could be withdrawn from and accrue interest | rehearsal, `test_legacy_balances…` | 7 ✔ (refused until reconciled; nothing rewritten) |
| V1‑D76 | M | The tenant/platform layout had no `@stack('scripts')`: the charts pushed by the platform dashboard and the tenant dashboard trend never rendered | Phase 7B audit, `InterfaceLayoutTest` | 7B ✔ (`styles`/`scripts` stacks; charts render once, also after history navigation) |
| V1‑D77 | M | Every authenticated page loaded ApexCharts, jsvectormap, two world maps (1.1 MiB) and 10 Tabler demo chart/map initialisers for elements that no view contains | capture `before` | 7B ✔ (16 → 8 requests, 2.26 → 0.99 MiB per page; chart library only where charts are drawn) |
| V1‑D78 | L | `assets/tabler/preview/css/demo.min.css` does not exist: one 404 on every page (tenant, platform, sign-in, marketing) | capture `before` | 7B ✔ (removed; marketing layout uses `msp.css`) |
| V1‑D79 | M | Ten client, KYC, document and journal views referenced Tom Select under a non-existent `assets/libs/` path (and a non-existent `complete` build): enhanced selects never loaded | capture `before` (2 extra 404s) | 7B ✔ (shared partial with the shipped files, pushed once) |
| V1‑D80 | M | The bank reconciliation detail applied the register's default "this month" date filter to its own statement lines, so a reconciliation of an earlier period showed "No statement lines" | staging dataset | 7B ✔ (period filter only when requested) |
| V1‑D81 | L | The floating theme-settings button sat over page content (it covered reconciliation totals on phones) | screenshots | 7B ✔ (navbar button and user-menu entry; same panel) |
| V1‑D82 | M | `x-forms.money` used `type=number step=0.01` (refusing 4-decimal amounts), its label was not linked and it showed no error; other form components did not link errors to fields | component review | 7B ✔ (`inputmode=decimal` pattern, `aria-invalid`/`aria-describedby`, linked labels) |
| V1‑D83 | M | On phones the reconciliation, savings and loan line tables cut off the amount, status and action columns | screenshots | 7B ✔ (`msp-stack` labelled rows; acceptance at 390 px) |
| V1‑D84 | L | Demo leftovers in the shared layout: Tabler marketing meta description and the demo "report" modal | layout review | 7B ✔ (application name; modal removed) |
| V1‑D85 | **B** | The SMS delivery webhook sat inside `auth:sanctum` + tenant middleware: a provider (no session, no tenant) could never reach it, so delivery reports never arrived | `SchedulerCommunicationsTest` | 8 ✔ (outside the session/tenant groups, `throttle:api`, HMAC `X-Communications-Signature`; route name `communications.webhooks.sms`) |
| V1‑D86 | M | `users/{user}` returned 500 for users whose `created_at` is NULL (production rows) | probe, `Phase8RegressionTest` | 8 ✔ |
| V1‑D87 | L | Write-off *finalize* for an unknown or another institution's id answered 422 "journal not posted" instead of 404 | `TenantIsolationTest` | 8 ✔ (record resolved in scope first) |
| V1‑D88 | M | Branch page: *Edit*, *Assign employees* and *Print* were dummy `href="#"` buttons, and Edit showed to users who could not edit | probe `dummy_links`, browser | 8 ✔ (real links gated by permission; assignment form preselects the branch; Print prints) |
| V1‑D89 | M | Institution settings: (a) the controller capped every integer at 0–3650 whatever its definition, so a run-as staff id above 3650 could never be saved; (b) a refused save lost what was typed (dotted setting keys broke `old()`); (c) the error read "The value field …" and was not shown beside its field; (d) the view hard-coded `max=3650` | browser `phase8_acceptance.mjs`, `Phase8RegressionTest` | 8 ✔ |
| V1‑D90 | M | Report exports (CSV, XLSX, PDF) had no currency column: a multi-currency institution received unlabeled mixed amounts | browser, `Phase8RegressionTest` | 8 ✔ (`Currency` on portfolio, arrears and savings rows) |
| V1‑D91 | **B** | Notification dispatch: a message claimed by a worker that died stayed `processing` forever; provider 5xx and connection failures failed at once with no retry; a timeout (possibly delivered) was indistinguishable from a rejection; suspended institutions' messages were sent | `SchedulerCommunicationsTest` | 8 ✔ (bounded retry with backoff, stale claims failed as "delivery is unknown", held institutions skipped, single claim) |
| V1‑D92 | M | Platform queue monitoring read the wrong tables (failed jobs went to `failed_jobs`, while the screens and retry expected `sys_failed_jobs`; job and batch lists used a non-Laravel layout), so failures never showed and *Retry* was unavailable | `SchedulerCommunicationsTest`, browser | 8 ✔ (`queue.failed.table` = `sys_failed_jobs`; one table source for screens, dashboard, reports) |
| V1‑D93 | L | `Route::redirect('/tenant/dashboard')` answered every HTTP method, POST/PUT/DELETE included | `StateChangingRouteGuardTest` | 8 ✔ (GET only, same name and target) |
| V1‑D94 | M | Subscription plan limits (branches, clients, users) were never checked, and the usage page counted clients from a table the application does not use | `PlatformOnboardingBillingTest` | 8 ✔ (`PlanQuota`; `report` mode default, `block` refuses beyond the plan, D‑40; usage reads `client_profiles`) |
| V1‑D95 | L | 77 unrendered scaffold views contain dummy `href="#"` actions (`settings.*`, `reports.loans.*`, `users.roles.*`, `profile.*`, `notifications.show`, `savings.deposits.create` …) | probe, view references | documented; not deleted (no route renders them; removal is a cleanup decision); 9 ✔ the 77 views deleted (each verified not rendered by a controller, `@include`, `@extends` or `Route::view`); dynamic `accounting.<module>.*` / `dashboard.<group>` families kept |
| V1‑D96 | L | Many form requests validate before the record is looked up, so another institution's user sees field-level validation messages (never data) before the 404 | `TenantIsolationTest` (fills bodies to reach the lookup) | documented; refusal and no change proven for every route; 9 ✔ `tenant.records` middleware (`EnsureTenantRecord`, `config/record_parameters.php`) answers 404 for an unknown, malformed or foreign record id before any validation; sweep proves the first empty-body request is refused for all 215 routes |
| V1‑D97 | M | Every numeric `throttle:N,M` shared one counter per user (or per IP for guests): sign-in, password reset, registration, the two-factor step and 27 tenant/platform actions used up each other's budget, so e.g. 20 disbursement approvals in a minute made a repayment reversal (10/min) answer 429 | Phase 9 two-factor tests (429 after sign-in), `ThrottleRequests::resolveRequestSignature` | 9 ✔ each numeric throttle has its own key prefix (the route name); the two-factor step uses the named limiter `two-factor` — `Phase9RegressionTest` |
| V1‑D98 | L | Test defect: the route sweep mapped `users/{user}` to `sys_users`, but the parameter is the membership id (`tenant_users`), so the cross-tenant case for user pages used an id of the wrong table | D96 middleware review | 9 ✔ one map (`config/record_parameters.php`) shared by the middleware and the sweep |
| V1‑D99 | M | Every `ti ti-*` icon was blank: the views use Tabler icon classes, but the icon stylesheet (webfont) was never loaded, so icon-only buttons (close, menu, actions) had no visible label | Phase 9 screenshots: icon width 0 on `/loans/applications` | 9 (handover) ✔ `public/assets/msp/icons.css` is generated from the Tabler SVGs for the 51 icons the views use (`tools/v1/ui/build_icons.php`, 31.6 KB, 3.1 KB gzipped), loaded by the 3 layouts; `ReleaseHandoverTest` fails when it is stale |
| V1‑D100 | L | `routes/web.php` started with a blank line before `<?php`, so every response began with a newline (`\n<!doctype html>`), and so did any CLI output that boots the app (it broke `tools/v1/db_credentials.php`) | backup rehearsal: database name read as `\nmsp_…` | 9 (handover) ✔ removed; `ReleaseHandoverTest` checks that every PHP file under app, bootstrap, config, database and routes starts with `<?php` and that `/login` starts with `<!` |
| V1‑D101 | L | Dead code: four copies of `ComprehensiveDevelopmentSeeder` (duplicate class names, PSR‑4 violations reported by Composer); `PermissionCatalogSeeder` wrote a non-existent `name` column; 18 unrouted controllers; 47 unrendered views and partials; a stray `journals.zip` under `resources/views` | `composer dump-autoload` warnings, `route:list`, reference scan | 9 (handover) ✔ deleted after checking autoload, routes, FQCN/`action()` references, `@include`/`@extends`/`view()` and dynamic view families; `ReleaseHandoverTest` forbids misplaced or duplicate classes |
| V1‑D102 | L | The sidebar labelled an institution owner without a role row "No Role Assigned", while the navbar said "Institution Owner" | Phase 9 screenshots | 9 (handover) ✔ same label as the navbar; `ReleaseHandoverTest` |
| V1‑D103 | L | `MicrofinanceSettingsSeeder` (run by every install and `db:seed`) targeted a `settings(group,key,value,is_sensitive)` table that does not exist (the table is `sys_settings(key,value,is_secret)`), so it always printed "Skipped settings defaults"; its 11 values in `config/microfinance_access.php` `settings` are read by no code | Phase 9 install rehearsal from the release archive | 9 (handover) ✔ seeder and config block removed (writing unread rows would add nothing); `ReleaseHandoverTest` |
| V1‑D104 | M | Every login showed the same stock photo (`assets/avatars/0001.jpg`) in the navbar and sidebar, and nobody could upload their own | Owner report, Phase 9D | 9D ✔ profile photo upload/replace/remove on My Profile (`sys_users.avatar_path`, migration `2026_12_21_000001_v1_profile_photo`), initials when there is none; `ProfileBrandingTest` |
| V1‑D105 | M | An uploaded institution logo showed as a broken image: it was linked through `/storage/…`, which needs `php artisan storage:link` and a correct `APP_URL`, both often missing on cPanel | Owner report, Phase 9D | 9D ✔ logos and photos are kept in private storage and served by the application (`/media/logos/{id}`, `/media/avatars/{id}`) only to members of the institution and platform staff; logos uploaded earlier are still served; the logo also appears at the top of the menu; `ProfileBrandingTest` |
| V1‑D106 | M | The sidebar resolved the institution differently from the navbar, so an owner saw "Institution Workspace / No Role Assigned" in the sidebar; on My Profile the sidebar showed no menu at all | Owner report, Phase 9D | 9D ✔ one lookup (`App\Support\Ui\ViewerIdentity`) for both; pages outside the institution middleware show the menu of the selected or only institution (display only; routes still enforce access); `ProfileBrandingTest` |
| V1‑D107 | L | My Profile showed every success message twice (page and layout) | Phase 9D browser check | 9D ✔ page copy removed |
---

## 8. Unresolved decisions (owner input needed)

| ID | Decision | Why it blocks sign-off |
|---|---|---|
| D‑1 | **Payment/settlement provider(s)** for disbursement, repayment, savings and refunds (e.g. mobile-money aggregator), sandbox credentials, and whether manual cash/bank confirmation by a checker is an accepted settlement source for V1 | D14 cannot be completed without fabricating settlement; only the supported (manual-confirmation) portion can be built and tested |
| D‑2 | Should an institution owner be bound by explicit deny grants? | Current data contains owner denies that have no effect **Phase 3 default implemented:** yes (`MF_OWNER_BOUND_BY_DENIES=true`); confirm. |
| D‑3 | Dependency upgrade policy (Laravel patch, replace `maatwebsite/excel 1.x` with PhpSpreadsheet exports already in use) | **Phase 9 implemented (owner approval of the defect fixes):** unused `maatwebsite/excel` removed, lock updated within the existing `composer.json` constraints (no major version change); `composer audit` clean. Re-run `composer audit` before each release |
| D‑4 | Self-registration: create institution as `pending` awaiting platform approval, or disable public registration | **Decided (Phase 9B): `pending` awaiting platform approval.** Every self-registration creates a `pending` institution (`onboarding_status: pending_approval`); the former `active` value of `MF_SELF_REGISTRATION` is removed (any value but `disabled` means pending). Platform staff holding `platform.tenants.change_status` approve it (status → `active`, onboarding `completed`, approver recorded). `SelfRegistrationTest` |
| D‑5 | Enforce `platform.*` permission codes for platform staff, or keep "every platform admin is super-user" | **Decided and implemented (Phase 9B): enforced.** Every platform route declares one `platform.*` code (`config/platform_route_permissions.php`, 176 routes); platform staff reach only what their platform roles grant (Platform Super Administrator, Platform Administrator, Platform Billing Manager, Platform Support Agent, Platform Security Auditor). The `is_platform_admin` flag alone opens nothing. Roles are assigned with `v1:platform-role` or on the platform user screen, audited in `sys_platform_audit_events`; nobody changes their own roles or grants more than they hold; the last Super Administrator cannot be removed. `PlatformPermissionTest` |
| D‑6 | Run `boost:install` (rewrites AGENTS.md/CLAUDE.md)? | Repository guidance files. Still not run (it would rewrite the guidance files); `composer update` ran `boost:update`, which changed nothing |
| D‑7 | Production seed residue (`SYS_PE-*`, `Effect n`) — leave, or mark inactive via migration (no deletes) | Data hygiene. **Phase 9 implemented:** not a migration; the operator runs `php artisan v1:seed-residue` (list), then `--apply` after review. Only the tenant‑1 fee and KYC requirement are switched off (audited, `--revert` restores); permission, role and financial residue stays as found. **Phase 9B (D‑44):** financial residue of tenants 1–3 is brought into V1 only through reviewed opening journals (`v1:legacy-ledger`); nothing is rewritten. Whether to run `--apply` on production remains the owner's call |
| D‑8 | Mapping between legacy codes (`loans.approve`, `loans.create`…) and catalogue codes: map in code (preferred) or add legacy codes to the catalogue and grant them | Direction for D05 fix **Phase 3 implemented:** map in code (`legacy_code_map`), historical rows kept. |
| D‑9 | Which reference numbers must be unique per institution (vendor/client tax and registration numbers, bank-statement and provider references; 15 `unenforced_reference` findings) | Business rule; not enforced until decided |
| D‑10 | Keep two loan-approval entry points (cross-branch queue `/approvals/*` and register `/loans/approvals/*`) or retire one | Both enforce the same per-branch codes; UX duplication only. **Phase 4:** both call one `LoanApprovalService::decide`; retiring one is now purely a UX choice |
| D‑11 | Should any role ever delete clients, branches, users or groups? Delete codes are not in the catalogue, so deletion is refused for everyone | Business rule (current: no deletes) |
| D‑12 | Enforce email verification before tenant/platform access? (implemented but not enforced) | Needs mail transport and owner decision |
| D‑13 | Legacy `kyc_status = verified` (clients 1–3): treat as approved KYC for lending, or require review under the workflow | **Phase 4 default implemented:** not eligible (`kyc.legacy_verified_eligible` false); records preserved unchanged; confirm per institution |
| D‑14 | Approval levels per institution and whether an appraisal recommending approval is mandatory (and whether an approver may approve against a negative recommendation) | **Phase 4 default implemented:** 1 level, appraisal required, no approval against a negative recommendation; settings `loans.approval_levels`, `loans.require_appraisal` |
| D‑15 | Tenant 5 requires **both** NIDA and passport; requirements cannot express "one of". `validation_rules` JSON is not interpreted | Confirm tenant 5's rule; if "either", add requirement groups (schema change) |
| D‑16 | KYC owner override (owner may decide their own or another reviewer's KYC with a reason) | **Phase 4 default implemented:** allowed with reason ≥ 10 characters, recorded as override; setting `kyc.owner_override` |
| D‑17 | Should an approver of level *n* be allowed to approve a lower amount than level *n‑1*, and should approval limits cumulate per client exposure? | **Decided (Phase 9B): yes to both.** A level‑*n* approver may approve a lower amount than level *n‑1* (never higher). Approval limits cumulate per client exposure: the client's existing exposure in the currency (outstanding principal of open loans, full principal of approved loans not yet disbursed; closed, written-off and cancelled loans excluded) plus the amount approved must fit the approver's limit. The screens show the limit, the exposure and what the approver may still approve. `LoanDecisionWorkflowTest::test_approval_limits_cumulate_per_client_exposure` |
| D‑18 | Production `client_type = 'Lend'` (tenant 5): meaning | Treated as individual for validation; not rewritten |
| D‑19 | Phase 5 default-role additions: Branch Manager confirms settlements and approves/exports provider reconciliations; Cashier opens settlements; Accountant investigates/exports provider reconciliations and opens settlements | **Phase 5 default implemented** (`config/microfinance_access.php`); confirm per institution |
| D‑20 | Bank matching is 1:1. Should one statement line match several book lines (batched deposits), and with what tolerance? | Batched deposits appear as exceptions until decided |
| D‑21 | Domain journals are base-currency only. Is multi-currency settlement needed for V1, and from which exchange-rate source? | Other currencies are refused |
| D‑22 | Expense tax: post with the expense to the category account (current), or to a separate tax account? | Needs a mapping decision |
| D‑23 | Defaults: bank match window 7 days, timing items stale after 180 days, callback signature tolerance 300 s, provider cut-off grace per reconciliation | Confirm (`config/settlement.php`) |
| D‑24 | **Phase 6 default implemented:** cash-basis income. Only principal is on the books; interest, fees and penalties are recognised when received. Write-off is principal only and recoveries are income | Confirm, or specify accrual accounting (needs accrual and suspense mappings) |
| D‑25 | **Phase 6 default implemented:** upfront fees withheld from the payout; repayment fees spread evenly over installments; closure fees on the last installment; legacy applications without a fee snapshot use the product's current fees | Confirm the fee policy |
| D‑26 | **Phase 6 default implemented:** Collections Officer may view and assess penalties, Branch Manager may waive. Disbursement approval, reschedule and write-off decisions stay explicit grants or owner | Confirm role defaults |
| D‑27 | A term that is not a whole number of repayment periods (e.g. 30 days repaid monthly) is refused | Business rule for a short final period, if wanted |
| D‑28 | Automatic overdue refresh and penalty assessment (scheduler, run time, which tenants) | **Phase 8 implemented:** opt-in per institution (D‑41), 01:10 and 01:40 (`MF_SCHEDULE_*`); needs host cron. Confirm the times |
| D‑29 | Products 1–3 in production use `declining_balance`, term unit `Term Unit n` and penalty method `cash` (seed values) | They cannot be scheduled or penalised until corrected; data correction is the owner's decision (D‑7) |
| D‑30 | **Phase 7 default implemented:** interest on the daily closing ledger balance, actual/365 (rate / 36 500), each day rounded half-up to 4 decimals; zero days recorded | Confirm the day-count and rounding convention |
| D‑31 | **Phase 7 default implemented:** `withdrawal_fee` is a fixed amount per withdrawal, charged in the withdrawal journal; a closing withdrawal pays it too | Confirm, or specify percentage or tiered fees |
| D‑32 | **Phase 7 default implemented:** accrual is a memo; interest expense is recognised at capitalisation, by calendar-aligned periods (monthly/quarterly/semi-annual/annual), closing takes all accruals | Confirm, or require accrued-interest-payable postings (needs a mapping) |
| D‑33 | Production savings data: tenants 1–3 accounts carry pre-V1 rows (`credit`/`active`) and unbacked balances; tenant 5's product has `interest_calculation = 'SAV'`, frequency `'12'` | **Phase 9B (D‑44):** an unbacked savings account is brought into V1 by a reviewed opening journal (`v1:legacy-ledger --prepare`); when a different user posts it, one `opening_balance` transaction backs the stored balance and the account can be used. The pre-V1 rows stay as found. Tenant 5's product still needs correcting by the institution (no automatic change) |
| D‑34 | **Phase 7 default implemented:** Branch Manager approves accounts and transactions, closes, cancels and releases holds; Cashier posts and cancels; Accountant reverses and accrues/capitalises interest | Confirm role defaults |
| D‑35 | Automatic daily accrual (scheduler) | **Phase 8 implemented:** opt-in per institution, 02:10, through yesterday, idempotent; needs host cron |
| D‑36 | **Phase 7B default implemented:** pending labels are derived from the button text in English ("Submit for approval" → "Submitting for approval…"); other locales show "Working…" unless a view sets `data-pending-label`. The application has no translation files | Confirm, or supply translations for the strings in `App\Support\Ui\Asset::scriptStrings()` |
| D‑37 | **Phase 7B default implemented:** on-screen amounts use thousands separators and the stored decimals; key screens round to 2 decimals on the digits where the old view showed 2. Exports, signed-off files and evidence hashes are unchanged | Confirm the display convention (and whether TZS should show decimals at all) |
| D‑38 | No screen loads data asynchronously, so the async-panel rules (busy region, skeleton, stale-response discard, retry) have no subject. Styles exist; no page was converted to AJAX | Name any panel that should refresh in place in V1 |
| D‑39 | The Tabler theme-settings panel is kept as shipped (all its options). It is now opened from the navbar instead of a floating button | Confirm, or restrict options to the institution's branding |
| D‑40 | Plan limits (branches, active staff, clients) were reported, not enforced (`MF_QUOTA_ENFORCEMENT=report`) | **Decided and implemented (Phase 9C): block, and existing excess is grandfathered.** `block` is the default: adding a branch, client or active staff member, or reactivating a staff member, beyond the plan limit is refused with a message; additions are serialised per institution (row lock). Records already above the limit are never removed, deactivated or refused for edits; the usage page shows them as "kept (grandfathered)". `report` remains for an installation that chooses it. `Phase9CPolicyTest` |
| D‑41 | Scheduled institution tasks were opt-in per institution and ran as a staff member the owner named (`scheduler.*` settings) | **Decided and implemented (Phase 9C): run for every active institution under a system identity.** Migration `2026_12_20_000001_v1_system_identity` creates `System (scheduled tasks)` (`system.scheduler@msp.invalid`, status `system`): no membership or role, unusable password, cannot sign in, cannot be edited or deleted. During a task it holds only that task's code in that institution, across all branches (`SystemIdentity::within`); the audit trail and `sys_scheduled_task_runs.run_as_user_id` name it. Institutions that are not active are recorded as skipped; refusals are recorded as failed. The opt-in settings are removed. `SchedulerCommunicationsTest` |
| D‑42 | The sign-in route allowed 5 attempts a minute **per IP** (`throttle:5,1`), so staff of one branch behind a shared address could be refused at shift start | **Decided and implemented (Phase 9C): key the limit by email and IP.** Named limiter `throttle:login`: 5 a minute per lower-cased email + IP, plus a per-IP ceiling `MF_LOGIN_PER_IP_PER_MINUTE` (default 60) against one address trying many emails. The wrong-password lockout (5 per email + IP, 60 s) is unchanged. `Phase9CPolicyTest` |
| D‑43 | Notifications retry up to 3 attempts with 5/15/60-minute backoff on 5xx and connection failures; rejections fail at once; timeouts and stale claims fail as "delivery is unknown" and are never resent automatically | **Decided and implemented (Phase 9C): the retry policy is confirmed and staff may resend an unknown delivery.** Unknown outcomes are marked (`Delivery is unknown:` reason, delivery log `outcome: unknown`). Staff with `notifications.retry` may resend one from the message page only after confirming they checked the provider log and giving a reason (10–500 characters); audited as `communications.message.resent_unknown` with the reason. Other failures are retried as before. `SchedulerCommunicationsTest` |
| D‑44 | Production control totals cannot be compared for tenants 1–3: no GL mapping for `loan.disbursement` / `savings.deposit`, and their journals carry the pre-V1 status `active` | **Decided and implemented (Phase 9B).** The institution configures `loan.disbursement`, `savings.deposit`, `legacy.opening.loan` and `legacy.opening.savings` (Platform › Institution › Accounting operations › GL mappings). `php artisan v1:legacy-ledger` lists pre-V1 journals and unbacked balances (read-only); `--prepare --maker=… --date=… --reference=…` drafts one opening journal per account, which another user reviews and posts in Accounting. Pre-V1 journals (status `active`) are never posted, edited or deleted and stay outside every total. Reversing an opening journal restores the pre-V1 state. `LegacyLedgerTest`; procedure in [`V1_OPERATIONS.md`](V1_OPERATIONS.md) §8.8. Running it on production tenants 1–3 is an operator step |
| D‑45 | **Phase 9 default implemented:** two-factor sign-in is optional for every login (each user turns it on from *Profile → Two-factor sign-in*); nothing forces it for owners or platform administrators, and an administrator cannot reset another user's second factor (recovery codes, or a database reset by the operator) | Choose whether to require it for platform administrators / institution owners, and an administrator reset procedure |
| D‑46 | Closing a fiscal period requires all its journals to be posted, but not that the period's provider and bank reconciliations are approved; that is a manual checklist ([`V1_OPERATIONS.md`](V1_OPERATIONS.md) §8.4) | **Decided (Phase 9B): keep the checklist.** Period close refuses unposted journals; approving the period's bank and provider reconciliations stays a manual checklist ([`V1_OPERATIONS.md`](V1_OPERATIONS.md) §8.4) and is not enforced in code |

---

## 9. Tests (Phase 1 outcome)

| Run | Result |
|---|---|
| Baseline release suite, SQLite (`vendor/bin/pest`) before changes | 11 tests: 10 passed, 1 incomplete (`TenantIsolationTest` placeholder), 0 skipped. No test touched a database. |
| After Phase 1, SQLite (`vendor/bin/pest`) | 33 tests: 19 passed, 13 skipped (MariaDB-only), 1 incomplete, 0 failed |
| After Phase 1, MariaDB (`vendor/bin/pest -c phpunit.mariadb.xml`, db `msp_test`) | 33 tests: 32 passed, 1 incomplete, 0 failed |
| After Phase 2, SQLite | 50 tests: 24 passed, 25 skipped (MariaDB-only), 1 incomplete, 0 failed |
| After Phase 2, MariaDB | 50 tests: 49 passed, 1 incomplete, 0 failed (944 assertions) |
| Phase 2 upgrade rehearsal (`tools/v1/upgrade_rehearsal.sh msp_upgrade`) | passed: two interruptions, resume, 0 fingerprint differences after upgrade and after backup restore |
| After Phase 3, SQLite | 61 tests: 25 passed, 36 skipped (MariaDB-only), 1 incomplete, 0 failed |
| After Phase 3, MariaDB | 61 tests: 60 passed, 1 incomplete, 0 failed (1 724 assertions) |
| After Phase 3, MariaDB with `route:cache` + `config:cache` (built `APP_ENV=testing APP_DEBUG=false`) | same result |
| After Phase 4, SQLite | 75 tests: 25 passed, 50 skipped (MariaDB-only), 1 incomplete, 0 failed |
| After Phase 4, MariaDB | 75 tests: 75 passed, 1 incomplete, 0 failed (2 196 assertions), incl. the two-process concurrency test |
| After Phase 4, MariaDB with `route:cache` + `config:cache` | same result |
| Phase 4 migration on a copy of `msp_upgrade` | `migrate` → index swapped, row counts unchanged; `migrate:rollback --step=1` → unique key restored; `migrate` again → OK |
| After Phase 5, SQLite | 93 tests: 25 passed, 68 skipped (MariaDB-only), 1 incomplete, 0 failed |
| After Phase 5, MariaDB | 93 tests: 93 passed, 1 incomplete, 0 failed (2 795 assertions) |
| After Phase 5, MariaDB with `route:cache` + `config:cache` | same result |
| Phase 5 migration on a copy of `msp_upgrade` | additive only: original columns of the 10 touched tables identical (per-row MD5), 4 new tables, rerun no-op, rollback/re-migrate OK (`V1_PAYMENTS_LEDGER_RECONCILIATION.md` §7) |
| After Phase 6, SQLite | 98 tests: 25 passed, 73 skipped (MariaDB-only), 1 incomplete, 0 failed |
| After Phase 6, MariaDB | 98 tests: 98 passed, 1 incomplete, 0 failed (3 367 assertions), incl. the receipt/closure concurrency test |
| After Phase 6, MariaDB with `route:cache` + `config:cache` | same result |
| Phase 6 migration on a copy of `msp_upgrade` | additive only: original columns of 8 loan and journal tables identical (per-row MD5), 1 new table, 3 unique indexes added, rerun no-op, rollback/re-migrate OK; legacy application 4 opens one account (`V1_LOAN_LIFECYCLE.md` §4) |
| After Phase 7, SQLite | 107 tests: 25 passed, 82 skipped (MariaDB-only), 1 incomplete, 0 failed |
| After Phase 7, MariaDB | 107 tests: 106 passed, 1 incomplete, 0 failed (4 076 assertions), incl. the savings concurrency and rollback tests |
| After Phase 7, MariaDB with `route:cache` + `config:cache` | same result |
| Phase 7 migration on a copy of `msp_upgrade` | additive only: original columns of the 5 savings tables identical (per-row MD5), rollback/re-migrate 0 fingerprint differences (122 tables), rerun no-op, all indexes present, no audit blocker (`V1_SAVINGS_LIFECYCLE.md` §6) |
| After Phase 7B, SQLite | 113 tests: 25 passed, 88 skipped (MariaDB-only), 1 incomplete, 0 failed |
| After Phase 7B, MariaDB | 113 tests: 112 passed (1 skipped: the staging builder, which runs only with `V1_UI_STAGING=1`), 1 incomplete, 0 failed (4 173 assertions) |
| After Phase 7B, MariaDB with `route:cache` + `config:cache` | same result |
| Phase 7B browser acceptance (`tools/v1/ui/acceptance.mjs`, Chromium, staging copy) | 28/28 checks passed (`V1_INTERFACE.md` §6) |
| Phase 7B before/after capture (`tools/v1/ui/capture.mjs`, cache disabled, 7 screens × 2 devices) | ordinary pages 16 → 8 requests, 2.26 → 0.99 MiB; no console errors (`V1_INTERFACE.md` §2) |
| After Phase 8, SQLite | 131 tests: 24 passed, 107 skipped (MariaDB-only), **0 incomplete**, 0 failed |
| After Phase 8, MariaDB | 131 tests: 130 passed (1 skipped: the staging builder), 0 incomplete, 0 failed (4 892 assertions), incl. both route sweeps |
| After Phase 8, MariaDB with `route:cache` + `config:cache` | same result |
| Phase 8 upgrade rehearsal + `tools/v1/original_columns_check.sh` | REHEARSAL PASSED; 118 tables' original rows and columns unchanged; restore 0 differences (`V1_RELEASE_ACCEPTANCE.md` §6) |
| Phase 8 browser acceptance (Chromium, staging copy) | reconciliation 17/17, Phase 7B 28/28, repaired workflows 14/14 (`V1_RELEASE_ACCEPTANCE.md` §5) |
| After Phase 9, SQLite | 142 tests: 24 passed, 118 skipped (MariaDB-only), 0 incomplete, 0 failed |
| After Phase 9, MariaDB | 142 tests: 141 passed (1 skipped: the staging builder), 0 failed (5 152 assertions) |
| After Phase 9, MariaDB with `route:cache` + `config:cache` | same result |
| Phase 9 upgrade rehearsal + `tools/v1/original_columns_check.sh` | REHEARSAL PASSED; 118 tables' original rows and columns unchanged; restore 0 differences |
| Phase 9 GET probe (`msp_p8`, 7 personas) | no 500; per-persona 200 counts unchanged from Phase 8; changes only `two-factor` 200 → 302 for signed-in users, `users/{user}` 403 → 404 for another institution's membership id, new `profile/two-factor` |
| After Phase 9B, SQLite | 161 tests: 24 passed, 137 skipped (MariaDB-only), 0 failed |
| After Phase 9B, MariaDB | 161 tests: 160 passed (1 skipped: the staging builder), 0 failed (5 568 assertions) |
| After Phase 9B, MariaDB with `route:cache` + `config:cache` | same result |
| Phase 9B upgrade rehearsal + `tools/v1/original_columns_check.sh` | REHEARSAL PASSED; original rows unchanged in all 118 tables; the platform role catalogue is appended to the empty `permissions` (62), `roles` (5) and `role_has_permissions` (143); `model_has_roles` unchanged (no role assigned); restore 0 differences |
| After Phase 9C, SQLite | 167 tests: 24 passed, 143 skipped (MariaDB-only), 0 failed |
| After Phase 9C, MariaDB | 167 tests: 166 passed (1 skipped: the staging builder), 0 failed (5 690 assertions) |
| After Phase 9C, MariaDB with `route:cache` + `config:cache` | same result |
| Phase 9C upgrade rehearsal + `tools/v1/original_columns_check.sh` | REHEARSAL PASSED; original rows unchanged in all 118 tables; `sys_users` gains only the system identity (1 row); restore 0 differences |
| After Phase 9D, SQLite | 171 tests: 24 passed, 147 skipped (MariaDB-only), 0 failed |
| After Phase 9D, MariaDB | 171 tests: 170 passed (1 skipped: the staging builder), 0 failed (5 804 assertions); cached-config run identical |
| After Phase 9D, MariaDB with `route:cache` + `config:cache` | same result |
| Phase 9D upgrade rehearsal + `tools/v1/original_columns_check.sh` | REHEARSAL PASSED; original rows unchanged in all 118 tables; `sys_users` gains the new nullable `avatar_path` column only; restore 0 differences |
| Phase 9D browser check (Chromium, copy of staging data) | photo upload, logo upload, branding preview and save, My Profile menu: as expected, no console errors |
| `composer audit` after Phase 9 | no advisories (76 across 12 packages before Phase 9; 73 at Phase 1, V1‑D20) |

New tests (`tests/Feature/V1`): `FreshInstallTest` (migrations on production driver, all InnoDB, catalogue seeded, no financial rows), `RouteInventoryTest` (every runtime route present; shadowed registrations detected; committed matrix current), `TenantAccessBaselineTest` (guest redirect, own vs. foreign client, session tenant spoof, suspended membership, suspended institution, platform guard, role grant, defects D03/D05), `ReleaseDefectBaselineTest` (D01, D02, D04, D06, D07, D08). `MariaDbTestCase` refuses any database not named `msp_*test*`.

Missing services in this environment: none required for Phase 1 (mail = array, queue = sync, no SMS/payment provider reached).

---

## 10. Next phase handoff

### After Phase 9D — profile photos, institution logo, D‑39 (branch `release/v1-phase-09D`)

Owner instruction: fix the profile image (users can upload their own) and the institution logo that is not displayed; decide D‑39 as "restrict options to the institution's branding"; update the documents.

**Fixed:** V1‑D104 (stock photo for everyone, no upload), V1‑D105 (logo broken without `storage:link`/`APP_URL`), V1‑D106 (sidebar "No Role Assigned", empty menu on My Profile), V1‑D107 (duplicate message). **Decided and implemented:** D‑39.

**Migration:** `2026_12_21_000001_v1_profile_photo` (nullable `sys_users.avatar_path`).

**New routes:** `profile.photo.store`, `profile.photo.destroy`, `media.avatar`, `media.logo`, `tenant.settings.branding.update`.

**Storage:** new photos and logos are in `storage/app/private` (already in `tools/v1/backup.sh`); `storage:link` is no longer needed for them.

**Results:** see §9 *After Phase 9D*. **New test:** `ProfileBrandingTest`.

**Pending:** as after Phase 9C.

### After Phase 9C — owner decisions D‑40…D‑43 and setup guides (branch `release/v1-phase-09C`)

Owner instruction: fix D‑40 (block, grandfather existing excess), D‑41 (every active institution under a system identity), D‑42 (key the limit by email and IP), D‑43 (confirm the retry policy; staff may resend an unknown delivery) and update the documents; check for, and if missing build, institution and platform setup guides with progress and ticks.

**Checked first:** the platform had an *Institution onboarding* readiness score (6 registration checks); there was no guide for the institution owner, no platform setup guide and no per-institution setup checklist. Built:
- `InstitutionSetupGuide` (17 steps from records: registration and owner, subscription, activation, owner two-factor, profile, branches, staff, staff roles, financial year, chart, GL mappings, cash boxes or bank accounts, KYC documents, loan products, savings products, approval limits, message templates);
- `PlatformSetupGuide` (11 steps: owner, Super Administrator two-factor, platform staff with roles, currencies, countries, plans, email, SMS, scheduler, first institution, a live institution);
- screens: `/setup` (`tenant.setup.index`, `tenant.settings.view`, sidebar *Setup Guide*, dashboard banner until 100 %), `/platform/setup` (`platform.setup.index`, `platform.settings.view`, with every institution's percentage), `/platform/tenants/{id}/setup` (`platform.tenants.setup`, `platform.tenants.view`, linked from onboarding and the institution page). Each step shows a tick and *Completed* when done, who does it (platform or institution) and a link to its screen. Nothing is stored; progress is worked out on each visit.

**Implemented decisions:** D‑40, D‑41, D‑42, D‑43 as in §8.

**Migration:** `2026_12_20_000001_v1_system_identity` (one `sys_users` row; `tools/v1/original_columns_check.sh` now treats `sys_users` as append-only, existing rows must be identical).

**Results:** see §9 *After Phase 9C*.

**New tests:** `Phase9CPolicyTest` (D‑40, D‑42), `SetupGuideTest`, `InstallBootstrapTest` now counts logins apart from the system identity and asserts it exists once and is not a platform admin, `SchedulerCommunicationsTest::test_a_task_runs_for_every_active_institution_under_the_system_identity`, `…::test_staff_may_resend_an_unknown_delivery_only_with_a_confirmation_and_a_reason`.

**Pending, all external:** as after Phase 9B, except that D‑40…D‑43 are no longer open; D‑45 still awaits confirmation.

### After Phase 9B — owner decisions D‑4, D‑5, D‑17, D‑44, D‑46 (branch `release/v1-phase-09B`)

Owner instruction: fix the listed decisions with the given answers and update the documents.

**Implemented:**
- D‑4: self-registration always creates a `pending` institution; the bypass value `active` of `MF_SELF_REGISTRATION` is gone; platform approval completes onboarding and records the approver;
- D‑5: `platform.*` codes enforced per platform route through five platform roles; role assignment screen and `v1:platform-role`; audited in the new `sys_platform_audit_events`; `v1:install` and `v1:platform-admin` give the first owner the Platform Super Administrator role;
- D‑17: approval limits cumulate per client exposure; lower amounts than the previous level remain allowed;
- D‑44 (with D‑7, D‑33): `v1:legacy-ledger` inventory and reviewed opening journals; savings accounts are usable once their opening journal is posted by a second user; pre-V1 rows are never changed;
- D‑46: the reconciliation checklist is kept (documentation only).

**Migration:** `2026_12_19_000001_v1_platform_permissions` (creates `sys_platform_audit_events`; adds the new platform codes and the five platform roles; assigns no role).

**Upgrade step (new):** after `php artisan migrate`, give the platform owner the Super Administrator role, otherwise every platform page answers 403:
`php artisan v1:platform-role <owner email> --role="Platform Super Administrator"` ([`V1_OPERATIONS.md`](V1_OPERATIONS.md) §3).

**Results:** SQLite 161 (24 passed, 137 MariaDB-only skipped); MariaDB 160/161 passed (1 skipped), same with `route:cache` + `config:cache`; upgrade rehearsal passed (§9). `tools/v1/original_columns_check.sh` accepts appended rows in the platform role catalogue tables, which were empty before; `model_has_roles` stays strict.

**New tests:** `PlatformPermissionTest`, `SelfRegistrationTest`, `LegacyLedgerTest`, `LoanDecisionWorkflowTest::test_approval_limits_cumulate_per_client_exposure`. `tools/v1/concurrent_decision.php` now gives each race scenario its own client (limits cumulate per client).

**Pending, all external:**
- D‑1 provider acceptance;
- on production: configure the GL mappings of tenants 1–3, run `v1:legacy-ledger --prepare` and have a second user post the journals; decide on `v1:seed-residue --apply` (D‑7);
- legacy loans of tenants 1–3 have no repayment schedule: their principal reaches the GL through the opening journal, but servicing them needs a schedule entered by the institution (no automatic change);
- a real host deployment (cron, SMTP, SMS);
- confirmation of the defaults D‑40…D‑43, D‑45;
- D‑6 (Boost, not installed).

Production deployment and tagging need separate instructions.

### After Phase 9 — installation and handover (branch `release/v1-phase-09`)

Release candidate `1.0.0-rc.1`. Evidence, requirements, migration inventory, UI results and the verdict are in [`V1_RELEASE_HANDOVER.md`](V1_RELEASE_HANDOVER.md). Procedures are in [`V1_OPERATIONS.md`](V1_OPERATIONS.md).

**Added:**
- `v1:install` (preflight, migrations, reference seeders, first owner from an interactive, file or stdin secret);
- `tools/v1/backup.sh`, `restore.sh` and `build_release.sh`;
- `CHANGELOG.md`, `VERSION`;
- an in-app reconciliation and period-close guide.

**Fixed:** V1‑D99 (icons), V1‑D100 (leading newline), V1‑D101 (dead seeders, controllers and views), V1‑D102 (owner label), V1‑D103 (settings seeder). New decision: D‑46 (whether period close should require approved reconciliations).

**No migration.** New tests: `InstallBootstrapTest`, `ReleaseHandoverTest`.

**Rehearsed from the built archive:**
- clean install and sign-in;
- upgrade of the pre-V1 export on a restored copy (original rows unchanged);
- rollback by restore.

**Pending, all external:**
- D‑1 provider acceptance;
- D‑44 with D‑7 and D‑33: production GL mappings and legacy journals;
- a real host deployment (cron, SMTP, SMS);
- confirmation of the defaults D‑40…D‑43, D‑45, D‑46;
- D‑6 (Boost, not installed).

Production deployment and tagging need separate instructions.

### After Phase 9 — defect register closure (branch `release/v1-phase-08B`, merged as `93fe9eec`)

This work closed the defect register (owner instruction: fix all defects in the register and update the documents). Evidence is in [`V1_RELEASE_ACCEPTANCE.md`](V1_RELEASE_ACCEPTANCE.md#9-phase-9-defect-register-closure).

**Fixed:**
- V1‑D10: TOTP two-factor sign-in with recovery codes;
- V1‑D12, V1‑D95: the last dead route reference and the 77 unrendered scaffold views removed;
- V1‑D13: `ScopedRecords` reads the resolved tenant;
- V1‑D20 (D‑3): unused `maatwebsite/excel` and abandoned `phpoffice/phpexcel` removed, lock updated within constraints, `composer audit` clean;
- V1‑D24, V1‑D47 (D‑7): opt-in, audited, reversible `v1:seed-residue`;
- V1‑D29: exact money text in every remaining view;
- V1‑D96: `tenant.records` refuses foreign/unknown record ids before validation;
- found in Phase 9: V1‑D97 (shared throttle counter), V1‑D98 (sweep map).

One migration, `2026_12_18_000001_v1_two_factor_authentication` (four nullable `sys_users` columns). New decision D‑45 (two-factor optional for everyone).

New tests: `TwoFactorAuthenticationTest`, `Phase9RegressionTest`; the sweep and the middleware share `config/record_parameters.php`.

**Every register row is now ✔.** Items that remain are not code defects:
- V1‑D15 and V1‑D17 need the deployment itself (host cron and worker; the production upgrade);
- D‑1: the provider and its sandbox credentials;
- D‑44 with D‑7 and D‑33: GL mappings and the legacy journals of tenants 1–3, and whether to run `v1:seed-residue --apply` on production;
- confirmations of the implemented defaults (D‑40…D‑43, D‑45 and earlier);
- D‑6: Boost installation (not done).

Production deployment and tagging need separate instructions.

### After Phase 8

Phase 8 (remaining modules and release acceptance) is recorded in [`V1_RELEASE_ACCEPTANCE.md`](V1_RELEASE_ACCEPTANCE.md).

**Scheduling and delivery:**
- registered schedules with overlap protection: `communications:dispatch` every minute, plus opt-in daily overdue, penalty and savings-accrual runs under a named staff member, recorded in `sys_scheduled_task_runs`;
- notification retry, backoff and stale-claim recovery;
- the SMS webhook reachable by the provider;
- failed jobs visible and retryable.

**Modules and reports:**
- plan quotas;
- per-currency reports and exports;
- read-only control totals (`v1:control-totals`).

**Fixes and checks:**
- branch page, settings and routing fixes;
- route sweeps over every tenant record route and every state-changing route;
- browser acceptance: reconciliation 17/17, 7B 28/28, repaired workflows 14/14;
- upgrade rehearsal with a per-column original-data check.

One migration, `2026_12_17_000001_v1_scheduled_task_runs`, which only adds a new table.

Defects V1‑D85…D96. Decisions D‑40…D‑44; D‑28 and D‑35 are implemented as opt-in.

New tests:
- `V1/TenantIsolationTest` (replaces the placeholder; no incomplete test remains);
- `StateChangingRouteGuardTest`, `SchedulerCommunicationsTest`, `PlatformOnboardingBillingTest`, `Phase8RegressionTest`;
- the `RouteSweep` trait and the `Support/FailingProbeJob` helper.

New tools: `v1:control-totals`, `tools/v1/original_columns_check.sh`, `tools/v1/ui/reconciliation_acceptance.mjs`, `tools/v1/ui/phase8_acceptance.mjs`.

**Still open before production:**
- D‑1: the provider and its sandbox credentials;
- D‑44 with D‑7 and D‑33: GL mappings and the legacy journals of tenants 1–3;
- confirmations of D‑40…D‑43 and the earlier defaults;
- host cron, a supervised queue worker and `SMS_WEBHOOK_SECRET` at deployment;
- D‑3: dependency advisories (D20);
- D‑6: Boost installation;
- V1‑D95/D96 cleanup.

Production deployment and tagging need separate instructions.

### After Phase 7B

Phase 7B (interface and page loading) is described in [`V1_INTERFACE.md`](V1_INTERFACE.md):
- shared layouts trimmed: 16 → 8 requests and 2.26 → 0.99 MiB per ordinary page (about 0.50 → 0.15 MiB compressed); chart and select libraries only where used, through Blade stacks;
- a delayed progress bar for same-tab navigation; pending labels on the submitting control with repeat protection and a slow-server notice; no AJAX added;
- breadcrumbs, page headers, money with currency, status badges and labelled mobile tables on the key financial screens; accessible form errors;
- documented static-asset deployment on cPanel.

No migration, route, permission or form-field change (`tools/v1/blade_forms.php`: the same 329 forms, methods, routes and fields on `main` and after 7B; the committed `docs/v1/blade_forms.json` is an older snapshot and was left as it was).
Defects V1‑D76…D84 (and progress on D29); decisions D‑36…D‑39.
New tests: `InterfaceLayoutTest`; staging builder `UiStagingDatasetTest` (runs only with `V1_UI_STAGING=1`); browser tools `tools/v1/ui/capture.mjs` and `tools/v1/ui/acceptance.mjs` (28/28).

Phase 8 inputs:
- Phase 8 acceptance on the trimmed layouts;
- D‑36…D‑39 confirmations;
- the remaining float formatting in 88 views (D29), to move to `x-ui.money` as screens are touched;
- all Phase 7 inputs below, which are unchanged.

### After Phase 7

Phase 7 (savings lifecycle) is described in [`V1_SAVINGS_LIFECYCLE.md`](V1_SAVINGS_LIFECYCLE.md):
- opening, approval and activation by the opening deposit;
- deposits and withdrawals posted only from their own settlement, atomically;
- balances derived from the ledger, holds (with expiry), minimum balance, pending withdrawals and the fee;
- daily interest accrual, capitalisation and reversal through the accounting maker/checker;
- closing exactly once;
- a per-account reconciliation on the account screen.

Defects V1‑D66…D75; decisions D‑30…D‑35.
New tests: `SavingsLifecycleTest`, `ConcurrentSavingsTest` (worker `tools/v1/concurrent_savings.php`), `SavingsRollbackTest`; `SchemaUpgradeTest` extended.
New migration: `2026_12_16_000001_v1_savings_lifecycle`.

Phase 8 inputs:
- D‑1: provider contract and sandbox credentials (provider-settled deposits and withdrawals still need them; manual confirmation works);
- D‑33: reconciliation of the legacy savings accounts and correction of tenant 5's product;
- D‑28 / D‑35: scheduler for overdue, penalties and accrual;
- D‑30…D‑32, D‑34 confirmations;
- carried over: per-currency reports (D30), display formatting (D29), tenant 1 residue (D47), D‑15.

### After Phase 6

Phase 6 (loan lifecycle) is described in [`V1_LOAN_LIFECYCLE.md`](V1_LOAN_LIFECYCLE.md):
- final approval opens the account once, and legacy approved applications resume;
- the initial schedule is generated from the sanctioned terms;
- disbursement settles net of fees and activates the loan;
- receipts are split into principal and income in the GL; reversal is maker/checker; closure happens exactly once;
- overdue refresh, penalties and waivers, rescheduling, write-off and recovery are connected;
- a per-loan ledger reconciliation shows on the loan screen.

Defects V1‑D57…D65 (and D02, D14, D46; D15 in part); decisions D‑24…D‑29.
New tests: `LoanLifecycleTest`, `ConcurrentLoanReceiptTest` (worker `tools/v1/concurrent_receipt.php`); `MoneyRollbackTest`, `LoanDecisionWorkflowTest` and `SchemaUpgradeTest` updated.
New migration: `2026_12_15_000001_v1_loan_lifecycle`.

Phase 7 inputs:
- D‑1: provider contract and sandbox credentials (still the only gap for provider-settled disbursements and receipts);
- D‑24…D‑29, notably accounting basis and the scheduler (D15 / D‑28);
- per-currency reports (D30) and display formatting (D29);
- savings lifecycle on the same settlement pattern;
- tenant 1 residue (D47) and D‑15.

### After Phase 5

Phase 5 (payments and general ledger) is described in [`V1_PAYMENTS_LEDGER_RECONCILIATION.md`](V1_PAYMENTS_LEDGER_RECONCILIATION.md):
- a trusted settlement handoff with per-channel evidence and checker policy, signed callbacks resolved from the integration, retry-safe states and a visible pending, exception and disputed state;
- domain journals from GL mappings through the existing maker/checker posting;
- provider and bank reconciliation with two-way comparison, timing items, fees, adjustments, investigation, independent approval, supersession and a signed export.

Defects V1‑D48…D56 (and the remaining parts of D11, D14, D29); decisions D‑19…D‑23.
New tests: `SettlementHandoffTest`, `ProviderReconciliationTest`, `BankReconciliationTest`; `SchemaUpgradeTest` extended.
New migration: `2026_12_14_000001_v1_settlement_and_reconciliation`.

Phase 6 inputs:
- D‑1: provider contract and sandbox credentials, then an adapter class (only remaining step for provider sign-off);
- D46: opening a loan account from an approved application, which unblocks disbursement settlement (already supported by the handoff);
- scheduler (D15) and per-currency reports (D30);
- decisions D‑20…D‑23;
- tenant 1 residue (D47) and D‑15.

### After Phase 4

Phase 4 (clients, KYC, appraisal and loan decisions) is described in [`V1_CLIENTS_KYC_LENDING.md`](V1_CLIENTS_KYC_LENDING.md):
- the KYC lifecycle with configured requirements, version-checked decisions, invalidation on material changes, maker-checker and owner override;
- the credit rule at every lending write path;
- one loan-decision service behind both entry points, with branch-aware limits, configurable levels and the appraisal requirement;
- server-side fee quotes, officer checks, and return/reject/reapply cycles;
- a two-process concurrency test.

Defects V1‑D37…D47; decisions D‑13…D‑18.
New tests: `ClientKycWorkflowTest`, `LoanDecisionWorkflowTest`, `ConcurrentLoanDecisionTest`.
New migration: `2026_12_13_000001_client_group_membership_periods`.

Phase 5 inputs:
- D‑1 (settlement provider), for D14 and D46: no route opens a loan account from an approved application;
- fee charging at the configured events;
- scheduler (D15);
- per-currency reports (D30);
- tenant 1 configuration residue (D47) and tenant 5's KYC rule (D‑15), which need owner or institution action.

### After Phase 3

Phase 3 (identity, permissions, navigation) is described in [`V1_ACCESS.md`](V1_ACCESS.md): single resolver,
catalogue-only codes, idempotent tenant role provisioning and reconciliation migration, identity flows, route
clean-up, persona matrix and sidebar agreement (also under route/config cache). New test:
`PersonaAccessMatrixTest`; baseline pins D01–D08 inverted to `test_fixed_*`.

Phase 4 inputs: D‑1 (settlement provider) for D14 and the SMS webhook; client KYC create/edit and group members
(D12 remainder); bank-reconciliation show (D11); decisions D‑10, D‑11, D‑12.

### After Phase 2 (historical)

Phase 2 (database compatibility) is complete locally; see [`V1_DATABASE_UPGRADE.md`](V1_DATABASE_UPGRADE.md). New Phase 2 tests: `SchemaUpgradeTest`, `MoneyPrecisionTest`, `MoneyRollbackTest`, `Unit/DecimalTest`, extended `Unit/ScheduleGeneratorTest`.

Carried forward (access and integrity items originally listed for Phase 2, not part of the database phase):

1. Permission-code reconciliation (D05/D08 decision D‑8): map legacy codes to catalogue codes in `TenantAccess`; regenerate matrix; invert D05 tests; re-run probe.
2. Remove duplicate/order-captured route registrations without changing URIs or names used by callers (D03/D04); restore `loans.approvals.decide`.
3. Register `AuthServiceProvider` after fixing policy types and columns, or delete dead policies (D01); define the `api` limiter (D07); fix `ScopedRecords` tenant attribute (D13).
4. Password reset wiring, guarded `DatabaseSeeder`, platform-admin bootstrap command, registration status per D‑4 (D06, D08, D09, D18).
5. Display precision (D29) and per-currency report totals (D30).

Production upgrade (D17) requires a separate deployment instruction; the procedure is in `V1_DATABASE_UPGRADE.md` §3.

Artifacts to carry forward: `docs/v1/*`, `tools/v1/*`, `phpunit.mariadb.xml`, `database/schema/v1_release_schema.json`; disposable DBs are recreated with the commands in §1 and `tools/v1/upgrade_rehearsal.sh`.
