# Route issues identified before V1 — status

This file listed route problems found in the supplied route files before V1. All of them were fixed in Phase 3 (defects V1‑D03, V1‑D04 and V1‑D05) and are guarded by `RouteInventoryTest` and the regenerated route table [`v1/ROUTE_TABLE.md`](v1/ROUTE_TABLE.md): 0 shadowed routes, 0 overwritten names, 0 order-captured literals, 0 missing handlers, 0 non-catalogue permission codes.

| # | Original issue | V1 status |
|---|---|---|
| 1 | `GET /approvals/{id}` captured `/approvals/mine` | legacy registrations removed. The `approvals` group registers `mine`, `history` and `export` before `{application}` |
| 2 | `loans/approvals/history` after the resource | literal route registered first; `{approval}` constrained to digits |
| 3 | `users/role-assignments` and `users/direct-permissions` after `users/{user}` | literal routes first; `{user}` constrained to digits |
| 4 | duplicate `loans/reschedules/create` | one registration |
| 5 | accounting resources and `journals/{journal}/reverse` registered twice | duplicate section removed |
| 6 | `POST loans/repayments` twice | one registration (`LoanRepaymentEntryController`) |
| 7 | route names differ from permission codes | each route declares its catalogue code (`tenant.permission:<code>`); the route table maps route → code |
| 8 | redundant `auth` middleware in included route files | harmless; kept |

**Changed in Phase 9:**
- the unrouted `LoanApprovalController` import and 18 other unrouted controllers were removed;
- `routes/web.php` no longer starts with a blank line, which had been sent before every response (V1‑D100).

To check after a deployment:

```bash
php artisan optimize:clear
php artisan route:list --path=approvals
php artisan route:list --path=loans/approvals
php artisan route:cache && php artisan route:clear     # must succeed: no duplicate names or closures
```
