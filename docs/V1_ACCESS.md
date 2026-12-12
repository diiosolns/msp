# V1 Access — Phase 3 (Identity, permissions and navigation)

Branch `release/v1-phase-03`, based on `main` at `c5f3ab08` (Phase 2 merge). Companion to
[`V1_WORKFLOW_MATRIX.md`](V1_WORKFLOW_MATRIX.md) (defect register §7, decisions §8) and
[`v1/ROUTE_TABLE.md`](v1/ROUTE_TABLE.md) (regenerated: 542 routes, 0 shadowed, 0 overwritten names,
0 order-captured, 0 non-catalogue codes, 0 missing handlers).

## 1. One rule for every decision

`App\Services\Access\PermissionResolver` (request-scoped, reset by `ResolveTenant` on each request) is the only
place that decides tenant permissions. Everything else delegates to it:

| Caller | Now |
|---|---|
| `TenantAccess::canManage/manage/branchIdsFor/accessibleBranchIds/hasInstitutionWideAccess/isOwner` | resolver |
| `EffectivePermissionService`, `TenantPermissionGate`, `Gate::before` (via `AuthServiceProvider`, now registered) | resolver |
| 10 policies (`ChecksTenantAccess`, `codes()` method) | resolver through `Gate` |
| Module access helpers: `SavingsAccess`, `PaymentsAccess`, `BankingAccess`, `JournalWorkflowAccess`, `AuditAccess`, `NotificationAccess`, `ReportAccess`, `TenantManagementAccess`, `AccessManagementService`, `BranchAssignmentService`, `TenantDashboardService`, `ApprovalQueueService`, loan services | `TenantAccess` / resolver |
| Copies of branch logic that hard-coded `tenant_admin`, `manager_user_id`, or ignored assignment dates (clients, documents, guarantors, collaterals, groups, next-of-kin, KYC, branches, appraisals, approvals, loan accounts, reports, approval queue) | removed; delegate |
| Sidebar (`partials/sidebar.blade.php`, `config/sidebar_permissions.php`) | `resolver->abilities()` / `allows(…, selected branch)` |
| `TenantEffectivePermissionService` (platform view of a member) | resolver |

Resolver rules:

1. Active `tenant_users` row **and** active `sys_users.status`; otherwise nothing is allowed.
2. Branch assignments count only while `assigned_at` is null or ≤ now and `ended_at` is null or > now.
3. Role grants: a role whose `scope` is `institution`/`tenant` (or `MF_ROLE_TENANT_SCOPE`) assigned with `branch_id` NULL applies institution-wide; a `branch` role applies in the assigned branch (or, with `branch_id` NULL, in every currently assigned branch). Any other scope (e.g. factory `Scope 1`) grants nothing.
4. Direct rules (`sys_user_permissions`): `allow`/`deny` only, case-insensitive; other effect text (`Effect 1`) is ignored. A branch-scoped allow only applies in a currently assigned branch.
5. **Deny wins**, including for the owner (decision D‑2, `MF_OWNER_BOUND_BY_DENIES=true`).
6. The owner holds every catalogue code institution-wide unless denied.
7. `platform.*` codes are never granted through tenant rules. Platform screens use `EnsurePlatformAdmin` (requires `is_platform_admin` **and** status `active`) and then the route's own code from `config/platform_route_permissions.php`; `Gate::before` answers every `platform.*` ability from `PlatformPermissionResolver`, i.e. from the platform roles the login holds (decision D‑5, enforced since Phase 9B). The flag without a role opens no platform page.

### Platform roles (decision D‑5)

Defined in `config/microfinance_access.php` `roles` (names starting `Platform `), stored in the Spatie tables (`roles`, `permissions`, `role_has_permissions`, `model_has_roles`, guard `web`) by the migration `2026_12_19_000001_v1_platform_permissions` and `MicrofinancePlatformSpatieSeeder`. Nobody is assigned a role automatically.

