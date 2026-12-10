# Staging acceptance tests

Use three separate accounts: (A) explicitly configured platform owner; (B) platform admin without owner status; (C) ordinary institution user. Prepare two institutions with users and branches. Back up before testing.

| Case | Action | Expected |
|---|---|---|
| Owner gate | B or C visits GET /platform/access | HTTP 403 or platform-admin middleware denial |
| Owner gate | A visits GET /platform/access | 200, institution directory |
| Tenant isolation | A opens role ID belonging to different tenant | 404 |
| Tenant isolation | A assigns role ID from different tenant | 404 |
| Tenant isolation | A opens user without membership in tenant | 404 |
| Role creation | A creates a custom institution role | sys_roles row with correct tenant_id, is_system=0 |
| Role scope | A assigns branch role without branch | Validation error |
| Branch scope | A assigns role to a branch not in tenant | 404 |
| Branch membership | A assigns branch role before assigning user to branch | Validation error |
| Branch membership | A assigns branch then branch role | branch_user_assignments + sys_user_roles rows scoped to tenant and branch |
| Protected owner | A tries generic Institution Owner role assignment | Validation error |
| Owner promotion | A promotes active member | tenant_users.is_owner=1 and Institution Owner sys_user_roles assignment |
| Owner demotion | A removes sole active owner | Validation error; owner unchanged |
| Owner sync | A clicks Synchronize owner role | Missing owner assignment added without duplicates |
| Permission isolation | A posts platform.* permission ID to tenant role | Validation error |
| Direct permission | A grants direct deny for user in one branch | sys_user_permissions effect=deny and branch_id scoped correctly |
| Branch removal | A ends branch assignment | ended_at set; branch-specific role and direct permission rows deleted |
| Role deletion | A tries deleting system role | Validation error |
| Role deletion | A tries deleting assigned custom role | Validation error |
| CSRF | POST/PUT/DELETE without token | HTTP 419 (web middleware) |
| Logging | A modifies role or ownership | platform.access.* notice in configured log |

**Not automated:** This package does not include an application-specific PHPUnit fixture schema. Run these cases against a staging copy of your real tables and existing `TenantAccess` authorization resolver; no unverified tests are claimed to pass.
