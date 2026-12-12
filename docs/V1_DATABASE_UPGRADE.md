# V1 database compatibility and safe upgrade (Phase 2)

This is the runbook and evidence for the Phase 2 database work: what differs between the production
database and a fresh install, what the upgrade changes, how it was rehearsed, and what still needs an
owner decision. Rows are never updated or deleted by the upgrade.

## 1. What was compared

| Source | How |
|---|---|
| Production (masked dump, MariaDB 11.4.13 → restored on 10.11.14 as `msp_upgrade`) | `information_schema` via `SchemaInspector` |
| Fresh install of the release migrations (`msp_empty`) | same, frozen in `database/schema/v1_release_schema.json` (`php artisan v1:schema-snapshot`) |
| Fresh install on a server whose `default_storage_engine` is MyISAM (`msp_fresh_myisam`) | reproduces how production was built |
| Models, services, seeders | model `$casts` against column types and scales; reference columns against unique keys; status/effect/scope values against the values the code writes (`config/v1_upgrade.php`) |

`php artisan v1:schema-audit` runs every check below. Each finding has a check name, severity, table,
subject, row count and up to 50 sample ids. With `--persist` the findings are stored in
`sys_db_upgrade_findings` (status `open`, `reviewed_by`, `reviewed_at`) for review.

| Check | Production before | Production after upgrade | Fresh install |
|---|---|---|---|
| `engine` (non-InnoDB tables) | **62 blocker** | 0 | 0 (was 115 on a MyISAM-default server) |
| `hash_index` (`USING HASH` long uniques) | **24 blocker** | 0 | 0 |
| `index_too_long` (> 3072 bytes, InnoDB DYNAMIC) | 0 | 0 | 0 |
| `missing_foreign_key` | 249 warning | 0 | 0 |
| `foreign_key_type` (type, unsigned, collation, parent index) | 0 | 0 | 0 |
| `orphan_rows`, `cross_tenant_parent` (all 249 constraints) | 0 | 0 | 0 |
| `duplicate_unique_key`, `duplicate_reference` | 0 | 0 | 0 |
| `missing_column`, `column_type`, decimal precision/scale | 0 | 0 | 0 |
| `column_nullability` (`report_exports.tenant_id`: release NOT NULL, production NULL) | 0 (V1 adopts NULL) | 0 | 0 (now nullable) |
| production-only indexes (9) | present; V1 adopts them | present | added |
| `migration_ledger` (`add_foreign_keys` recorded, 0 FKs) | 1 warning | 0 | 0 |
| `unenforced_reference` (reference columns with no unique key) | 17 info | 15 info | 15 info |
| `unexpected_value` (status/effect/scope never written by code) | 11 warning | 11 warning | 0 |
| `seed_like_value` (factory text such as `Provider 1`, `SYS_PE-0001`) | 54 warning | 54 warning | 0 |
| `inexact_money_column` (float/double on money names) | 0 | 0 | 0 |

The MariaDB configuration used for the index checks: `innodb_default_row_format=dynamic`,
`innodb_large_prefix` implied (3072-byte keys), utf8mb4 (4 bytes per character). The production
long uniques (e.g. `loan_accounts(tenant_id, loan_number)`, 8 + 255×4 bytes) only became `USING HASH`
because MyISAM keys are limited to 1000 bytes; as InnoDB BTREE they fit.

### Suspect rows for review (not changed)

The 54 `seed_like_value` and 11 `unexpected_value` findings are the same rows: ids 1–3 of most tables
(tenants 1–3) were created by model factories — `Effect 1..3` in `sys_user_permissions.effect`,
`Scope 1..3` in `sys_roles.scope`, status `active` on ids 1–3 of `loan_repayments`, `loan_disbursements`,
`savings_transactions`, `pay_transactions` and `acc_journal_entries`, names like `Provider 1`. The real
institutions are tenants 4 and 5. These rows are reported only: they are not deleted, re-linked or
re-statused (defect V1‑D24, decision D‑7). They pass every constraint, so foreign keys were added.

## 2. What changed

