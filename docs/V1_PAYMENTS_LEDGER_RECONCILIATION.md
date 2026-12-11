# V1 Phase 5 — Payments, general ledger and reconciliation

Phase 5 adds three things on top of the existing payment, journal, GL-mapping and reconciliation services:

- a trusted settlement handoff used by loans, savings, refunds and expenses;
- domain journals that are created from GL mappings and posted only through the existing maker/checker workflow;
- provider and bank reconciliation workflows with investigation, independent approval and a signed export.

Existing behaviour is kept. Manual journal entry, opening-capital journals, journal approval, the posting assignee, period close, historical reconciliation rows, table and column names, and every route already used by callers all work as before.

Contents: §1 settlement handoff · §2 domain journals · §3 provider reconciliation · §4 bank reconciliation · §5 permissions · §6 fixtures with expected and actual results · §7 upgrade · §8 limitations and what blocks sign-off.

---

## 1. Settlement handoff (external settlement → local transaction)

### 1.1 Channels, evidence and checker (`config/settlement.php`)

| Channel (`pay_methods.method_type`) | Acceptable independent evidence | Who checks | Channel account | Fees |
|---|---|---|---|---|
| `cash` | cash receipt number | a second user holding `payments.settlements.confirm`, who is neither the initiator nor the evidence recorder | cashbox (its GL account) | none |
| `bank_transfer`, `cheque` | bank advice or transfer reference | same as cash | bank account (its GL account; same branch and currency) | billed by the bank → bank reconciliation (§4) |
| `mobile_money`, `card` | signed provider callback, or provider status confirmation | the provider adapter, which verifies the signature against the integration's own contract | integration (`configuration.clearing_gl_account_id`) | deducted by the provider → provider fee journal (§3) |

### 1.2 Sources

Each source fixes the event, the direction and the module:

| `source_type` | Event | Direction | Module |
|---|---|---|---|
| `loan_disbursement` | `loan.disbursement` | outbound | loans |
| `loan_repayment` | `loan.repayment` | inbound | loans |
| `savings_deposit` | `savings.deposit` | inbound | savings |
| `savings_withdrawal` | `savings.withdrawal` | outbound | savings |
| `payment_refund` | `payment.refund` | outbound | payments |
| `expense_payment` | `expense.payment` | outbound | accounting |

The direction vocabulary is now always `inbound` / `outbound` (defect V1‑D48).

### 1.3 States

The state is held in `pay_transactions.settlement_status` and shown on **Payments → Settlements**:

```
awaiting_evidence ─(evidence recorded)→ evidence_recorded ─(independent checker re-keys ref + amount)→ settled
awaiting_evidence ─(verified provider callback)──────────────────────────────────────────────────────→ settled
settled ─(accounting maker drafts journal)→ journal_pending ─(journal submitted, approved, posted by checker)→ journal_posted
journal_posted ─(business record finalised: repayment posted / savings posted / refund completed / expense paid)→ completed
open states ─(provider failure)→ failed (settlement key released, a new attempt may be opened)
mismatch before confirmation → exception      conflict after confirmation, before posting → disputed
```

The following rules hold at every step:

- **One open instruction per record.** `settlement_key = "{source_type}:{id}"` is unique per tenant, so opening again is idempotent. The key is released only when a provider failure is verified.
- **Checks when opening.** Opening verifies that the record awaits settlement and that its branch, amount, currency, direction, purpose and source match. The opener needs `payments.settlements.create` in the record's branch.
- **Evidence is never reused.** The pair (evidence type, reference) is unique per tenant.
- **Independent checker.** The checker re-keys the reference and the amount from the document. The checker must not be the initiator or the evidence recorder. For cash, the checker's confirmation adds a cashbox movement in `pending_journal` state.
- **Nothing is posted early.** A settled payment does not post the loan or savings record. Only a posted settlement journal followed by `complete` does that.
- **Retry-safe completion.** `complete` can be called again without effect (`settlement_attempts` counts the tries). It runs automatically after the journal is posted. If the person posting lacks the business permission (for example an accountant posting a loan repayment), the state stays `journal_posted` with "awaiting completion by an authorised user". Any other refusal is an `exception`. A posted journal is never undone.
- **Disputed blocks posting.** A disputed settlement blocks journal drafting, and the posting engine refuses to post its journal. An independent user with `payments.settlements.confirm` resolves it with a note. The settlement then returns to its last confirmed step.
- **Business services re-verify.** Each service checks the evidence again by itself:
  - `LoanRepaymentService::verifySettlement` and `SavingsTransactionService::assertConfirmedEvidence` require a completed payment and a posted, unreversed, balanced journal. Both must belong to exactly this record (`source_type` and `source_id`), with the same branch, amount, currency and direction, and not be used by another record.
  - Refunds and expenses are finalised in `SettlementSources::finalizeInternal` under the same rules.

