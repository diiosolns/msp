# V1 Release Acceptance — Phase 8 (Phase 9 closure in §9)

Phase 8 walked the remaining workflow rows through their real HTTP and browser entry points:
- tenant setup and domains, the initial owner, branches and staff assignments;
- settings, the scheduler, billing, quotas, reports, notifications, support, audit and dashboards.

It also added the missing schedules, swept every state-changing route, reconciled control totals, and repeated the Phase 5 reconciliation cases and the Phase 7B interface cases in a browser.

Defects found and fixed are V1‑D85…D96, and the decisions are D‑40…D‑44, in [`V1_WORKFLOW_MATRIX.md`](V1_WORKFLOW_MATRIX.md). Operator steps are in [`ADMIN_SETUP.md`](ADMIN_SETUP.md#scheduler-workers-and-callbacks-phase-8).

## 1. Environment

| Item | Value |
|---|---|
| Code | branch `release/v1-phase-08` from `main` 1d3d947c (Phase 7B merge) |
| Runtime | PHP 8.4, Laravel 13, MariaDB 10.11 (InnoDB), Chromium through Playwright |
| Databases | `msp_test` (suites); `msp_upgrade` (sanitised pre-V1 export); `msp_p8` (that export upgraded with every migration); `msp_ui_staging_test` (staging, built through the screens) |
| Data | synthetic users `*@example.test` and synthetic clients only. Mail `array`; SMS and HTTP providers are faked. No real provider was contacted and no settlement was fabricated |

## 2. Route sweeps (every route, not a sample)

| Sweep | What it proves | Result |
|---|---|---|
| `TenantIsolationTest` (replaces the release placeholder that was always *incomplete*) | The P5X owner aims every tenant route with a record parameter at institution P5's ids. Bodies are filled until validation passes, so the request reaches the record lookup | **215** cross-tenant calls refused (403/404); every table's `CHECKSUM` unchanged. 3 routes carry no record id (`reports.download`, `permissions.show`, `compliance.show`) |
| `StateChangingRouteGuardTest` | every POST/PUT/PATCH/DELETE except the 12 public ones (sign-in, reset, contact, locale, signed callbacks) | guest **271** calls, all refused or sent to sign-in; member with no role **174**, all 403/404; owner who is not a platform admin **89** platform calls, all 403/404. No 500, no table changed |
| GET probe (`tools/v1/runtime_probe.php`, `msp_p8`) | every GET route for 6 personas, with its real ids | no 5xx; no rendered page has a dummy `href="#"` action (new `dummy_links` count). Owner 191×200 / 81×403 (permission-gated). Branch Manager 85×200, Loan Officer 56×200, Collections Officer 31×200. Platform admin 303×200. Guest 13×200 / 310×302 |
| `RouteInventoryTest` | the committed route matrix matches the runtime routes | `docs/v1/route_role_matrix.json` regenerated (594 routes) |

**Not changed on purpose:** 77 scaffold views with `href="#"` buttons, such as `settings.*`, `reports.loans.*`, `users.roles.*`, `profile.*`, `notifications.show` and `savings.deposits.create`.
- No route or controller renders them; the controllers render other views, such as `auth.profile.show` and `savings.transactions.create`. The probe and the sweeps both confirm this.
- Of the 78 views containing `href="#"`, the only rendered one, `branches.show`, keeps `#` only on its dropdown toggle.
- They are listed as V1‑D95 and left in place, because deleting them is a code-cleanup decision rather than a defect fix.

**Read-only registers remain read-only:**
- audit and security events;
- notification delivery logs and webhook events;
- sign-off evidence and export history.

## 3. Scheduler, workers, retries, callbacks

| Case | Evidence | Result |
|---|---|---|
| Schedules registered with overlap protection | `SchedulerCommunicationsTest` | `communications:dispatch` every 5 minutes, 500 a run (lock 10 min, background); every task due on a 5-minute boundary for a `*/5` cPanel cron; `loans:refresh-overdue` 01:10, `loans:assess-penalties` 01:40, `savings:accrue-interest` 02:10 (locks 120/120/180 min) |
| Institution opt-in, run-as staff member, skip reasons (Phase 8; replaced by the system identity in Phase 9C, D‑41) | same | an institution that has not opted in, has no run-as user, an inactive user or is itself inactive is skipped and the reason recorded in `sys_scheduled_task_runs`; the run uses that user's permissions and audit trail; the previous signed-in user is restored |
| Interrupted run | same | a `running` row left by a killed process is marked `interrupted` by the next run |
| Savings accrual, two institutions | same | 200.0000 over 10 days for the opted-in institution, none for the inactive one; a rerun adds nothing |
| SMS 5xx → retry with backoff → failed | same | 503 retried after 5 then 15 minutes, `failed` after 3 attempts; a 422 rejection fails at once; a timeout fails without a resend, because it may have been delivered; connection refused (never sent) is retried |
| Stale claim, held institution, single claim | same | a message a killed worker left `processing` for over 15 minutes is failed as "delivery is unknown" (not resent: it may have gone out); a fresh claim is left alone; messages of a suspended institution stay queued; two dispatchers never claim the same message |
| Provider callback | same | `POST /api/v1/communications/webhooks/sms` without a session: bad HMAC → 401, signed → delivered |
| Failed queue job | same + browser | a job that fails through a real worker lands in `sys_failed_jobs`, shows on the platform screens, and *Retry* requeues it once |

## 4. Remaining modules walked through HTTP

`PlatformOnboardingBillingTest`, `Phase8RegressionTest`, and earlier phases' suites:
1. A plan is created; then an institution (status `pending`, default roles provisioned).
2. A domain is added; then a platform user, made the owner.
3. The institution is activated and subscribed to the plan.
4. Invoice total 177 000.0000 (with tax), a payment, status `paid`, then reversal and void.
5. Show pages return 200; the owner dashboard opens.
6. Quotas:
   - in `report` mode the plan's 3-branch limit is shown on the usage page and is not enforced;
   - in `block` mode the 4th branch is refused (D‑40).

**Reports:**
- every money summary is per currency;
- the regulatory return has one line per currency;
- CSV, XLSX and PDF exports carry a `Currency` column (V1‑D30, V1‑D90).

**Support and contact forms:** checked; the existing rate limits and CSRF protection apply.

## 5. Browser acceptance (Chromium, `msp_ui_staging_test`, branch preparer and checker accounts)

The staging data is rebuilt before each script, because the scripts approve records. `APP_URL` must be the served address, so that the host is treated as the central domain. Start the server with:

```
APP_URL=http://127.0.0.1:8077 DB_DATABASE=msp_ui_staging_test APP_DEBUG=false SESSION_DRIVER=file \
  CACHE_STORE=file QUEUE_CONNECTION=sync MAIL_MAILER=array php artisan serve --port=8077
```

| Script | Cases | Result |
|---|---|---|
| `tools/v1/ui/reconciliation_acceptance.mjs` (Phase 5 cases repeated) | **Provider:**<br>• P1: open exception blocks submit; forced submit refused<br>• P2: preparer builds through the form; matched, 0 exceptions<br>• P3: preparer cannot approve own (button hidden; forced POST 403)<br>• P4: branch‑2 accountant gets 404<br>• P5: branch manager approves on a double click, approved once; signed CSV shows 0.0000 and `approved`<br><br>**Bank:**<br>• B1: CHQ‑100 outstanding; submitted<br>• B2: preparer approval 403<br>• B3: branch‑2 404<br>• B4: independent accountant approves on an iPhone 13 (no sideways overflow); DEP‑200 cleared once, CHQ‑100 not cleared<br><br>**Recovery:** stale second approval 409 | **17/17** |
| `tools/v1/ui/acceptance.mjs` (Phase 7B cases, on the repaired layouts) | delayed bar, downloads, new tab, back/forward, offline submit and recovery, invalid form focus, keyboard submit, one POST on repeated submit, confirmation only after the server, approval pending label, reduced motion, 390 px tables, Tom Select once, widgets, platform charts, JavaScript disabled | **28/28** |
| `tools/v1/ui/phase8_acceptance.mjs` (new; repaired workflows) | branch page Edit/Assign real and branch preselected; settings refusal keeps input with the error beside the field, then double-click Save sends one request; portfolio CSV names the currency on every row; phone layout of branch, settings, assignment and report pages; a probe job fails through a real worker and *Retry* on a phone requeues it once | **14/14** |

**Two findings came from the browser runs:**

1. The login route allows 5 sign-ins a minute per IP (`throttle:5,1`, unchanged since release). The scripts now wait out a 429 response, and the limit itself is decision D‑42 (Phase 9C: now keyed by email and IP).
2. A refused settings save threw away what had been typed, and the field showed no error of its own. This was fixed as V1‑D89.

## 6. Install paths, tenants, concurrency, interruption

| Case | Evidence | Result |
|---|---|---|
| Fresh install | `FreshInstallTest` | all InnoDB, catalogue seeded, no financial rows; route matrix current |
| Upgrade from the production export | `tools/v1/upgrade_rehearsal.sh msp_upgrade` | **REHEARSAL PASSED**: two interruptions then resume; InnoDB 126, FKs 249; restore from backup leaves 0 differences |
| Original data preserved | new `tools/v1/original_columns_check.sh`: per table, MD5 over the source's own columns and rows | **118 tables unchanged**. Rows appended only to `migrations` (+7), `sys_permissions` (+17), `sys_role_permissions` (+245) and `sys_user_permissions` (+2: Phase 3's legacy-grant mapping for user 7). The 40 whole-table fingerprint differences are the added columns and tables |
| Multiple tenants, two branches | fixtures P5 (HQ + Branch Two) and P5X, the sweeps, browser branch‑2 404s | isolated |
| Concurrency | earlier phases' two-process tests (receipts, closure, savings withdrawals, approvals) + single notification claim | pass in the MariaDB suite |
| Interrupted jobs | scheduler `interrupted` row, notification stale-claim recovery, rehearsal interruptions, failed-job retry | pass |

