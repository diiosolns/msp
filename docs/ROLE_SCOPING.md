# Authorization and scope rules

- `sys_permissions`: global permission catalogue (no tenant_id).
- `sys_roles`: institution-owned roles; `tenant_id` cannot be NULL.
- `sys_role_permissions`: role grants, each row must carry the same tenant_id as its role.
- `sys_user_roles`: **not automatically populated**; assign only after verifying `tenant_users` membership, tenant ID and branch assignments. `branch_id = NULL` should mean institution-wide only if your authorization service explicitly implements that policy.
- `sys_user_permissions`: **not automatically populated**; direct `effect` values must match your actual resolver (e.g. allow/deny). A deny must override grants if your resolver is designed that way.
- Institution owner is a tenant-scoped role, not a platform administrator. Its permission grants alone do not confer cross-branch visibility unless `TenantAccess` and your queries enforce owner scoping.
- `scope` values are configurable (`MF_ROLE_TENANT_SCOPE`, `MF_ROLE_BRANCH_SCOPE`) because the supplied SQL does not establish an enum or the resolver's accepted values.
- Approvals need independent amount limits, maker-checker restrictions and state checks. This seeder deliberately does not create approval limits.
- Platform roles are optional and use existing Spatie tables only when `role_has_permissions` already exists. If `platform.admin` middleware uses flags instead of Spatie, configure that separately; seeding roles does not change middleware.
- Do not delete or convert existing Spatie tables without checking other application code.
