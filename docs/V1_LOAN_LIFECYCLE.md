# V1 Loan Lifecycle (Phase 6)

This phase connects the loan lifecycle end to end, from final approval to closure, write-off and recovery. It
builds on the Phase 5 settlement handoff and domain journals ([`V1_PAYMENTS_LEDGER_RECONCILIATION.md`](V1_PAYMENTS_LEDGER_RECONCILIATION.md)).
It keeps the existing tables, routes, services and maker/checker posting. Nothing becomes active, paid or closed
because of evidence a user typed in. A loan changes only after a confirmed settlement and a journal that an
independent checker has posted.

## 1. Lifecycle

| Step | Entry point | Who (default grants) | What happens |
|---|---|---|---|
| Final approval | `LoanApprovalService::decide` (both decision screens) | approver with `loans.approvals.decide` | When the decision is final, the same transaction calls `LoanAccountService::openOnFinalApproval`. That opens **one** `loan_accounts` row (`pending_disbursement`, balances 0) from the sanctioned terms: approved principal, product method, rate, term, frequency and the fee snapshot. Terms that cannot form a schedule roll the decision back (`terms` error). |
| Legacy approved application | `POST loans/applications/{application}/open-account` (`loans.accounts.open`), button on the application | `loans.applications.disburse` (branch manager by grant, owner) | `openFromApprovedApplication` resumes an application that was approved before Phase 6 and has no account. It runs the same credit and terms checks. It is retry-safe: the application row is locked and any existing account is returned. |
| Disbursement instruction | `POST loans/disbursements` or `…/applications/{application}/disburse` | `loans.disbursements.create` (maker), `loans.applications.disburse` (checker) | `initiate` stores `fee_amount` (upfront fees) and `net_amount` (= principal − upfront fees, must be > 0). There is one disbursement per loan: the service refuses a second one, and the unique index `loan_disb_loan_unique` enforces it. |
| Payout settlement | Settlement screen, source `loan_disbursement` | cashier → checker confirms → accounting maker drafts → independent checker posts | The settlement amount is the **net** payout. The journal is Dr loan portfolio (principal) / Cr channel (net) / Cr fee income (upfront fees), built from the GL mappings `loan.disbursement` and `loan.disbursement.fees`. |
| Activation | Settlement completion (automatic when the poster may disburse, else the **Complete** button) | `loans.applications.disburse` | `LoanDisbursementService::finalize` checks that the payment equals the net amount, the journal equals the principal and the journal is not reversed. `activateAfterConfirmedDisbursement` then generates the **initial schedule** from the sanctioned terms, anchored on the disbursement date (`LoanTerms::initialSchedule` → `ScheduleGenerator::generate`). It refuses when a schedule already exists, checks that principal due sums to the principal exactly, and sets `active`, dates and the interest and fee receivables. |
| Receipt | `POST loans/repayments` → settlement source `loan_repayment` | cashier, checker, accounting maker and checker | `createPending` refuses an amount above the unpaid schedule less receipts already in flight (overpayment denied). The journal is split by the allocation preview: principal to the portfolio, and interest, fees and penalty to income (`loan.repayment`, `.interest`, `.fees`, `.penalty`). Only one receipt per loan may be in journal at a time. |
| Posting | Settlement completion → `LoanRepaymentService::postConfirmed` | cashier (`loans.repayments.create`) | This step re-allocates under the loan lock and refuses if the split differs from the posted journal (the settlement becomes an exception). It writes the allocations, schedule `*_paid`, loan balances and penalty paid amounts. It recomputes days past due and status, and closes the loan once (`loan.account.closed` audit) when every balance is zero. |
| Reversal | `POST loans/repayments/{repayment}/reverse` | maker `loans.repayments.reverse`; independent accounting checker | Step 1 drafts a linked compensating journal (`JournalService::prepareReversal`). Step 2 is the checker posting it; a posting hook then applies `reverseConfirmed`. If the poster lacks the permission, pressing the reverse button again applies it. The latest receipt must be reversed first. Reversal undoes the allocations, penalty payments, closure (`loan.account.reopened`) and delinquency, exactly once. |
| Overdue | `POST loans/overdue/refresh` (all) and `…/{id}/refresh` | `loans.overdue.*` | `LoanDelinquency::apply` sets `days_past_due` from the earliest unpaid installment and moves the status between `active` and `overdue`. |
| Penalty assessment | `POST loans/accounts/{loan}/penalties/assess` | `loans.penalties.assess` (Collections Officer, Branch Manager) | Applies the product rule (`penalty_method` fixed or percentage of the overdue installment, `penalty_rate`, `grace_period_days`). There is one penalty per late installment (`late_payment:S{schedule}`, unique index `loan_pen_schedule_rule_unique`), so a rerun adds nothing. Products whose rule is not fixed or percentage are not assessed. |
| Penalty waiver | `POST loans/penalties/{penalty}/waivers`, `…/waivers/{waiver}/decide` | maker `assess`, checker `loans.penalties.waive` (not the maker) | On approval, the penalty, schedule and loan balances are reduced. One pending waiver per penalty, and no more than the unpaid penalty. |
| Rescheduling | request → decide → `POST loans/reschedules/{id}/apply` | `loans.reschedules.create` / `.decide` | Generates the new plan from the approved terms; the approved maturity is the last due date. Installments with payments are kept unchanged. Overdue interest, unpaid fees and unpaid penalties are carried forward (penalty records are re-pointed, not deleted), and principal must reconcile. This is a separate path from initial generation. |
| Write-off | request → decide → `POST loans/write-offs/{id}/journal` → checker posts → (hook or `…/finalize`) | `loans.write_offs.*`; accounting maker and checker | The journal is **principal only** (Dr loan loss / Cr portfolio, mapping `loan.write_off`). It is refused while a receipt is settled or in journal. After posting, the loan becomes `written_off`, days past due goes to 0, and receipts that were keyed but not settled are cancelled. Paid allocations stay. |
| Recovery | `GET/POST loans/recoveries/create` → settlement source `loan_recovery` | `loans.recoveries.create` | The recovery is recorded as pending and settled like any receipt (Dr channel / Cr recoveries income, mapping `loan.recovery`). It may not exceed the written-off claim (principal, interest, fees and penalty) less earlier recoveries. |