| Role | Reach |
|---|---|
| Platform Super Administrator | every `platform.*` code, including platform access management and role assignment |
| Platform Administrator | institutions, users, plans, subscriptions, billing, reports, reference data, institution accounting; read-only access management |
| Platform Billing Manager | subscriptions, billing, usage and plan/institution views |
| Platform Support Agent | read-only dashboards, institutions, users, subscriptions, monitoring, audit and security |
| Platform Security Auditor | audit, security, access, API clients, webhooks and reports (read-only) |

Assign or remove a role on *Platform › Users › user › Platform roles* (needs `platform.users.assign_roles`) or with `php artisan v1:platform-role <email> --role="…" [--revoke]`. A user cannot change their own roles, cannot grant or remove a role whose codes they do not all hold, and the last active Platform Super Administrator cannot be removed. Every change is written to `sys_platform_audit_events` (actor, target, role, time).
8. Record scope follows the permission being exercised: a list or record is filtered to `branchIdsFor(code)`, so a user who is Cashier in branch A and Loan Officer in branch B can edit clients only in B.

## 2. Catalogue and grants

The catalogue is `config/microfinance_access.php` `modules` + `legacy_permissions` (236 non-platform codes after
adding `savings.accounts.close`, `savings.transactions.post`, `savings.interest.post`, `payments.create`,
`accounting.journals.approve`). Every permission check in `app/`, `resources/views`, `config/` and routes uses a
catalogue code; the only exceptions are the four delete codes in §5.

Retired codes that existed in data are mapped by `legacy_code_map` (decision D‑8: map in code, keep historical rows).

`App\Services\Access\TenantRoleProvisioner`:

* `syncCatalogue()` inserts missing codes only.
* `ensureDefaultRoles($tenantId)` creates missing system roles and inserts missing grants keyed by
  (tenant, role, permission). It never deletes or rewrites a grant, never touches custom roles, direct allows or
  denies, and refuses (logged, tenant skipped) if an existing system role has a different scope.
* Used by `MicrofinancePermissionSeeder`, `MicrofinanceTenantRoleSeeder`, `PlatformTenantService::create`,
  `TenantProvisioningService::provision`, and self-registration (owner gets the `Institution Owner` role; no more
  ad-hoc `tenant_admin` role).

Migration `2026_12_12_000001_v1_access_reconciliation` (forward-only, `down()` is a no-op) runs the provisioner for
every tenant and copies each legacy-code rule/grant to its catalogue codes (same tenant/user/branch/effect; skipped
if a rule already exists). Rehearsal on a disposable copy of the production export (`msp_p3_upgrade`, dropped
afterwards):

| | before | after | rerun (rollback + migrate) |
|---|---|---|---|
| `sys_permissions` | 241 | 246 | 246 |
| `sys_role_permissions` | 2 960 | 2 990 | 2 990 |
| `sys_user_permissions` | 12 | 14 (user 7 `access.grants.manage` → `users.assign_roles`, `users.grant_permissions`) | 14 |
| roles / clients / loans | 70 / 10 / 3 | unchanged | unchanged |

Spot checks after upgrade: tenant 5 owner (user 5) is denied `roles.view` (owner denial now honoured) but allowed
`clients.view`; user 6 may decide approvals in branch 4 only; user 7 may assign roles. Nothing was deleted;
legacy rows (`access.grants.manage`, `tenant_admin` role, `SYS_PE-*`) remain.

## 3. Identity