### 1.4 Provider callbacks

The endpoint is `POST /api/v1/payments/callbacks/{webhook_key}`. It needs no session and uses the `throttle:api` limiter.

1. **Institution.** The institution comes only from `tenant_integrations.webhook_key`, a 48-character random key per integration. It never comes from the request body or a session.
2. **Signature.** The adapter configured for the integration's provider (`config('settlement.adapters.<provider>')`) verifies the signature over the raw body, using the secret stored in `encrypted_credentials`. If verification fails, the endpoint returns 401 and logs the rejection without body or headers.
3. **Replays.** A delivery with the same `event_id` and the same body hash returns 200 `duplicate`; `delivery_count` and `last_received_at` are updated. The same `event_id` with a different body returns 409 `conflict`.
4. **Matching.** The event's `reference` must be our `pay_transactions.uuid`, for the same integration. Amount, currency and direction must match, or the outcome is `mismatch` and the settlement becomes an `exception`. A reference we don't know gives `unmatched`, and nothing is created.
5. **Late and conflicting events.**
   - A failure after confirmation, a success after a verified failure, or a second success with a different provider reference is recorded as a conflict. The settlement becomes `exception` or `disputed`; it never silently changes the ledger.
   - A provider reference that already settles another instruction is refused.

**No real provider contract or credential exists (decision D‑1).** In production `settlement.adapters` is empty, so every callback is refused (fail-closed; tested). The tests register `Tests\Support\TestProviderAdapter`, an HMAC-SHA256 adapter over `"{timestamp}.{body}"` with a time tolerance. It exists only under `tests/`.

### 1.5 Operator steps (Payments → Settlements)

1. Create the business record as before. A cashier records a repayment or deposit; savings transactions are approved by a second user; refunds are decided; an expense is approved by someone other than its requester via **Approve** on the expense page.
2. **New settlement:** choose the record and the payment method. For cash, choose the cashbox; for bank, the bank account; for provider channels, the integration.
3. Record the receipt or bank-advice number. Provider channels wait for the signed callback instead.
4. A second user re-keys the reference and amount and confirms.
5. An accountant drafts the settlement journal and submits it to a different accountant, who approves and posts it in **Accounting → Journals**.
6. If the record is not completed automatically, a user with the business permission presses **Complete**.
7. Exceptions and disputes appear on the list. A checker investigates and resolves them with a note.

---

## 2. Domain journals (`DomainJournalService`)

- **Source modules.** Domain journals use `settlement`, `bank_reconciliation` or `payment_reconciliation`. They carry `source_type`, `source_id` and `gl_mapping_id`.
- **Accounts come from the GL mapping.** The mapping for the event is resolved most-specific first: product id, then product type, then generic. An ambiguous match is an error. The mapping's `configuration` may substitute one side:
  - `"channel"` substitutes the cashbox, bank or clearing GL account;
  - `"expense_category"` substitutes the category's GL account.
- **Amounts.** Two lines with an exact 4-decimal amount, balanced by construction.
- **Currency.** Base currency only (`tenant_institutions.currency_code`, rate 1). Other currencies are refused because there is no rate source.
- **Period.** The posting date must lie in an open fiscal period, checked when the draft is made and again when it is posted.
- **Workflow.** The journal is created as a `draft` by an authenticated accounting maker. It then follows the existing workflow (submit with assignee → approve/post by a checker). The domain flow never bypasses the checker.
- **Idempotent.** Drafting again returns the same journal while it is unreversed.
- **Posting checks.** At posting, `assertPostable` re-checks the mapping, the accounts, the source and the amount:
  - control accounts and accounts closed to manual posting are allowed only through this path, and must still be active;
  - every side that is not substituted must equal the mapped account.