## 7. Control totals after upgrade (`php artisan v1:control-totals`, `msp_p8`, as of 2026‑12‑12)

The command is read-only. For each institution, branch and currency it compares:
- loan principal outstanding (open loans) with the GL account mapped to `loan.disbursement` (debit side);
- savings ledger balances with the GL account mapped to `savings.deposit` (credit side);
- the posted trial balance;
- journals that are not posted.

| Institution | Branch | Currency | Loan principal | Savings ledger | GL comparison | Trial balance (posted) | Journals not posted |
|---|---|---|---|---|---|---|---|
| TENANT-0001 | 1 | TZS | 100 000.0000 (1) | 100 000.0000 (1) | no GL mapping | none posted | 1 `active` (legacy), 100 000.0000 |
| TENANT-0002 | 2 | TZS | 200 000.0000 (1) | 200 000.0000 (1) | no GL mapping | none posted | 1 `active` (legacy), 200 000.0000 |
| TENANT-0003 | 3 | TZS | 300 000.0000 (1) | 300 000.0000 (1) | no GL mapping | none posted | 1 `active` (legacy), 300 000.0000 |
| institution 4 | — | — | none | none | — | none | none |
| institution 5 | 4 | TZS | none | none | — | 10 000 000.0000 Dr = 10 000 000.0000 Cr, balanced | none |