| Flow | Phase 3 state |
|---|---|
| Login | unchanged (`App\Models\User`, `sys_users`); inactive users are refused by the resolver and platform guard even with a live session |
| Password reset | `PasswordResetController`: generic response (no account enumeration), sends only for active users, `Password::reset`, sets `password_changed_at`, rotates `remember_token`; reset of inactive user → 403 |
| Email verification | `EmailVerificationController` (signed link, own user only, resend); `User` implements `MustVerifyEmail`, **not enforced** on routes (decision D‑12) |
| Confirm password | real form, sets `auth.password_confirmed_at` |
| Two-factor | honest "not enabled" page; no fake form (unavailable in V1) |
| Self-registration | `MF_SELF_REGISTRATION=pending` (default: the institution is `pending` until platform staff holding `platform.tenants.change_status` activate it) or `disabled` (404). Decision D‑4 (decided, Phase 9B): there is no value that skips the approval |
| First platform admin | `php artisan v1:platform-admin {email} [--name=] [--additional] [--role=…]` (secret prompt, strong password; refuses if an active platform admin exists unless `--additional`). Gives the Platform Super Administrator role when no active one exists, otherwise the roles named with `--role` |
| Platform roles | `php artisan v1:platform-role {email} --role="Platform Super Administrator" [--revoke]` — required once after upgrading, since no login holds a platform role until assigned (D‑5) |
| Seeding | `db:seed` = reference data + catalogue + roles only; development data needs `MF_SEED_DEVELOPMENT_DATA=true` **and** env local/testing |
| Institution switching | users with several active memberships are redirected to `/institutions/select` (JSON/non-GET → 409); only active memberships in active institutions can be chosen; "Switch institution" in the user menu |
| API | `throttle:api` limiter defined (`MF_API_RATE_PER_MINUTE`, default 60, per user or IP) |
| Sign-in limit | decision D‑42 (Phase 9C): named limiter `throttle:login`, 5 attempts a minute per email **and** IP, plus `MF_LOGIN_PER_IP_PER_MINUTE` (default 60) per IP; the per-email/IP wrong-password lockout (5, 60 s) is unchanged (`Phase9CPolicyTest`) |
| Scheduled tasks | decision D‑41 (Phase 9C): the system identity `system.scheduler@msp.invalid` (status `system`, no membership, cannot sign in or be edited) holds only the running task's code in the running institution, inside `SystemIdentity::within()`; `PermissionResolver` grants it nothing outside that call |

## 4. Persona matrix (server decisions, `PersonaAccessMatrixTest`)

Allowed = not 401/403/404. Same results with `route:cache` + `config:cache` (built with `APP_DEBUG=false`).

| Request | owner | inst. admin | branch mgr | officer | cashier | accountant | platform admin (no membership) | Read Only |
|---|---|---|---|---|---|---|---|---|
| list `GET /clients` | ✔ | ✔ | ✔ | ✔ | ✔ | ✘ | ✘ | ✔ |
| open `GET /clients/{id}` | ✔ | ✔ | ✔ | ✔ | ✔ | ✘ | ✘ | ✔ |
| edit `GET /clients/{id}/edit` | ✔ | ✔ | ✔ | ✔ | ✘ | ✘ | ✘ | ✘ |
| decide `POST /clients/{id}/kyc/decision` (assigned to actor) | ✔ | ✔ | ✔ | ✘ | ✘ | ✘ | ✘ | ✘ |
| direct `POST /clients` (no UI, empty body) | 302 validation | 302 | 302 | 302 | 403 | 403 | 403 | 403 |
| download `GET /reports/download/portfolio/csv` | ✔ | ✔ | ✘ | ✘ | ✘ | ✔ | ✘ | ✘ |
| open `GET /reports/portfolio` | ✔ | ✔ | ✔ | ✔ | ✘ | ✔ | ✘ | ✘ |
| export `GET /dashboard/export` | ✔ | ✔ | ✔ | ✘ | ✘ | ✘ | ✘ | ✘ |
| export `GET /audit/export` | ✔ | ✔ | ✘ | ✘ | ✘ | ✘ | ✘ | ✘ |
| list `GET /accounting/journals` | ✔ | ✘ | ✘ | ✘ | ✘ | ✔ | ✘ | ✘ |
| open `GET /users/{membership}` (never logged in) | ✔ | ✔ | ✔ | ✘ | ✘ | ✘ | ✘ | ✘ |
| list `GET /roles` | ✔ | ✔ | ✘ | ✘ | ✘ | ✘ | ✘ | ✘ |
| open `GET /loans/repayments/create` | ✔ | ✘ | ✘ | ✘ | ✔ | ✘ | ✘ | ✘ |
| open `GET /loans/applications/create` | ✔ | ✘ | ✔ | ✔ | ✘ | ✘ | ✘ | ✘ |
| `GET /platform/dashboard` | ✘ | ✘ | ✘ | ✘ | ✘ | ✘ | ✔ (with a platform role, D‑5) | ✘ |

