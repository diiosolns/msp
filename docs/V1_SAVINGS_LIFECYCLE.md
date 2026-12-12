# V1 Savings Lifecycle (Phase 7)

This phase completes the savings lifecycle:
- opening, approval and activation;
- deposits and withdrawals;
- holds and their release;
- interest accrual and capitalisation;
- reversal and closing.

It uses the Phase 5 settlement handoff and domain journals ([`V1_PAYMENTS_LEDGER_RECONCILIATION.md`](V1_PAYMENTS_LEDGER_RECONCILIATION.md)) and the
Phase 6 posting-hook pattern ([`V1_LOAN_LIFECYCLE.md`](V1_LOAN_LIFECYCLE.md)). The existing tables, routes, `SavingsTransactionService` and
`SavingsInterestService` are kept. The unconditional `throw`s in the services are replaced by evidence checks.

Two rules hold throughout:
- **A savings balance moves only when a posted journal exists.** For a deposit or withdrawal that journal belongs to a confirmed settlement. For interest or a reversal it is a journal an independent accounting checker has posted.
- **Each posting is atomic.** The posted transaction, account balances, settlement status and audit entries commit in one database transaction, or none of them commits.

## 1. Lifecycle

| Step | Entry point (route) | Who (default grants) | What happens |
|---|---|---|---|
| Open | `POST savings/accounts` (`savings.accounts.store`) | `savings.accounts.create` (Savings Officer, Branch Manager) | The client must be active with approved KYC. The product must be active and its terms supported (§3). The account is created as `pending_approval` with balances 0, `opened_by` recorded, and an audit entry. |
| Approve / reject | `POST savings/accounts/{account}/decide` | `savings.accounts.approve` (Branch Manager) — **not the opener** (403) | Approval sets `approved`, which means awaiting the opening deposit. If the product's minimum opening balance is 0, approval sets `active` directly. Rejection sets `rejected` and `closed_at`. A decision on an account that is no longer pending is refused. |
| Opening deposit | `POST savings/deposits` on an `approved` account | teller `savings.deposits.create` | The opening deposit carries `purpose = opening`. It must be at least `min_opening_balance`, and only one may be in flight. When it is posted the account becomes `active` (`activated_at`, audit `savings.account.activated`). |
| Deposit / withdrawal | `POST savings/deposits`, `POST savings/withdrawals` | teller (Cashier, Savings Officer) | Amounts above 4 decimals are refused (`SavingsMoney::units`). A withdrawal is checked against the **withdrawable** balance (§2) under the account lock. The checks include the fixed product withdrawal fee, which is snapshotted in `fee_amount`, and the product's daily withdrawal limit. |
| Approve | `POST savings/transactions/{transaction}/approve` | `savings.transactions.approve` (Branch Manager); the maker cannot approve their own instruction | A withdrawal is re-checked under the account lock at approval. |
| Cancel | `POST savings/transactions/{transaction}/cancel` | `savings.transactions.cancel` (Cashier, Branch Manager) | Pending or approved instructions only. Refused while a settlement is open for the transaction. |
| Settlement | settlement screen, source `savings_deposit` / `savings_withdrawal` ("Open settlement" on the transaction for `payments.settlements.create`) | Cashier opens and records evidence, Branch Manager confirms, Accountant drafts the journal, an independent accounting checker posts | There is one settlement per transaction (`settlement_key`). The withdrawal journal pays the **amount** on the channel and charges the **fee** to fee income, using the components `savings.withdrawal` and `savings.withdrawal.fee`. |
| Posting | settlement completion → `SavingsTransactionService::postConfirmed` | `savings.transactions.post` (Cashier). The accounting checker does not hold it, so completion is the cashier's **Complete** button | Evidence checks, listed after this table. |
| Hold | `POST savings/holds` | `savings.holds.create` (Savings Officer) | A hold may have an expiry (`expires_at`, which must be in the future). It may not exceed available minus pending withdrawals. |
| Release | `POST savings/holds/{hold}/release` | `savings.holds.release` (Branch Manager) — **not the placer** (403) | An optional release note is recorded, with an audit entry. Expired holds are marked `expired` (audit `savings.hold.expired`) the next time the account is used under lock. |
| Interest accrual | `POST savings/interest/accrue` (one account or all) | `savings.interest.post` (Accountant) | Accrual is daily (§4). It is a memo item: no journal is posted, and `accrued_interest` rises. The run for all accounts lists the accounts it skipped and why. |
| Capitalisation | `POST savings/accounts/{account}/interest/capitalise` → independent checker posts the journal | maker `savings.interest.post`; accounting checker posts | Accruals from **completed** posting periods are gathered into one `interest_credit` transaction (status `approved`). It is drafted as a domain journal (Dr interest expense / Cr savings, prefix `SIN`). The step is retry-safe. After posting, a hook calls `capitaliseConfirmed`; when the hook could not apply it, pressing the button again applies it. |
| Reversal | `POST savings/transactions/{transaction}/reverse` (reason ≥ 10 characters) → checker posts | maker `savings.transactions.reverse` (Accountant); independent accounting checker | Step 1 drafts the linked compensating journal (`JournalService::prepareReversal`). It is refused when the credited funds are no longer available or the account is closed. Step 2 is the checker posting it; the hook calls `reverseConfirmed`. That creates `reversal` transactions linked to the original (a withdrawal's fee is reversed with it), sets the original to `reversed` (`reversed_by_id`) and adjusts the balances exactly once. Reversing an interest credit makes its accruals unposted again. |
| Close | closing withdrawal (`closing = 1`), or `POST savings/accounts/{account}/close` | teller + checker; `savings.accounts.close` (Branch Manager) | A closing withdrawal must equal ledger − fee, with no holds, no instructions in flight and no unposted interest: capitalise first with `closing`, which takes every accrual to the posting date. When it posts, the account closes once. `close` without a withdrawal applies only when every balance is zero. |

`postConfirmed` checks the evidence before any balance moves:
- the payment is completed and belongs to this transaction;
- the journal is posted, is not reversed, and is not used by another transaction;
- the journal total equals amount + fee, and the channel lines equal the amount;
- the account is in a state that allows the posting.

If every check passes, it writes the transaction (`posted`, `balance_after`), a separate `fee` transaction (`related_transaction_id` = the withdrawal, same journal), the ledger and available balances, activation or closure, and the audit entries. A second completion of the same settlement does nothing.

`SavingsInterestService::postConfirmed(accrualId, journalId)` is kept. Instead of throwing, it now applies the posted capitalisation journal that covers the accrual, through `capitaliseConfirmed`.

**Legacy balances.** Accounts whose stored balance is not backed by V1 posted transactions are refused for deposits, withdrawals, holds, accrual and capitalisation (`SavingsBalances::assertBacked`). This covers pre-V1 rows and any stored ledger that differs from the transactions. The refusal names the account and the gap. The production accounts of tenants 1–3 are in this state (§6). Nothing is rewritten; finance reconciles them (decision D‑33). **Phase 9B (D‑44):** a reviewed opening journal (`php artisan v1:legacy-ledger --prepare`, posted by a second user) adds one posted `opening_balance` transaction (a credit) for the reviewed amount; the pre-V1 rows stay as found but no longer block the account. Reversing the opening journal in Accounting offsets that transaction, leaves the stored balance unchanged and blocks the account again ([`V1_OPERATIONS.md`](V1_OPERATIONS.md) §8.8).

## 2. Balances (`SavingsBalances`)

| Balance | Definition |
|---|---|
| Ledger | The signed sum of transactions in status `posted` or `reversed`. Deposits and interest credits count +, withdrawals and fees count −, and a reversal counts the opposite of its original. It is stored as `ledger_balance` and maintained only by postings. |
| Available | Stored ledger − active holds that have not expired. It is stored as `available_balance` and refreshed under the account lock. |
| Withdrawable | Available − product minimum balance − pending/approved withdrawals and their fees. It is never shown as negative. |
| Accrued interest | The sum of unposted accruals. |

Each account screen shows a **reconciliation** card (`SavingsLedgerReconciliation`):
- legacy transactions;
- stored ledger = posted transactions;
- stored available = ledger − active holds;
- accrued = unposted accruals;
- GL: on the savings liability account (the credit account of the `savings.deposit` mapping), credits − debits over the account's posted journals equals the ledger.

Every Phase 7 test ends with this reconciliation clean.

## 3. Product terms (`SavingsTerms`)

| Term | Supported values | Otherwise |
|---|---|---|
| `interest_calculation` | `daily_balance` (aliases `daily`, `end_of_day_balance`), `none` | Refused with a message. An account cannot be opened on the product. The product form rejects a new unsupported value but keeps an unchanged legacy one. |
| `interest_posting_frequency` | `monthly`, `quarterly`, `semi_annually`, `annually` | Same as above. |
| `min_opening_balance` | amount; 0 activates on approval | — |
| `min_balance` | kept after any withdrawal (not after closing) | — |
| `withdrawal_fee` | fixed amount per withdrawal (D‑31) | — |
| `withdrawal_limit` | maximum number of withdrawals per day; 0 = none | — |

Production tenant 5's product `SAV-DSM-0001` has `interest_calculation = 'SAV'` and frequency `'12'`. It is unsupported until the institution edits it (D‑33).

## 4. Interest (decision D‑30)

- **Daily accrual.** Accrual runs from the day after the last accrual (or from the activation date) through a date no later than today, at most 400 days per run. Each day's interest is the closing ledger as of that value date × annual rate / 36 500, rounded half-up to 4 decimals. Days with zero interest are stored too, so the next run continues from the right date.
- **Same-day duplicates are impossible.** The service starts after the last stored date under the account lock, and the unique index `sia_tenant_account_date_unique (tenant_id, savings_account_id, accrual_date)` backs this. Two concurrent runs produce one set of accruals (`ConcurrentSavingsTest`).
- **Capitalisation by calendar period.** Capitalisation covers accruals through the end of the last completed calendar-aligned period (month, quarter, half-year or year) before the posting date. When closing, it covers all accruals.
- **Accounting.** Accrual is a memo item. The expense is recognised when interest is capitalised: Dr interest expense / Cr savings deposits (D‑32).

## 5. GL mappings the institution must configure

| Event | Debit | Credit | Notes |
|---|---|---|---|
| `savings.deposit` | channel (cash/bank/wallet) | savings deposits (liability) | from Phase 5 |
| `savings.withdrawal` | savings deposits | channel | configuration `{"credit":"channel"}` |
| `savings.withdrawal.fee` | savings deposits | fee income | same journal as the withdrawal |
| `savings.interest` | interest expense | savings deposits | capitalisation |

A missing mapping stops the journal draft with a message, and no balance moves.

## 6. Schema (migration `2026_12_16_000001_v1_savings_lifecycle`)

The migration is additive and resumable.

It adds nullable columns:

| Table | New columns |
|---|---|
| `savings_accounts` | `opened_by`, `approved_by`, `approved_at`, `activated_at` |
| `savings_holds` | `expires_at`, `release_note` |
| `savings_transactions` | `purpose`, `fee_amount` (20,4), `related_transaction_id`, `reversal_reason` |
| `savings_interest_accruals` | `capitalised_by_transaction_id` |

It adds indexes:

| Index | Columns | Condition |
|---|---|---|
| `savings_tx_related_index` | — | always |
| `savings_holds_account_status_index` | `savings_account_id, status, expires_at` | Ordered so it does not displace the release FK index `(tenant_id, savings_account_id)`. |
| `savings_tx_payment_unique` | `(tenant_id, payment_transaction_id)`: one savings posting per payment | Unique. Added only if existing rows are clean; otherwise logged as `v1.phase7.unique_index_skipped`. |
| `sia_tenant_account_date_unique` | — | Unique. Added if missing, on the same condition. |

It also adds the catalogue codes `savings.accounts.approve` and `savings.transactions.reverse`, with the default grants (D‑34). `down()` refuses once Phase 7 data exists.

Rehearsal on a disposable copy of `msp_upgrade`, dropped afterwards:
- all six V1 migrations ran;
- `migrate:rollback --step=1`, then `migrate` again: fingerprints after the first and second migration are equal (**122 tables, 4 058 rows, 0 differences**);
- a rerun reports nothing to migrate;
- all five indexes are present, including the release FK index on `savings_holds`, and every savings table is InnoDB;
- `v1:schema-audit` reports no blocker. The two warnings (`seed_like_value` 54, `unexpected_value` 11) are the pre-existing data findings;
- the per-row MD5 of every original column is identical to `msp_upgrade` for `savings_accounts` (3), `savings_transactions` (3), `savings_holds` (3), `savings_interest_accruals` (3) and `savings_products` (4).

The reconciliation on the copy reports the production accounts SAVING‑0001…0003 (tenants 1–3) as follows:
- they are **legacy**: one `credit`/`active` transaction each and a stored ledger of 100 000 / 200 000 / 300 000 with no V1 posting behind it;
- each stores accrued interest equal to its balance; for SAVING‑0001 no accrual row backs it, for SAVING‑0002/0003 the legacy accrual rows do;
- the tenants have no `savings.deposit` mapping.

These accounts are kept unchanged and refused for money movement until reconciled.

## 7. Tests

| Test | Proves |
|---|---|
| `SavingsLifecycleTest` (6) | Opening → approval (opener and teller refused) → opening deposit (minimum, 4 decimals, maker ≠ checker) → one settlement, completed once however often it is retried → activation. Teller and checker screens. Withdrawals against holds, hold expiry and release (placer refused), minimum balance and fee. Daily interest accrued once (database refuses a same-day duplicate), capitalised by the checker, reversed with its accruals restored. Deposit reversal. Closing: capitalises, pays out and closes once. Unsupported product terms refused. Legacy-shaped account refused for every money operation, with nothing changed. |
| `ConcurrentSavingsTest` | Separate PHP processes (`tools/v1/concurrent_savings.php`) in the disposable database `msp_p7_concurrency_test`: two simultaneous withdrawals that fit only one at a time (one accepted); the same settlement completed twice at once (credited once); two interest runs for the same day (one set of accruals). |
| `SavingsRollbackTest` (2) | A write failure injected before each statement of settlement completion (fee row, transaction, account, audit, settlement status), accrual and capitalisation leaves the database identical (fingerprint). A posted capitalisation journal whose follow-up fails stays posted, is recorded `savings.journal_follow_up.pending`, and is applied later exactly once. |
| `SchemaUpgradeTest` | The Phase 7 migration is resumable on a production-shaped upgraded database (step 6). |
| `SettlementHandoffTest`, `PersonaAccessMatrixTest`, `RouteInventoryTest` | Unchanged expectations still hold with the new grants and routes (594 routes). |