| Change | Where |
|---|---|
| Connections default to InnoDB (`DB_ENGINE`, default `InnoDB`) so a server default of MyISAM can no longer build a non-transactional install. A fresh install on a MyISAM-default server previously **failed** at `2026_11_19_000001_add_journal_workflow_controls` (1071, key too long). | `config/database.php` |
| `mariadb` driver treated like `mysql` everywhere (11 checks; it previously broke the KYC migration and skipped InnoDB guards in journals, cashbox and master data) | `App\Support\Database\MySqlFamily` |
| Forward, resumable migration `2026_12_11_000001_v1_database_compatibility` | `App\Services\Database\SchemaUpgrader` |
| Model casts on all 89 mis-cast DECIMAL columns: `decimal:2` → the column scale (`decimal:4` for money, `decimal:8` for rates). No stored value had more than two decimals, so nothing was lost before the fix. | `app/Models/**` |
| Exact arithmetic (`App\Support\Money\Decimal`, brick/math) instead of floats in penalties, recoveries, write-offs, disbursement/account checks, appraisals, schedule replacement and generation, cashbox, platform journals, report and dashboard totals. Journal lines with a fifth decimal are rejected instead of silently truncated. | `app/Services/**` |
| Concurrent-uniqueness keys the application already assumed: `acc_expenses(tenant_id, expense_number)`, `acc_expense_categories(tenant_id, code)`, `pay_refunds(tenant_id, refund_reference)` | `SchemaUpgrader::EXTRA_INDEXES` |
| Commands: `v1:schema-snapshot`, `v1:schema-audit`, `v1:schema-upgrade`, `v1:fingerprint` | `app/Console/Commands/V1*` |

### The upgrade, step by step

Order: engines → column alignment → indexes → foreign keys. Each operation is one step:

1. decided from the **live** schema (not from history), so a rerun only does what is missing;
2. checkpointed in `sys_db_upgrade_steps` (`started` → `completed`/`failed`/`skipped`, attempts, SQL, run id);
3. verified in `information_schema` after the statement; a step that does not produce its post-condition fails.

- **Engine**: one `ALTER TABLE … DROP INDEX x, ADD UNIQUE INDEX x (…) USING BTREE, …, ENGINE=InnoDB` per
  table, so a table is never left without its unique key. Skipped with a blocker finding if the key has
  duplicates or would exceed 3072 bytes.
- **Columns**: `report_exports.tenant_id` → NULL (platform-wide exports; production already NULL).
- **Indexes**: every release index plus the 9 production-only and 3 uniqueness keys, if absent. A unique
  index whose data has duplicates is skipped with the duplicate ids as a finding.
- **Foreign keys**: added only if both tables are InnoDB, types/collations match, the parent has a usable
  index, there are no orphans and no cross-tenant parents. Otherwise skipped with findings. Production: all
  249 passed.

MariaDB commits each DDL statement on its own. If the process dies between a statement and its checkpoint,
the step stays `started`; the next run sees the change in the live schema, does nothing for it, and marks
it `completed` ("verified on resume"). `down()` is intentionally a no-op: the upgrade never returns tables
to MyISAM or drops constraints.

## 3. Production upgrade procedure

1. Maintenance mode; stop queue workers and cron.
2. Backup: `mariadb-dump --single-transaction --routines --triggers --hex-blob <db> > backup.sql`; record its sha256. Keep it off the web root and out of Git.
3. `php artisan v1:fingerprint --output=storage/app/private/v1-upgrade/before.json`
4. `php artisan v1:schema-audit --persist` — review blockers. Production today has none.
5. `php artisan migrate --force` (≈12 s on the production copy; tables are small).
   If it stops, run it again: it resumes. `v1:schema-upgrade --force` applies the same steps outside a migration.
6. `php artisan v1:fingerprint --output=…/after.json` and
   `php artisan v1:fingerprint --compare=…/before.json --compare=…/after.json` → must report **0 differences**.
7. `php artisan v1:schema-audit` → only the reviewed `seed_like_value`/`unexpected_value`/info findings remain.
8. Restore (only if needed): load `backup.sql` into an empty database and compare fingerprints with `before.json`.