- **Reversals.** A reversal uses the existing reversal workflow, and the reversal draft applies the account rule of its original's module.
- **Manual journals are unchanged.** Manual journals, including the opening-capital journal used in §6, still cannot touch control or non-manual accounts.

---

## 3. Provider reconciliation (Payments → Reconciliations)

### 3.1 Prepare

The existing entry and import screen is kept and extended. Enter:

- the provider account (integration), the branch (or institution-wide), the currency and the direction;
- the settlement window (start and end) in the statement's **time zone**, which is stored, with the windows also stored in UTC;
- a cut-off grace in minutes;
- the source evidence (the name of the provider report);
- the statement, either pasted or uploaded as a CSV file.

The statement format is:

```
reference,transaction_time,type,direction,currency,gross_amount,fee_amount,net_amount[,external_id]
```

- `type` is one of `payment`, `refund`, `reversal`, `fee`.
- Amounts are non-negative with at most 4 decimals.
- Impossible dates are rejected; they are not rolled over.
- The legacy two-column `reference,amount` format is still accepted.

The import gets an immutable identity: content sha256, file name, row count, importer and time (`pay_reconciliation_imports`).

- **Replayed import.** The same file again for the same provider account is refused.
- **Overlapping windows.** An overlapping live window for the same scope is refused; supersede the existing one instead.
- **Duplicates.** A reference present in another live import is flagged `duplicate_across_imports`.

### 3.2 What is compared (both ways)

The **internal population** is computed independently of the statement. It contains every `completed` payment of that tenant, integration, currency and direction, in the branch scope, with `completed_at` inside the window, plus timing items carried in from the previous approved window.

| Statement line status | Meaning |
|---|---|
| `matched` / `matched_carried` | Reference, branch scope, currency, direction, window and exact gross amount all agree |
| `statement_only` | The provider reports money we have no payment for |
| `amount_mismatch`, `currency_mismatch`, `direction_mismatch`, `date_mismatch`, `status_mismatch`, `type_mismatch` | The named attribute differs |
| `reversal_unrecorded` | The provider reversed a payment that is still completed locally |
| `ambiguous_reference` | More than one payment carries the reference |
| `duplicate_in_import`, `duplicate_across_imports` | The line was already seen in this import or in another one |
| `out_of_scope` | The payment belongs to another branch |
| `net_mismatch` | gross − fee ≠ net |
| `fee` | A fee line; it needs a posted fee journal |

| Internal line status | Meaning |
|---|---|
| `internal_only` | We completed a payment that the provider has not reported |
| `timing` | An internal-only payment inside the cut-off grace, carried to the next window (once) |
| `carried_unsettled` | Carried in from the last window but still not on the statement |

**Totals.** Gross, fees and net are kept separately. Fees are the per-line `fee_amount` plus the `fee` lines:

```
unexplained = statement gross − (internal total − timing total)
```

Fees are booked with **Draft fee journal**, which uses `payment.provider_fee` with the credit side set to the provider clearing account. The fee line clears only when that journal is posted for exactly the fee total.

### 3.3 Investigate and resolve

| Action | Who may do it | What it does |
|---|---|---|
| Assign | preparer | Assigns the reconciliation to a user who holds `payments.reconciliations.investigate` in its scope |
| Investigate | an investigator | Adds a timestamped note and may assign the line |
| Rematch | preparer, with a reason | Links a statement line to another payment of the same account and scope. The recompute re-applies every check |
| Timing | preparer, with a reason | Allowed only for an internal-only payment within the grace period, and only once |
| Recompute | preparer | Rebuilds every computed column from the immutable lines and the live population |

**There is no "edit status" action and no balancing plug.** An exception disappears only when the underlying fact matches: the record is corrected, rematched, or a posted journal exists.

### 3.4 Submit, return, approve, supersede, export

