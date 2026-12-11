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