The fingerprint per table: row count, min/max/sum of ids, an order-independent 128-bit hash of every
row's content (NULL-aware), totals of every DECIMAL column grouped by tenant/branch/currency, and every
column definition with its precision. The upgrade tables (`sys_db_upgrade_*`) and `migrations` are excluded.

## 4. Rehearsal evidence (disposable local databases)

`tools/v1/upgrade_rehearsal.sh msp_upgrade` (reports stay in the git-ignored `storage/app/private/v1-upgrade/rehearsal`):

| Stage | Result |
|---|---|
| Source | 118 tables: InnoDB 56, MyISAM 62; 0 FKs; 117 fingerprinted tables, 3 794 rows |
| Interruption 1 (before step 21) | InnoDB 78 / MyISAM 42, 0 FKs; fingerprint: **0 differences** |
| Interruption 2 (after an FK DDL committed, before its checkpoint) | all InnoDB, 106 FKs, ledger `completed=170, started=1`; **0 differences** |
| Resume | all 120 tables InnoDB, 0 HASH, 249 FKs, ledger `completed=314`; rerun: 0 steps |
| After upgrade | **0 differences** (rows, ids, row content, decimal totals by tenant/branch/currency, column types) |
| Backup restore into a second database | sha256 verified; **0 differences** against the source |

## 4a. Phase 5 migration

`2026_12_14_000001_v1_settlement_and_reconciliation` is additive and resumable. It adds nullable columns,
four InnoDB tables, named indexes and permission codes, and it keeps foreign-key indexes that InnoDB would
otherwise drop implicitly. Run `php artisan migrate --force` after the Phase 2–4 migrations, as in §3.

Rehearsal on a copy of `msp_upgrade`:
- the original columns of every touched table are identical before and after (per-row MD5);
- a rerun is a no-op;
- rollback and re-migrate work.

Details and operator configuration (webhook keys, GL mappings) are in
[`V1_PAYMENTS_LEDGER_RECONCILIATION.md`](V1_PAYMENTS_LEDGER_RECONCILIATION.md) §7. The release snapshot
`v1_release_schema.json` stays the frozen baseline: Phase 5 objects are reported as `extra_*` info by `v1:schema-audit`.

## 4b. Phase 6 migration

`2026_12_15_000001_v1_loan_lifecycle` is additive and resumable. It adds:
- nullable columns on `loan_disbursements` (`fee_amount`, `net_amount`), `acc_journal_entries` (`domain_lines`)
  and `loan_recoveries` (`status`, `requested_by`, `branch_id`, `currency_code`);
- the InnoDB table `loan_penalty_waivers`;
- the permission codes `loans.penalties.assess|waive` with their default role grants;
- three unique indexes that InnoDB had implicitly lost: one disbursement per loan, one penalty per installment
  rule, and one recovery per settlement.

Each unique index is added only when the existing rows are clean. Otherwise the index is skipped and logged as
`v1.phase6.unique_index_skipped`, and no row is changed. `down()` refuses once Phase 6 data exists.

Rehearsal on a copy of `msp_upgrade` (`V1_LOAN_LIFECYCLE.md` §4):
- Phase 6 changes only the new columns and the new table;
- the original columns of the eight loan and journal tables are identical per row;
- all three indexes were added;
- a rerun is a no-op, and rollback and re-migrate work.

## 4c. Phase 7 migration

`2026_12_16_000001_v1_savings_lifecycle` is additive and resumable. It adds:
- nullable columns on `savings_accounts` (`opened_by`, `approved_by`, `approved_at`, `activated_at`), `savings_holds`
  (`expires_at`, `release_note`), `savings_transactions` (`purpose`, `fee_amount`, `related_transaction_id`,
  `reversal_reason`) and `savings_interest_accruals` (`capitalised_by_transaction_id`);
- the indexes `savings_tx_related_index` and `savings_holds_account_status_index`
  (`savings_account_id, status, expires_at`, ordered so it does not displace the release FK index);
