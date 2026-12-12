# Changelog

All V1 work is on `main` of diiosolns/msp through reviewed pull requests. Details, evidence and decisions are in `docs/V1_*.md`. The defect register and the decision list are in `docs/V1_WORKFLOW_MATRIX.md` §7–§8.

## [Unreleased] — Phase 9B: owner decisions D‑4, D‑5, D‑17, D‑44, D‑46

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