- **Submit** (`create`): recomputes everything. It is refused while any exception exists or `unexplained ≠ 0`, even if the exceptions net to zero. It stores the evidence sha256 (lines, population, fee journal).
- **Return for correction** (`approve`): only a user other than the submitter may return it, and a reason is required.
- **Approve** (`approve`):
  - The approver must be someone other than the preparer and the submitter, holding the permission in the reconciliation's branch (institution-wide holders only for institution-wide headers).
  - Approval locks the row, recomputes, and refuses if the evidence hash changed since submission (stale evidence) or if the reconciliation is not clean.
  - It then clears every matched payment and every statement line identity in `reconciliation_clearances`. A unique `active_key` ensures nothing is cleared twice, even under concurrent approvals.
- **Stale screens.** Every screen action carries `lock_version`; a stale page gets 409.
- **Approved versions are immutable.** **Supersede** creates version n+1 from the same import, or from a corrected statement. The approved version stays in force until its successor is approved. Then the old one becomes `superseded` and its clearances move to the successor. Both stay readable, and every step is in `reconciliation_events` and `audit_logs`.
- **Export** (`export`, approved or superseded only): a CSV with header, scope, time zone, window, import hash, signed totals, both line lists, decisions, audit history, then a `content_sha256` line and an `hmac_sha256` line (HMAC with the application key). The HMAC can only be verified on a server holding that key.

**Historical rows** (pre-Phase-5, `workflow` NULL) are shown as stored with a "Historical reconciliation" note. They are read-only and cannot be approved. A legacy row with no branch is visible only to institution-wide viewers.

---

## 4. Bank reconciliation (Accounting → Bank reconciliations)

### 4.1 Prepare

Choose the bank account, which fixes the branch, the currency and the GL account. Then enter:

- the period start and end;
- the statement opening and closing balances;
- the source evidence;
- the statement lines, in the format `date,description,reference,debit,credit[,type]`.

On the statement, **debit decreases** the balance (payments, fees) and **credit increases** it (deposits, interest). `type` is `transaction`, `fee` or `interest`.

These checks run at import:

- **Closing balance:** opening + Σcredits − Σdebits = closing exactly.
- **Dates and period:** every line date lies inside the period, and the period lies in a fiscal period.
- **Opening continuity:** the opening must equal the previous approved reconciliation's statement closing for this account, and the period must start the day after it ended.
- **Replays:** the same import is refused. The hash covers the account, dates, balances and lines.
- **Overlaps:** overlapping periods are refused.

### 4.2 Book side and matching

**Book side.** The book side is the posted `acc_journal_lines` on the bank's GL account, in the bank account's branch and currency.

```
book opening = Σ(debit − credit) of posted lines before the period
```

The book items are the posted lines inside the period, plus outstanding items carried from the previous approved reconciliation. They are retained in `acc_bank_book_items`.

**Matching.** Each statement line is matched 1:1 to a book item, in this order:

1. a link to an adjustment journal;
2. the reference: journal number, settlement evidence reference, provider reference, or payment number;
3. a single candidate with the same amount and side within `settlement.bank_match_days` (default 7 days); a carried item may match any earlier date.

Several candidates give `ambiguous`. A manual match (with a note) is kept and must still be the same amount and side.

**Carried items.** An unmatched book debit is a *deposit in transit*; an unmatched book credit is an *outstanding payment*. Both are carried forward until cleared. An item older than `settlement.bank_timing_max_days` (default 180) becomes an exception.

**Unmatched statement lines** become:
- `unrecorded_fee`, `unrecorded_interest` or `statement_only` (exceptions);
- **Draft adjustment** (fee or interest only, dated inside the period) creates a domain journal draft from `bank.fee` (Dr bank charges / Cr bank) or `bank.interest` (Dr bank / Cr interest income);
- the line clears only after that journal is posted through the journal workflow and the line matches its posted book line.

### 4.3 Sign conventions (documented and enforced)

```
book closing           = book opening + Σ book debits − Σ book credits          (bank GL account, debit-normal)
adjusted bank closing  = statement closing + deposits in transit − outstanding payments
adjusted book closing  = book closing − unrecorded bank debits (fees) + unrecorded bank credits (interest)
difference             = adjusted bank closing − adjusted book closing          must be 0.0000
```