## 2. Accounting rules (decisions D‑24, D‑25)

- **Cash basis for income (D‑24).** Only principal is carried on the balance sheet (loan portfolio account).
  - Interest, fees and penalties are receivables on the schedule and the loan record. They become income when cash arrives, through the split repayment journal.
  - Penalty assessment and waiver therefore post no journal.
  - Write-off removes only principal from the books.
  - Recoveries are income.
- **Fees (D‑25).**
  - Fees charged at application, approval or disbursement are withheld from the payout.
  - Fees charged per repayment are spread evenly over the installments; closure fees go on the last installment.
  - A percentage fee uses the rate snapshot on the approved principal.
  - A legacy application without a fee snapshot (`metadata.fees`) uses the product's current fees.
- **Reconciliation.** The loan screen shows `LoanLedgerReconciliation::check`, which reports:
  - the unpaid schedule against the loan balances;
  - the allocations against schedule paid amounts;
  - the posted portfolio GL lines for the loan against principal outstanding;
  - each income account against the allocations and withheld fees mapped to it.

  Every lifecycle test asserts that all checks agree.

## 3. Schedule terms

`ScheduleGenerator::generate` supports the methods `flat` and `reducing_balance` (annuity; `declining_balance` is treated the same).

| Frequency | Term units |
|---|---|
| daily, weekly, biweekly, monthly, quarterly, yearly | days, weeks, months, years |

Singular and alias spellings (`month`, `annually`, `fortnightly`) are normalised.

**Limitation:** a term that is not a whole number of repayment periods is refused at approval, for example 30 days repaid monthly (decision D‑27). Production product 5 (daily, 30 days) is supported.

## 4. Schema (migration `2026_12_15_000001_v1_loan_lifecycle`)

The migration is additive and resumable:

