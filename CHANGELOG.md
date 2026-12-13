# Changelog

All V1 work is on `main` of diiosolns/msp through reviewed pull requests. Details, evidence and decisions are in `docs/V1_*.md`. The defect register and the decision list are in `docs/V1_WORKFLOW_MATRIX.md` §7–§8.

## [Unreleased] — Phase 9F: institution owner access and Access & Roles for the platform owner

**Fixed**
- *Access & Roles* was hidden from every platform user: the menu still checked the owner list removed by decision D-5. The menu (sidebar and apps menu) now follows `platform.access.view`, so the Platform Super Administrator sees it again.
- Owners set through *Platform Users > Institution memberships* had the owner flag but not the **Institution Owner** role. Every owner path (registration, Platform Users memberships, Access & Roles ownership) now goes through `InstitutionOwnerProvisioner::syncOwnerRole`: granted when ownership is set, removed when it is cleared. Migration `2026_12_22_000001_v1_owner_role_backfill` grants the role to existing active owners (additive, idempotent).
- 403 "You are not an active member of this institution" on a host registered as another institution's custom domain: the refusal now names the host, the institution it belongs to and the main application address. New `CENTRAL_DOMAINS` (comma separated) lists extra hosts of the shared application; those hosts, and the APP_URL host, can no longer be registered as an institution domain.

**Added**
- *Access & Roles > Roles & permissions* (`platform.access.catalogue`): platform roles with their codes and holders, the institution role templates with assignment counts, and the full permission catalogue by module with the roles that include each code (filterable).
- *Access & Roles > Institutions & users*: find any institution user by name or email and open their access page (roles, ownership, branches, allow/deny overrides).
- Institution side, *Users > user page*: an **Access rights** panel shows the user's roles, direct allow/deny rules and **effective permissions** (by module, with the branches where each applies). Owners and administrators holding `users.assign_roles` / `users.grant_permissions` assign and revoke roles and allow/deny rules there (same rules as before: no self-changes, owners not overridable, delegation limits). *Users & Access* in the menu now lists Roles, Role Assignments, Permission Rules and Permission Catalogue.
- Platform user page: an *Access* column with the roles held in each institution and a *Manage access* link.

**Tests:** `tests/Feature/V1/OwnerAccessAndRoleManagementTest.php` (8 tests), `TenantOwnerUserAccessTest.php` (5 tests). Route matrix regenerated.

## [Merged, PR diiosolns/msp#15] — Phase 9E: institution form lists and automatic owner account

**Changed**
- Platform *Register Institution* / *Edit Institution* and self-registration (`/register`) choose **type** (Microfinance Institution, SACCO, Lending Company, Other Financial Institution), **country**, **currency** and **timezone** from lists (`App\Support\InstitutionOptions`); values outside the lists are refused. On edit, a value saved before 9E stays selectable as "(current)". Self-registration falls back to TZ / TZS / Africa/Dar_es_Salaam when a client sends none.
- Registering an institution on the platform now creates its **owner account** in the same transaction (owner name, email, phone): active `is_owner` membership plus the "Institution Owner" role, and a set-password link emailed to the owner. An existing institution user with that email is made owner instead; platform accounts are refused. The edit page shows the owner read-only. Self-registration uses the same `InstitutionOwnerProvisioner`.

**Tests:** `tests/Feature/V1/InstitutionRegistrationTest.php`; `PlatformOnboardingBillingTest` registers the owner with the institution. No migration.

## [Merged, PR diiosolns/msp#14] — Phase 9D: profile photos, institution logo and branding (D‑39)

**Added**
- Profile photo upload, replace and remove on My Profile; initials when there is none (V1‑D104). Migration `2026_12_21_000001_v1_profile_photo`.
- D‑39: the theme panel became **Institution branding**: accent colour, font, grey tone and corner radius chosen once by an administrator (`tenant.settings.update`) for the whole institution; layout options removed; light/dark stays personal; platform pages keep the standard look.