Submission and approval need `difference = 0` **and** no exception. Unrecorded fees and interest are exceptions until their journals are posted, even when the adjusted balances agree.

### 4.4 Workflow

The workflow is the same as for provider reconciliation (§3.4):
- assign, investigate (statement or book side), match or unmatch with a note, draft adjustment, recompute;
- submit, return, independent approval with recompute and evidence-hash check, `lock_version`;
- immutable approved versions with supersession, refused if a later period is already approved;
- signed CSV export.

On approval, every matched book line is cleared once (`journal_line:{id}`), so a carried payment clears exactly once.

---

## 5. Permissions and roles (server-side; screens only hide what the server refuses)

New catalogue codes:
- `payments.settlements.{view,create,confirm}`
- `payments.reconciliations.{investigate,export}`
- `accounting.bank_reconciliations.{create,investigate,export}`

The existing `…view` and `…approve` codes are reused.

| Default role | Added in Phase 5 (decision D‑19) |
|---|---|
| Branch Manager | `payments.settlements.view`, `payments.settlements.confirm`, `payments.reconciliations.view`, `payments.reconciliations.approve`, `payments.reconciliations.export` |
| Cashier | `payments.settlements.view`, `payments.settlements.create` |
| Accountant | `payments.reconciliations.investigate`, `payments.reconciliations.export`, `payments.settlements.create` (already had `accounting.*`, `payments.*.view`, `payments.reconciliations.create`) |

Scope rules:
- **Branch-scoped headers** require the code in that branch.
- **Institution-wide headers** require an institution-wide grant.
- **Lines, exports and approvals** are always resolved through the header's scope. Another branch gets 404, another tenant gets 404 or 403.
- **Visible but not permitted:** a user who can see a record but lacks the action's code gets 403.

No blanket privilege was granted. Owners keep `*`.

---

## 6. Fixtures, expected and actual results

All tests run on MariaDB through the real routes, controllers, services and Blade screens. Fixtures are built by `tests/Feature/V1/Phase5Fixtures.php`:
- tenant `P5` with two branches and eight staff personas, plus a second tenant;
- FY2026 periods January–April, open;
- the GL accounts and mappings listed in the file;
- one bank account and one `testpay` integration.

No sample money or seed rows are added to any real database.

In the tables below, **Expected** is the value written in the test (asserted with `assertSame`, exact strings) and **Actual** is the value the test run produced. The tests fail on any difference.

### 6.1 Provider: receipts 100 and 50, statement only 100 (`ProviderReconciliationTest`)

| | Expected | Actual |
|---|---|---|
| Lines | `S TP-100 payment 100.0000 matched`, `I TP-050 50.0000 internal_only` | identical |
| statement gross / internal total / timing / unexplained / exceptions | 100.0000 / 150.0000 / 0.0000 / **−50.0000** / 1 | identical |
| Submit | refused (`exceptions`) | refused; status stays `draft` |
| Approve | refused (not submitted) | 422; no clearance written |

Other provider cases:

| Case | Expected | Actual |
|---|---|---|
| Provider-only row; same reference twice in one import | `statement_only` 75.0000; `duplicate_in_import`; unexplained 175.0000 | identical |
| Replayed import; overlapping window; reference repeated in next window's new import | refused; refused; `duplicate_across_imports` | identical |
| Offsetting exceptions (internal TP‑A 50, statement TP‑B 50) | net 0.0000 but 2 exceptions → submit refused; rematch from a stale page → 409; rematch with reason → `matched`, 0 exceptions | identical |
| USD line / outbound line / payment outside window / 40.0001 vs 40.0000 | `currency_mismatch` / `direction_mismatch` / `date_mismatch` / `amount_mismatch`; 4 exceptions | identical |
| Negative amount, 5 decimals, 2026‑02‑31 | each import refused | identical |
| Branch segregation | branch‑2 accountant, branch‑2 manager and other tenant get 404 on show, export, approve and line actions; index does not list it; branch 2 cannot prepare for branch 1 or be assigned; institution-wide header hidden from branch users | identical |
| Independent checker | preparer → 403; accountant without approve → 403; branch manager → approved | identical |
| Stale evidence | payment changed after submit → approve refused (`evidence`) → returned → resubmitted | identical |
| Rollback | failure injected on the first insert into `reconciliation_clearances` during approval → whole-database fingerprint unchanged, status `submitted` | identical |
| Concurrency | two checkers on the same page: one approval recorded, the other 409; an overlapping institution-wide reconciliation of the same line is flagged on both sides; a second active clearance of the same payment is refused by the database | identical |
| Timing and fees | late payment (23:30 local, 60-min grace) carried: timing 25.0000, unexplained 0.0000; fees 1.7500 need a **posted** fee journal of 1.7500; next window `matched_carried`; cleared exactly once; a third window flags it `duplicate_across_imports` | identical |
| Export and supersession | CSV contains `"statement_gross","100.0000"`, `"unexplained_difference","0.0000"`, time zone and approved status; HMAC verifies; v2 from the same import approved → v1 `superseded`, clearance moved (count stays 1) | identical |
| Historical rows | legacy row readable, read-only (422), unchanged byte-for-byte | identical |