Raw totals were compared before and after the upgrade: loans, savings, journal lines and payment transactions per institution, branch and status. They are **identical** in `msp_upgrade` and `msp_p8`.

**Six sub-ledger versus GL comparisons cannot be made** (tenants 1–3), for two reasons:
- those institutions have no GL mapping;
- their only journals carry the pre-V1 status `active`, which no V1 code writes or posts.

Both are data decisions for the owner (D‑7, D‑33, D‑44); nothing was rewritten. The suite case `test_control_totals_agree_after_real_workflows` proves the comparison reports **agrees** once loans and savings run through the V1 screens with mappings in place.

## 8. What prevents sign-off

1. **Provider settlement (D‑1).** No real SMS or payment provider, and no sandbox credentials. Callbacks, retries and reconciliation were proven with signed fakes and the manual confirmation source only.
2. **Production control totals (D‑44).** Tenants 1–3 need GL mappings and a decision on their legacy `active` journals and unbacked balances (D‑7, D‑33) before the sub-ledger and GL can be compared.
3. **Owner confirmations of the implemented defaults:**
   - quota mode (D‑40), scheduled tasks (D‑41), the login throttle (D‑42) and the notification retry policy (D‑43): decided and implemented in Phase 9C (block with grandfathering; every active institution under a system identity; email + IP; policy confirmed and staff may resend an unknown delivery);
   - the decisions from earlier phases still open in §8 of the matrix.