- the unique indexes `savings_tx_payment_unique` (one savings posting per payment) and, if missing,
  `sia_tenant_account_date_unique` (one accrual per account and day), each only when the existing rows are clean,
  otherwise logged as `v1.phase7.unique_index_skipped`;
- the permission codes `savings.accounts.approve` and `savings.transactions.reverse` with their default role grants.

`down()` refuses once Phase 7 data exists. Legacy savings rows are not rewritten.

Rehearsal on a disposable copy of `msp_upgrade` (`V1_SAVINGS_LIFECYCLE.md` §6):
- after rollback and re-migrate, the fingerprints are equal (122 tables, 4 058 rows, 0 differences), and a rerun is a no-op;
- the original columns of the five savings tables are identical per row;
- every index was added;
- the schema audit reports no blocker.

## 4d. Phase 9 migration

`2026_12_18_000001_v1_two_factor_authentication` adds four nullable columns to `sys_users`:
- `two_factor_secret` and `two_factor_recovery_codes` (text, encrypted);
- `two_factor_confirmed_at` (datetime);
- `two_factor_last_used_step` (unsigned bigint, replay protection).

Each column is added only if it is missing, and `down()` drops them. The Phase 9 upgrade rehearsal on `msp_upgrade` passed: both interruptions and the resume, all 118 tables' original rows and columns unchanged, and 0 differences after restore. `v1:schema-audit` now reports 137 `extra_column` info findings (the 4 new columns).

Phase 9 adds no data migration. Configuration residue is handled by the opt-in operator command `v1:seed-residue` (ADMIN_SETUP.md), never by the upgrade.

## 5. Tests

| Test | Proves |
|---|---|
| `SchemaUpgradeTest` (own disposable database `msp_upgrade_test`) | fresh install = release schema + V1 indexes, no blocker/warning; production-shaped database (FKs dropped, MyISAM, HASH uniques) upgraded through two injected interruptions with identical fingerprints; orphan and duplicate rows are kept, reported with their ids, and their constraints are added only after a reviewed correction; the audit detects engine, HASH, float money and ledger drift; the fingerprint detects a one-row edit |
| `MoneyPrecisionTest` | every model DECIMAL cast equals the column scale (111 columns); `0.0001`, `9999999999999999.9999` and `18.12345678` round-trip exactly |
| `MoneyRollbackTest` | a write failure injected before a chosen statement leaves the whole database byte-for-byte equal (fingerprint) in: journal posting (balances, status, events, audit), platform journal create/post/reverse, fiscal-year creation, penalty assessment/waiver, repayment capture and posting (allocations, schedule, loan balances, status, audit). Each ends with an uninjected run proving the fixture was real. |
| `SavingsRollbackTest` | the same injection for savings: settlement completion (fee row, transaction, account balances, audit, settlement status), interest accrual and capitalisation roll back completely; a posted journal whose savings follow-up fails stays posted and is applied later exactly once |
| `Unit/DecimalTest`, `Unit/ScheduleGeneratorTest` | exact arithmetic beyond double precision; schedule principal sums exactly to the loan, half-up cents, remainder on the last installment |

## 6. Open items

- Settlement entry points now have callers (Phase 5 settlement handoff). Reconciliation approval is
  failure-injected (`ProviderReconciliationTest`: whole-database fingerprint unchanged). Repayment posting was
  already covered here. Disbursement finalisation is reached from the settlement since Phase 6 (V1‑D46 ✔).
- ~~Views format amounts with `number_format((float) …, 2)`~~: fixed in Phase 9 (`Money::text`, V1‑D29).
- ~~Report summaries add amounts across currencies~~: fixed in Phase 8 (V1‑D30).
- `unenforced_reference` (15): vendor/client tax and registration numbers, statement references, provider
  references. Whether these must be unique is a business rule (decision D‑9); they are not enforced.
- Seed-like production rows (V1‑D24, D‑7): listed by `v1:seed-residue`; the two configuration rows that block lending are switched off only with `--apply` (audited, reversible). The rest is reported only.