### 6.2 Bank: the required fixture (`BankReconciliationTest`)

Journals are posted through the HTTP journal workflow (maker: `acc`, checker: `acc2`):

| Date | Journal | Lines |
|---|---|---|
| 2026‑01‑20 | `CAP-OPEN` | Dr bank 1000 / Cr capital 1000 |
| 2026‑02‑05 | `DEP-200` | Dr bank 200 / Cr capital 200 |
| 2026‑02‑20 | `CHQ-100` | Dr office 100 / Cr bank 100 |

**February** (statement opening 1000, line `2026-02-06 DEP-200 credit 200`, closing 1200):

| Signed total | Expected | Actual |
|---|---|---|
| book opening | 1000.0000 | 1000.0000 |
| book closing (1000 + 200 − 100) | 1100.0000 | 1100.0000 |
| deposits in transit | 0.0000 | 0.0000 |
| outstanding payments | 100.0000 | 100.0000 |
| statement closing | 1200.0000 | 1200.0000 |
| adjusted bank (1200 + 0 − 100) | 1100.0000 | 1100.0000 |
| adjusted book (1100 − 0 + 0) | 1100.0000 | 1100.0000 |
| difference / exceptions | 0.0000 / 0 | 0.0000 / 0 |

Line list, expected = actual:
```
S DEP-200 credit 200.0000 matched
B DEP-200 debit 200.0000 matched
B CHQ-100 credit 100.0000 outstanding
```

The preparer's approval is refused (403); `acc2` approves. CHQ‑100 is not cleared, because it is outstanding. Recomputing an approved reconciliation is refused (422).

**March** (opening 1200, `CHQ-100 debit 100`, `FEE-03 debit 10 fee`, closing 1090):

| Signed total | Expected, before the fee journal | Expected = actual, after the fee journal is posted |
|---|---|---|
| book opening | 1100.0000 | 1100.0000 |
| book closing | 1100.0000 | **1090.0000** |
| outstanding payments | 0.0000 | 0.0000 |
| unrecorded bank debits | 10.0000 | 0.0000 |
| adjusted bank (1090 + 0 − 0) | 1090.0000 | 1090.0000 |
| adjusted book | 1090.0000 (1100 − 10) | 1090.0000 |
| difference / exceptions | 0.0000 / **1** (submit refused) | 0.0000 / 0 |

Line list before the fee journal, expected = actual:
```
S CHQ-100 debit 100.0000 matched
S FEE-03 debit 10.0000 unrecorded_fee
B CHQ-100 credit 100.0000 matched carried
```

How the fee clears:
- **Draft adjustment** creates a `bank_reconciliation` journal (Dr bank charges 10 / Cr bank 10).
- While it is a draft, the exception count stays 1.
- After it is posted through the journal workflow, `acc_account_balances` for bank charges shows period debit 10.0000, and the reconciliation is approved.
- CHQ‑100's book line is cleared exactly once.

**April:**
- An opening of 1100 is refused for continuity; the previous closing is 1090.
- The same cheque presented again is `statement_only`: it cannot clear a second time.

**Precision and links:**