4. **Deployment:**
   - host cron for `schedule:run`, a queue worker under a supervisor, and `SMS_WEBHOOK_SECRET`;
   - production deployment and tagging need separate instructions.

## 9. Phase 9: defect register closure

Branch `release/v1-phase-09` from `main` ddd5d59b (Phase 8 merge, PR diiosolns/msp#9). Same environment as §1; `msp_ui_staging_test` was not rebuilt (no browser run in this phase).

| Defect | Change | Proof |
|---|---|---|
| V1‑D10 | `TwoFactorService` (RFC 6238, SHA-1, 6 digits, 30 s, ±1 step; encrypted secret; single-use step and recovery codes under row lock), login challenge, profile enrolment/disable/regenerate behind password confirmation | `TwoFactorAuthenticationTest` (5): RFC vectors 287082/081804/005924; enrolment; replay refused; recovery code once; expiry; lock after 5; suspended login; disable needs a code |
| V1‑D12, V1‑D95 | dead group-member *Remove* form and 77 unrendered views removed | `Phase9RegressionTest::test_views_only_reference_existing_routes`; `view:cache` OK; probe `dummy_links` 0 |
| V1‑D13 | `ScopedRecords::tenantId()` from `TenantContext` | `test_scoped_records_use_the_resolved_tenant` |
| V1‑D20 | `composer remove maatwebsite/excel`; `composer update` within constraints (83 packages; Laravel 13.35 → 13.46) | `composer audit`: no advisories; all three suites pass |
| V1‑D24, V1‑D47 | `v1:seed-residue` (list / `--apply` / `--revert`) | `test_seed_residue_is_listed_deactivated_audited_and_reverted`; on a disposable copy of `msp_p8`: 2 rows listed (fee 1, KYC requirement 1 of tenant 1), applied, re-apply no-op, reverted |
| V1‑D29 | `Money::text` for 152 view calls; `Decimal` for 14 arithmetic ones | `test_money_text_is_exact` (incl. `99999999999999.9950` → `100,000,000,000,000.00`); no `(float)` cast in views |
| V1‑D96 | `EnsureTenantRecord` (`tenant.records`) on tenant and API groups | `TenantIsolationTest` (first empty-body request refused on all 215 record routes), `test_record_ids_are_checked_before_validation` |
| V1‑D97 | route-name prefix on all 32 numeric throttles; named limiter for the two-factor step | `test_numeric_throttles_do_not_share_a_counter` |
| V1‑D98 | sweep and middleware share `config/record_parameters.php` (`users/{user}` → `tenant_users`) | sweep tests |

Results:
- SQLite 142 tests (24 passed, 118 skipped); MariaDB 142 (141 passed, 1 skipped, 5 152 assertions); MariaDB with `route:cache` + `config:cache` the same.
- Upgrade rehearsal on `msp_upgrade`: REHEARSAL PASSED, original rows unchanged, restore 0 differences.
- GET probe on `msp_p8`: no 500; 200 counts per persona unchanged (Owner 191, Branch Manager 85, Loan Officer 56, Collections Officer 31, Platform admin 303).

What still prevents sign-off is unchanged from §8, except that the D‑3 dependency item is closed. The owner should also confirm D‑45 (two-factor optional) and decide whether `v1:seed-residue --apply` runs on production (D‑7).