**Fixed**
- V1‑D105: institution logos (and photos) are served by the application from private storage, so they show without `storage:link` or a matching `APP_URL`; the logo appears at the top of the menu.
- V1‑D106: the sidebar shows the same institution and role as the navbar (no more "No Role Assigned" for owners) and keeps its menu on My Profile.
- V1‑D107: duplicate success message on My Profile.

## [Merged, PR diiosolns/msp#13] — Phase 9C: owner decisions D‑40…D‑43 and setup guides

**Added**
- Setup guides with progress: the institution's *Setup Guide* (`/setup`, 17 steps, shown on the dashboard until complete), the platform's *Platform Setup* (`/platform/setup`, 11 steps, with every institution's percentage) and each institution's guide for platform staff (`/platform/tenants/{id}/setup`). Steps are ticked automatically from records, show who does them and link to the screen where they are done.

**Changed**
- D‑40: plan limits block by default (`MF_QUOTA_ENFORCEMENT=block`); reactivating a staff member counts as an addition; records already above the limit are kept and stay editable (grandfathered); additions are serialised per institution.
- D‑41: the daily overdue, penalty and savings accrual tasks run for every active institution under the system identity *System (scheduled tasks)*, which holds only the running task's permission and cannot sign in or be edited. The `scheduler.*` opt-in settings were removed. **Upgrade note:** tasks start running for every active institution after `migrate`.
- D‑42: the sign-in limit is keyed by email and IP (`throttle:login`, 5 a minute), with a per-IP ceiling `MF_LOGIN_PER_IP_PER_MINUTE` (default 60).
- D‑43: the automatic retry policy is confirmed; staff with `notifications.retry` may resend a message whose delivery is unknown after confirming they checked the provider log and giving a reason (audited as `communications.message.resent_unknown`).

**Migration:** `2026_12_20_000001_v1_system_identity` (adds one `sys_users` row).

## [Merged, PR diiosolns/msp#12] — Phase 9B: owner decisions D‑4, D‑5, D‑17, D‑44, D‑46

**Changed**
- D‑5: platform staff reach only what their platform roles grant. Every platform route declares one `platform.*` code (`config/platform_route_permissions.php`); five platform roles (Platform Super Administrator, Platform Administrator, Platform Billing Manager, Platform Support Agent, Platform Security Auditor); the `is_platform_admin` flag alone opens nothing. **Upgrade step:** `php artisan v1:platform-role <owner email> --role="Platform Super Administrator"`.
- D‑17: loan approval limits cumulate per client exposure (open principal plus approved, undisbursed loans, plus the amount approved). Level *n* may still approve less than level *n‑1*.
- D‑4: self-registration always creates a `pending` institution; the `active` value of `MF_SELF_REGISTRATION` was removed. Approval by platform staff completes onboarding.

**Added**
- `php artisan v1:platform-role` and a *Platform roles* card on the platform user screen (assignment audited in `sys_platform_audit_events`; no self-change, no escalation, the last Super Administrator is protected). `v1:platform-admin --role=…`.
- D‑44: `php artisan v1:legacy-ledger` lists pre-V1 journals and unbacked balances; `--prepare` drafts one opening journal per account for maker-checker review. A posted savings opening journal adds an `opening_balance` transaction and makes the account usable. Pre-V1 rows are never changed.
- Migration `2026_12_19_000001_v1_platform_permissions` (new table `sys_platform_audit_events`, new platform codes `platform.access.*`, `platform.tenant_accounting.*`, and the platform roles; no assignment).

**Documented**
- D‑46: period close keeps the manual reconciliation checklist (`V1_OPERATIONS.md` §8.4). New procedure for pre-V1 balances (§8.8).

## [1.0.0-rc.1] — Phase 9: installation and handover (this release candidate)

**Added**
- `php artisan v1:install`:
  - preflight (`--check`): PHP, extensions, environment, storage, database engine and version;
  - migrations, reference data and the first platform owner;
  - the password is read interactively, from a 0600 `--password-file`, or from `--password-stdin`. There is no default password and no demo data;
  - refuses a database that already holds institution data.
- `v1:platform-admin` accepts `--password-file` and `--password-stdin`.
- `tools/v1/backup.sh` and `tools/v1/restore.sh`: checksummed backups, and restores verified by fingerprint. `tools/v1/build_release.sh`: a clean release archive with a content scan and a boot test.
- `docs/V1_OPERATIONS.md`: install, cPanel upgrade, queue/scheduler, backup/restore, schema conversion, monitoring, reconciliation training, period cut-off, carry-forward, incident recovery and rollback. `docs/V1_RELEASE_HANDOVER.md`.
- In-app help: a *Reconciliation and period close* guide; two-factor sign-in steps; updated banking, accounting, payments and security guides.
- The `VERSION` file.

**Fixed**
- V1‑D99: icons were invisible everywhere (the icon stylesheet was never loaded). They are now generated from the Tabler SVGs for the 51 icons in use: 31.6 KB, 3.1 KB gzipped.
- V1‑D100: every response started with a newline (blank line before `<?php` in `routes/web.php`).
- V1‑D102: the sidebar said "No Role Assigned" for institution owners.
- V1‑D103: every install printed "Skipped settings defaults". `MicrofinanceSettingsSeeder` wrote to a `settings` table that does not exist, and no code reads those values. The seeder and its unused config block were removed.

**Removed (V1‑D101)**
- four duplicate development seeders that violated PSR‑4;
- the broken `PermissionCatalogSeeder`;
- 18 unrouted controllers and `ScopedRecords`;
- 47 unrendered views and partials;
- a stray zip file under `resources/views`.

## Phase 9 (defect register closure) — PR diiosolns/msp#10, merge `93fe9eec`
- TOTP two-factor sign-in with recovery codes (V1‑D10).
- Record-tenant check before validation (V1‑D96).
- Separate throttle counters (V1‑D97).
- Exact money text everywhere (V1‑D29).
- 77 scaffold views removed.
- `maatwebsite/excel` and the abandoned `phpoffice/phpexcel` removed.
- Opt-in, reversible `v1:seed-residue`.

## Phase 8 — PR diiosolns/msp#9, merge `ddd5d59b`
- Scheduler and database queue: notification dispatch with retry and backoff; opt-in overdue, penalty and interest tasks recorded in `sys_scheduled_task_runs`.
- Provider callbacks: signed and idempotent.
- Institution setup, plan quotas, reports, notifications, support and audit completed.
- Every route swept for access and tenant isolation.

## Phase 7B — PR diiosolns/msp#8, merge `1d3d947c`
- Interface: trimmed layout assets (ordinary pages 16 → 8 requests, 2.26 → 0.99 MiB), loading and submit-pending feedback, consistent hierarchy on the financial screens.

## Phase 7 — PR diiosolns/msp#7, merge `9c2984ec`
- Savings lifecycle: opening with a checker, deposits and withdrawals through settlement, holds, interest accrual and capitalisation, reversal and closing.

## Phase 6 — PR diiosolns/msp#6, merge `3cb2f64c`
- Loan lifecycle: account and schedule from approval, disbursement settlement, repayments and reversal, overdue, penalties, rescheduling, write-off and recovery, all posted to the GL.

## Phase 5 — PR diiosolns/msp#5, merge `8f39fa24`
- Trusted settlement handoff and domain journals.
- Provider reconciliation and bank reconciliation with independent approval and signed export.

## Phase 4 — PR diiosolns/msp#4, merge `114280ca`
- Client KYC lifecycle, appraisal, and unified loan decisions with levels, limits and maker-checker.

## Phase 3 — PR diiosolns/msp#3, merge `ff637a86`
- One permission resolver.
- Catalogue reconciliation.
- Route duplicates and ordering fixed.
- Persona access matrix.

## Phase 2 — PR diiosolns/msp#2, merge `c5f3ab08`
- InnoDB, keys and indexes through a resumable, audited upgrade.
- Exact money arithmetic.
- Rollback proven after injected failures.

## Phase 1 — PR diiosolns/msp#1, merge `bc7c4b74`
- Reproduction, workflow matrix and defect register.