| Input | Result |
|---|---|
| `0.00005` | refused |
| closing that does not foot (1000.1236) | refused |
| line outside the period | refused |
| replay | refused |
| a 0.0001 interest credit after its posted adjustment | book opening 1000.1234, book closing 1000.1235; the book item amount is exactly `0.0001` and it is linked to the statement line |
| a manual match | recorded as `manual` |

**Isolation and history:**
- A branch‑2 accountant and another tenant get 404 on show, 403 on export, approve and investigate, and 403 when importing against branch 1's bank account.
- A historical bank-reconciliation row and its matched statement line remain readable and are unchanged after a refused submit.

### 6.3 Settlement handoff (`SettlementHandoffTest`)

**Cash repayment 120.5000:**
- Opening the settlement twice gives one instruction.
- Confirmation is refused for the cashier (403), for the accountant (403), and for a wrong amount; the manager confirms.
- The cash movement is `pending_journal`.
- The domain journal is Dr cash 120.5000 / Cr loan portfolio 120.5000. Drafting again is idempotent.
- `acc2` posts it. The state is `journal_posted` because an accountant may not post loans, and the cash movement is `posted`.
- The cashier completes it. Then the repayment is `posted`, principal outstanding is 379.5000, and a retry does nothing (allocations 1, attempts 2).
- All integrity checks pass, and the evidence reference cannot be reused.

**Signed callbacks:**
- Wrong secret → 401, old timestamp → 401.
- Amount mismatch → `exception`, resolved by the manager (the cashier gets 403).
- A valid event settles the payment. A replay returns `duplicate`; the same event id with a different body returns 409; `delivery_count` is 3.
- A late failure makes the settlement `disputed` and blocks the journal. After it is resolved, the journal is drafted.
- A second success with another reference makes it `disputed` again, and posting is refused (422) until it is resolved; then the journal posts.
- An unknown reference is `unmatched`.
- A failure before success releases the record for a new attempt; success after failure is `conflict`.
- With no adapter configured, callbacks get 401.

**Refunds on a payment of 100.0000:**
- 100.0001 is refused.
- 60 is accepted, then 40.0001 is refused and 40 is accepted.
- The requester cannot decide their own refund.
- The refused (rejected) 40 gets `decided_at` set, cannot be settled, and becomes available again.
- The approved 60 is settled by bank transfer, outbound. The refund becomes `completed` and linked to the outbound payment; the original payment is unchanged.

**Expense 45.2500:**
- It cannot be paid unapproved, and the requester cannot approve it; a second accountant approves.
- The journal is Dr office expense / Cr bank, from the category GL account and the channel. The expense becomes `paid` with its journal and payment linked.
- A journal dated in a closed period is refused (422).

**Savings deposit 33.3333:**
- It is not settleable before the savings approval.
- Foreign evidence is refused by the savings service itself.
- The journal is Dr cash / Cr client savings.
- After the cashier completes it, the account ledger shows 33.3333.

### 6.4 Test runs

| Run | Result |
|---|---|
| SQLite (`vendor/bin/pest`) | 93 tests: 25 passed, 68 skipped (MariaDB-only), 1 incomplete, 0 failed |
| MariaDB (`vendor/bin/pest -c phpunit.mariadb.xml`) | 93 tests: 93 passed, 1 incomplete (existing placeholder), 0 failed, 2 795 assertions |
| MariaDB with `config:cache` + `route:cache` | same result |
| Phase 5 tests alone | `SettlementHandoffTest` 6, `ProviderReconciliationTest` 9, `BankReconciliationTest` 3 — all pass |

---

## 7. Upgrade instructions

The upgrade is one additive, resumable migration: `2026_12_14_000001_v1_settlement_and_reconciliation`.

**What it adds:**
- **New columns** on `pay_transactions`, `pay_webhook_events`, `tenant_integrations`, `pay_refunds`, `acc_journal_entries`, `acc_expenses`, `pay_reconciliations`, `pay_reconciliation_lines`, `acc_bank_reconciliations` and `acc_bank_statement_lines`. All are nullable or have defaults.
- **Four new InnoDB tables:** `pay_reconciliation_imports`, `acc_bank_book_items`, `reconciliation_clearances`, `reconciliation_events`.
- **Indexes,** all explicitly named:
  - unique: settlement key, evidence reference, webhook key, import content, book line per reconciliation, active clearance;
  - lookup: source, provider reference, population, scope.
