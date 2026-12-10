# Help Centre Architecture

## Components

- **Controller** `HelpCentreController`: handles help home, documentation search, article display, support page and outbound email.
- **Service** `HelpCentreService`: centralizes knowledge-base search, platform/tenant layout selection, administrator contacts and WhatsApp links.
- **Config** `microfinance_docs.php`: content catalogue; can be localized or migrated to a CMS later.
- **Config** `microfinance_support.php`: official contact details and privacy flags.
- **Views**: Tabler CSS classes, no external JavaScript dependencies except the browser's built-in print action.
- **Routes**: authenticated `/help` endpoints. Support POST has a `throttle:3,10` limit.

## Scope and design decisions

Documentation is visible to all signed-in users, but actual business modules remain controlled by existing tenant and role middleware. A user reading a guide does not gain permission to execute its actions. No privileged institution data is queried in the documentation views.

The only database query in this module reads public-for-support contact fields from active platform administrators, subject to configuration. Support email is routed server-side to a configured shared mailbox or, if absent, the first visible administrator email.

## Future extensions

- Institution-specific knowledge articles and role-filtered documentation.
- Help article versioning and multilingual content (English / Kiswahili).
- Support tickets, assigned agents, status, priorities, attachments and SLA tracking.
- WhatsApp Business API integration for inbound/outbound messaging, with consent and data-retention controls.
- Admin UI to edit contact details without modifying `.env`.
- In-app guided walkthroughs and searchable screenshots from the deployed system.

## Assumptions to verify in your app

1. `App\Support\TenantContext::id()` exists (as used by your existing Profile module).
2. Platform admin flag is `sys_users.is_platform_admin`.
3. User name/email are available on `Auth::user()`.
4. Existing layouts are `layouts.app` and `layouts.platform` and expose `@yield('content')`.
5. The `sys_users` table has `id`, `name`, `email`, and optional `phone`, `status` columns.