- **New columns, all nullable:**
  - `loan_disbursements.fee_amount`, `net_amount`;
  - `acc_journal_entries.domain_lines` (the stored component split, checked again at posting);
  - `loan_recoveries.status`, `requested_by`, `branch_id`, `currency_code`.
- **New InnoDB table** `loan_penalty_waivers`.
- **Unique indexes** `loan_disb_loan_unique`, `loan_pen_schedule_rule_unique` and `loan_recoveries_payment_unique`. Each is added only when existing rows have no duplicates; otherwise it is skipped and logged as `v1.phase6.unique_index_skipped`.
- **Permission codes** `loans.penalties.assess` and `loans.penalties.waive`, plus default role grants (D‑26).
- **Rollback:** `down()` refuses once Phase 6 data exists.

**Rehearsal on a copy of `msp_upgrade`:**

1. Fingerprint, then migrate.
2. Roll back one step, fingerprint, then re-migrate Phase 6 only. Phase 6 differences are limited to:
   - the new nullable columns (whole-row hash and decimal totals of `loan_disbursements`, `loan_recoveries` and `acc_journal_entries`);
   - the new table.
3. Per-row MD5 of the original columns of `loan_disbursements`, `loan_recoveries`, `acc_journal_entries`, `loan_penalties`, `loan_schedules`, `loan_accounts`, `loan_repayments` and `loan_applications` is identical to the source.
4. A rerun is a no-op, and all three unique indexes were added.
5. The legacy approved application (tenant 5, application 4) opened one `pending_disbursement` account; a retry returned the same account.
6. The copy was dropped.

## 5. GL mappings the institution must configure

| Event | Debit | Credit |
|---|---|---|
| `loan.disbursement` | loan portfolio | channel |
| `loan.disbursement.fees` | (portfolio) | fee income |
| `loan.repayment` | channel | loan portfolio |
| `loan.repayment.interest` | channel | interest income |
| `loan.repayment.fees` | channel | fee income |
| `loan.repayment.penalty` | channel | penalty income |
| `loan.write_off` | loan loss expense | loan portfolio |
| `loan.recovery` | channel | recoveries income |

A missing mapping stops the journal draft with a message; nothing is posted.

## 6. Tests

| Test | Proves |
|---|---|
| `LoanLifecycleTest::test_final_approval_opens…` | Final approval opens exactly one account, and a repeated decision or the open-account route does not add another. A legacy approved application (production shape: daily, 30 days, no fee snapshot) opens through the screen: the officer gets 403, a retry returns the same account, it disburses net of the application fee, and the repayment fee is spread over 30 installments. Unschedulable terms roll back the decision. |
| `…test_disbursement_settles_once…` | Duplicate disbursement is refused by the service and by the database. The payout is net. Neither evidence nor confirmation activates the loan. The 3-line journal is checked. Activation generates the exact flat schedule, and retrying completion is harmless. |
| `…test_partial_late_reversed_retried_and_final…` | Covers partial, late (after overdue and penalties), reversed (maker/checker; older receipts blocked), retried and final receipts. Overpayment is denied. The loan closes once, and a receipt after closure is refused. GL income is 18000 interest, 13000 fees and 5000 penalty, the portfolio is 0, and every reconciliation check agrees. |
| `…test_waiver_reschedule_write_off_and_recovery…` | Waiver maker/checker; reschedule with paid history and penalty links preserved; principal-only write-off journal and cancellation of unsettled receipts; recovery through settlement with over-recovery refused; screens render. |
| `ConcurrentLoanReceiptTest` (separate processes, disposable `msp_p6_concurrency_test`) | Two full-balance receipts keyed at once: one is accepted. The same final settlement completed twice at once: one allocation set, closed once. A new receipt keyed while the final one completes is refused, and the loan closes once. |
| `MoneyRollbackTest` (penalty) | Assessment and waiver decisions roll back completely on injected failures. |
| `LoanDecisionWorkflowTest` | Final approval opens the account. A legacy application is refused while the client is suspended and resumes after reactivation. |
| `SchemaUpgradeTest` | The Phase 6 migration is resumable on a production-shaped upgraded database and changes no customer rows. |