- **Permissions:** it syncs the permission catalogue and grants the default-role additions for each institution. An institution whose roles cannot be provisioned is logged as `v1.phase5.default_roles_skipped` and skipped. No customer, payment or ledger row is changed.

**When an index replaces a foreign key's index.** If a new index covers a foreign key's implicit index, InnoDB drops the implicit one. The migration recreates it under its release name.

**Procedure** (same as `V1_DATABASE_UPGRADE.md` §3):
1. Maintenance mode and a backup.
2. `php artisan v1:fingerprint --output=…/before.json`
3. `php artisan migrate --force`. If it stops, run it again: it resumes.
4. `php artisan config:cache && php artisan route:cache`
5. Generate a `webhook_key` for each integration that will receive callbacks (48 random characters). Store the provider's webhook secret in `encrypted_credentials` as `{"webhook_secret": …}`. Do this only once a real provider adapter exists (§8).
6. Configure GL mappings for the events in §1.2 and for `bank.fee`, `bank.interest` and `payment.provider_fee`. Set the `configuration` JSON as in §2, and the GL accounts of cashboxes, bank accounts and expense categories.

**Rehearsal on a copy of `msp_upgrade`** (disposable `msp_p5_rehearsal`; reports in git-ignored `storage/app/private/v1-upgrade/p5`):

| Step | Result |
|---|---|
| Full upgrade from the original export | Phase 2–5 migrations in 26 s (Phase 5: 0.3 s); a second `migrate` reports nothing to migrate |
| Phase 5 alone (rollback one step, fingerprint, re-migrate, fingerprint) | 117 tables / 3 959 rows. The differences are only: row hashes of 6 tables with new nullable columns, and 4 new tables. No row count or id changed |
| Pre-existing columns of the 10 touched tables | per-row MD5 over every original column: **identical** before and after. `pay_reconciliations`, `pay_reconciliation_lines`, `acc_bank_reconciliations`, `acc_bank_statement_lines` and `pay_transactions` are also identical to the original export |
| `migrate:rollback --step=1` | OK (refused only when V1 reconciliations or settlement keys exist; reconciliation columns are kept) |
| `v1:schema-audit` after the upgrade | no blocker. Warnings: only the reviewed `seed_like_value` and `unexpected_value` production residue (D‑7). New columns, indexes and tables are reported as `extra_*` info, because the release snapshot stays the frozen baseline |
| `SchemaUpgradeTest` | fresh install has no warning; the production-shaped upgrade is still resumable, and the Phase 5 migration re-applied afterwards restores its indexes, adding only default role provisioning |

**Legacy data:**
- Existing reconciliation rows keep `workflow` NULL and are shown read-only.
- Existing `pay_transactions` rows have no settlement state and are not touched.
- Production direction values that are neither `inbound` nor `outbound` are left as stored. They are never in a reconciliation population.

---

## 8. Limitations and what prevents sign-off

| Item | State | What is needed |
|---|---|---|
| Real provider confirmation (D‑1) | Contract, verification, deduplication, matching and the failure, late and conflict paths are implemented and tested with a test-only adapter. Production has **no adapter**, so callbacks fail closed | The provider's signature contract and sandbox credentials. Then add an adapter class and register it in `settlement.adapters`; no other code changes |
| Provider status polling ("provider confirmation" without a callback) | Not implemented: no provider API | Same as above |
| Multi-currency journals | Refused (base currency only) | An exchange-rate source and policy |
| Batched bank deposits (one statement line = several book lines) | Not supported: matching is 1:1. Such deposits appear as exceptions to investigate | Business rule for split/aggregate matching |
| Expense tax | Posted to the category GL account with the amount | A tax-account mapping if tax must be separated |
| Opening capital | A manual journal (as before); no dedicated screen | — |
| Loan disbursement settlement | Supported by the handoff (`loan_disbursement`). It cannot start from the UI because no route opens a loan account from an approved application (V1‑D46) | Loan-account opening (next phase) |
| HMAC on exports | Verifiable only with the application key | Optional: an external signing key per institution |
