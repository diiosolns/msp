# Route issues identified in the supplied files

These are **observations from your uploaded route files**, not changes made to your application.

1. `tenant.php` registers `GET /approvals/{id}` **before** `GET /approvals/mine` and without `whereNumber`. Remove the two legacy registrations (`/approvals` and `/approvals/{id}`) above the `Route::prefix('approvals')` group. Keep the correctly constrained routes inside the group. This is the cause of `/approvals/mine` being treated as an ID.
2. `GET loans/approvals/history` is registered **after** the `Route::resource('loans/approvals', ...)->only(['index','show'])`. Move the literal `history` route before the resource route, or constrain the resource's `{approval}` parameter to numbers.
3. `GET users/role-assignments` and `GET users/direct-permissions` appear **after** `Route::resource('users', ...)` with a `{user}` show route. Move both literal GET routes before the resource registration, or constrain `{user}` to numeric IDs.
4. `GET loans/reschedules/create` is registered after the `loans/reschedules` resource, which already generates a create route. Remove the duplicate and keep the explicit POST/decision endpoints.
5. `accounting` resources and `accounting/journals/{journal}/reverse` are registered twice (original and 'Additional Routes' sections). Remove the duplicate section after confirming that the controllers are the same.
6. `POST loans/repayments` appears twice. Keep one registration.
7. Route names and permission codes are **not identical**. Example: `loans.write-offs.index` maps to permission `loans.write_offs.view`; middleware or policies must explicitly map them.
8. Your `web.php` includes `tenant.php` and `platform.php` inside `auth`, and those files each add their own `auth` middleware. This is redundant but not by itself an access vulnerability.

After editing:

```bash
php artisan optimize:clear
php artisan route:list --path=approvals -v
php artisan route:list --path=users -v
php artisan route:list --path=loans/approvals -v
```

The seeders **do not** make routes secure. Continue enforcing tenant context, branch scope, amount limits, maker-checker and permissions inside your controllers/services/policies.