Edge cases covered: owner and officer direct denials (deny beats role and ownership, edit button hidden); branch-
scoped direct allow; ended and future branch assignments grant nothing; inactive membership, suspended user,
suspended platform admin; one user as Cashier in HQ and Loan Officer in branch 2; tenant switching between two
institutions with different roles, refusal of non-member and suspended institutions, cross-tenant client 404;
platform admin without membership has no tenant access; owner has no platform access; newly provisioned tenant
(roles complete, no platform codes, idempotent, custom grant and denial preserved).

Navigation: for owner, admin, manager, officer, cashier, accountant and Read Only, every sidebar link rendered on
`/dashboard` is answered without refusal, and every parameterless sidebar destination the persona does not see is
refused by the server.

## 5. Behaviour changes callers must know

* Route name `loans.applications.approval` was replaced by `loans.approvals.decide` (same URI
  `POST loans/applications/{application}/approval`, handler `LoanApprovalRegisterController@decide`). Two
  loan-approval entry points remain by design (decision D‑10): the cross-branch queue `/approvals/*` and the
  register `/loans/approvals/*`; both enforce `loans.approvals.decide` / `approvals.decide` per branch.
* Removed unconstrained `/approvals/{id}`; numeric `/approvals/{application}` remains. Duplicate accounting,
  repayment and marketing `/` registrations removed.
* Branch `manager_user_id` no longer grants visibility (clients, next-of-kin, KYC, branches); assign the manager to
  the branch.
* KYC decision, document verification and reviewer reassignment now need `clients.kyc.verify` in the client's
  branch (previously `clients.update`, which Loan Officers hold — a maker could approve KYC). Submission needs
  `clients.update` in the client's branch.
* Documents, guarantors, collaterals and groups use their own codes (`clients.documents.*`, …) instead of
  `clients.*`; Cashier, Read Only and Institution Auditor therefore no longer see documents.
* Branch administration (create/update) needs `branches.create`/`branches.update` institution-wide (owner or
  Institution Administrator), not ownership.
* Institution settings, integrations, number sequences and KYC requirements used non-catalogue codes from
  `config/tenant_management.php` (403 for everyone, owners included); now `tenant.settings.*`,
  `tenant.integrations.*`, `tenant.number_sequences.*`, `tenant.kyc_requirements.*`. Subscription is view-only.
* Reports: each report needs its own code (`reports.portfolio`, …); `reports.view` opens the hub only.
  Institution-wide report scope = `reports.view` held institution-wide. Export history requires an export permission.
* Client create/update requests are authorized before validation (403 instead of validation feedback).
* Delete actions (`clients.delete`, `branches.delete`, `users.delete`, client-group delete) are not catalogue codes
  and are refused for everyone, owner included; no screen offers them (decision D‑11). Records are never deleted.
* `routes_checking_non_catalogue_codes` in the matrix is 0 because those four are checked in controllers, not routes.

## 6. Known gaps (not signed off in Phase 3)

| Item | Why |
|---|---|
| Email verification not enforced (D‑12) | needs owner decision and working mail transport |
| Two-factor authentication | no implementation in release; page states it is unavailable |
| `POST /api/v1/sms/webhook` sits behind `auth:sanctum`, so no provider can call it | provider and signature scheme undecided (D‑1); Phase 4 |
| Orphaned views `clients/kyc/create`, `clients/kyc/edit` (no handlers) | KYC is submitted and decided on the client page (Phase 4, [`V1_CLIENTS_KYC_LENDING.md`](V1_CLIENTS_KYC_LENDING.md)); views left unrouted. Group-member routes added in Phase 4 |
| `ScopedRecords` controllers (10) unrouted dead code (D13) | left untouched, documented |
| Owner holds residual non-catalogue `sys_permissions` rows (e.g. `SYS_PE-0001`) | no code checks them; data hygiene D‑7 |
| Bank-reconciliation show 500 (D11 remainder), missing `demo.min.css` in the marketing layout (D21) | outside access scope; Phase 4/5. `users/{user}` for a never-logged-in user now renders (matrix row) |
