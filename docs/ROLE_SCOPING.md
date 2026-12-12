# Authorization and scope rules (V1)

This file was written before V1 as advice about rows the seeders did not populate. Since Phase 3, those rules are enforced in code. The authoritative description and the persona matrix are in [`V1_ACCESS.md`](V1_ACCESS.md). The per-route permissions are in [`v1/ROUTE_TABLE.md`](v1/ROUTE_TABLE.md) and [`v1/route_role_matrix.json`](v1/route_role_matrix.json).

**Data rules:**

| Table | Rule in V1 |
|---|---|
| `sys_permissions` | global catalogue (no `tenant_id`), defined by `config/microfinance_access.php`; `TenantRoleProvisioner::syncCatalogue()` only inserts missing codes |
| `sys_roles` | institution-owned (`tenant_id` NOT NULL). Default roles are created per institution by `TenantRoleProvisioner::ensureDefaultRoles()`, which never rewrites or deletes custom roles or grants |
| `sys_role_permissions` | carries the role's `tenant_id`; written through *Roles* screens or the provisioner |
| `sys_user_roles` | assigned through *Users → Roles* or *Platform → Access*. Allowed only for an active member (`tenant_users`). A branch-scoped role needs a current branch assignment |
| `sys_user_permissions` | `allow` / `deny` only; any other text (`Effect 1`) is ignored by the resolver. **Deny wins**, including for the institution owner (decision D‑2) |

**Resolution rules** (all enforced by `App\Services\Access\PermissionResolver`, and by nothing else):
- Branch scope follows the permission being exercised (`branchIdsFor(code)`) and the dates of the branch assignment.
- A role scope other than `institution` / `tenant` / `branch` grants nothing (`MF_ROLE_TENANT_SCOPE`, `MF_ROLE_BRANCH_SCOPE`).
- The institution owner holds every catalogue code institution-wide unless denied. The owner is not a platform administrator.
- `platform.*` is never granted through tenant rules. Platform screens require `is_platform_admin`, an active account and the route's `platform.*` code from one of the platform roles (decision D‑5; [`V1_ACCESS.md`](V1_ACCESS.md) *Platform roles*).

**Approval controls** are separate from permissions. Each of these is enforced server-side ([`V1_CLIENTS_KYC_LENDING.md`](V1_CLIENTS_KYC_LENDING.md), [`V1_LOAN_LIFECYCLE.md`](V1_LOAN_LIFECYCLE.md), [`V1_PAYMENTS_LEDGER_RECONCILIATION.md`](V1_PAYMENTS_LEDGER_RECONCILIATION.md)):
- amount limits per transaction type and currency (`Settings → Approval limits`); for loan approval the limit cumulates per client exposure (decision D‑17);
- maker-checker: no self-approval of applications, journals, reversals or reconciliations;
- state checks with optimistic locking.

**Bootstrap:**
- `php artisan v1:install` creates the catalogue and the first platform owner ([`V1_OPERATIONS.md`](V1_OPERATIONS.md) §2).
- Institutions get their default roles when they are created.
- No seeder assigns roles to users.

**Spatie tables:** the Spatie permission tables (`roles`, `permissions`, `role_has_permissions`) are kept as they are. No V1 decision reads them.
