# V1 Clients, KYC and Lending Decisions (Phase 4)

This document covers who may do what with clients, KYC, loan applications, appraisals and approval decisions. It also lists the states each record passes through and the rules the server enforces.
Codes are catalogue permission codes. They are resolved per branch by `PermissionResolver`, as described in [`V1_ACCESS.md`](V1_ACCESS.md).
"Seeded role" names the default role that holds the code after `MicrofinanceTenantRoleSeeder`. Institutions may grant codes differently.

## 1. Configuration

Each institution sets these in **Settings** (`tenant_settings`). When a value is empty, the installation default applies.

| Setting | Installation default (env) | Meaning |
|---|---|---|
| `loans.approval_levels` | `MF_LOAN_APPROVAL_LEVELS` = 1 (1–10) | Approvals from different approvers needed before an application is approved |
| `loans.require_appraisal` | `MF_LOAN_REQUIRE_APPRAISAL` = true | An appraisal of the current submission that recommends approval is required before an approval decision |
| `kyc.owner_override` | `MF_KYC_OWNER_OVERRIDE` = true | An institution owner may decide KYC that is assigned to someone else, or that they created or submitted, if they give a reason of at least 10 characters. The decision is recorded as an override |
| `kyc.legacy_verified_eligible` | `MF_KYC_LEGACY_VERIFIED_ELIGIBLE` = false | Whether legacy `kyc_status = verified` records (written before the KYC workflow) count as approved KYC for lending (decision D‑13) |

Other inputs:

- **KYC document requirements** come from `tenant_kyc_requirements` (Settings → KYC requirements):
  - Each row with `is_required` needs a document of that type.
  - The document must be verified (`verified_by` and `verified_at` set) and unexpired.
  - With `expiry_required`, it must also carry an expiry date.
  - Types are compared case- and punctuation-insensitively, so "NIDA" matches "nida" but not "National ID".
  - With no requirement configured, one verified, unexpired identity document is required (`config/kyc.php` `default_identity_types`).
  - `validation_rules` JSON is stored but not interpreted (D‑15).
- **Approval limits** come from `sys_approval_limits` with `transaction_type = loan_approval` and the product currency:
  - A limit applies when it is granted to the user directly, or to a role that applies in the application's branch.
  - Institution-scoped roles (`institution`, legacy `tenant`) assigned without a branch apply in every branch.
  - A branch role applies only where the user has a current branch assignment.
  - The highest applicable limit is the user's authority. With no limit, the user may return or reject but not approve.
  - **The limit cumulates per client exposure (decision D‑17, Phase 9B).** Exposure = outstanding principal of the client's open loans in the currency plus the full principal of approved loans not yet disbursed; closed, written-off and cancelled loans and the application being decided do not count. Exposure + approved amount must not exceed the limit. When the exposure already reaches the limit the approver may only return or reject. The client row is locked while deciding, so two approvals for one client cannot both use the same headroom.
  - A later level may approve a lower amount than the previous level, never a higher one (D‑17).
- **Product fees** come from `loan_product_fees`:
  - Only active fees are used. The method is `fixed` (amount) or `percentage` (0–100 % of the amount). The event is one of `application`, `approval`, `disbursement`, `repayment` or `closure`.
  - Any other method or event makes the product unusable until it is corrected; this is a configuration error, not a zero fee.
  - The server computes the fee quote and stores it in `loan_applications.metadata.fees`. Fees sent by the browser are discarded.
  - Upfront fees (application, approval, disbursement) must be less than the amount, both when the application is made and when it is approved.
  - Fees are not charged in Phase 4.

## 2. Clients

| Action | Code (branch of the client) | Seeded roles | Rules |
|---|---|---|---|
| Register individual or organisational client | `clients.create` | Owner, Institution Administrator, Branch Manager, Loan Officer | Individual: first and last name. Organisation (`client_type = business`): business name. The type cannot change after registration. The branch must be one the user works in. Contact, next of kin, address and employment are validated. The client starts with `kyc_status = pending` |
| Edit profile, contacts, address, employment | `clients.update` | as above | Refused while KYC is `submitted`. A material change resets approved, submitted, returned or legacy-verified KYC to `pending` (event `profile_changed`) |
| Next of kin add or edit | `clients.update` | as above | Same KYC invalidation |
| Documents upload or replace | `clients.documents.*` | as above | Private disk only. Refused while KYC is `submitted`. Upload, or a change of file, number, type or status, resets KYC to `pending` (`document_added` / `document_changed`) |
| Document download | `clients.documents.view` | as above | `?download=1` on the document page; branch-scoped; other tenants get 404 |
| Groups and membership | `clients.groups.view` / `.update` | | See the group membership rules below |
| Guarantors, collateral | `clients.guarantors.*`, `clients.collaterals.*` | | Guarantor identity numbers are stored only as a keyed digest; collateral ownership documents go to the private disk |

**Group membership rules:**
- A member must belong to the group's branch and have status active or pending.
- `joined_at` must be on or after the group's `formed_at` and not in the future.
- `left_at` must be on or after `joined_at`.
- Membership periods for the same client may not overlap. A client may rejoin after leaving, which needs migration `2026_12_13_000001`.
- Rows are never deleted; leaving sets `left_at`.

## 3. KYC lifecycle

```
           submit (maker)            approve (reviewer)
pending ───────────────► submitted ───────────────────► approved
   ▲                      │   │  return (needs_review) ──► needs_review ─┐
   │                      │   └─ reject ─────────────────► rejected ─────┤ resubmit
   │                      └──────────────────────────────────────────────┘
   └── material profile/document change (from submitted*, approved, needs_review, verified)
verified (legacy) ── resubmit ──► submitted       *changes are refused while submitted
```

| Step | Actor | Code | Server rules |
|---|---|---|---|
| Submit / resubmit | Maker (usually Loan Officer) | `clients.update` in branch | Allowed from pending, rejected, needs_review, approved or verified. Name and phone, plus one emergency contact, are required. The reviewer is chosen from active members holding `clients.kyc.verify` in the branch, and may not be the submitter or the registering user (an owner may be chosen when the owner override is on). The version increments. Event `submitted` or `resubmitted` |
| Reassign reviewer | Owner | owner | Needs a reason. The new reviewer must be independent of the submitter and the registering user. The version increments |
| Verify or reject a document | Assigned reviewer (or owner override) | `clients.kyc.verify` | KYC must be submitted. The page's `kyc_version` must be current. The file must exist. Expired documents cannot be verified |
| Approve | Assigned reviewer (or owner override) | `clients.kyc.verify` | `kyc_version` current. Not the submitter or registering user, unless owner override with a reason. Core details present. All configured requirements met. A pending client becomes `active` |
| Return (`needs_review`) / reject | same | same | Findings are required. Rejected and returned clients may be corrected and resubmitted |

**Stale decisions and audit:**
- Every decision and reassignment carries the `kyc_version` the reviewer saw. A different current version means the record changed since the page was opened, and the decision is refused.
- Every step writes `client_kyc_events`: actor, from/to status, version and notes. Decisions also write `client_kyc_reviews`.

**Legacy `verified` records** (production clients 1–3) are not changed. By default they are not eligible for new credit until they go through the workflow; this is controlled by `kyc.legacy_verified_eligible`.

## 4. Credit eligibility (the active/KYC rule)

A client is eligible for credit when:
- `status = active`, and
- KYC is `approved`, or `verified` with `kyc.legacy_verified_eligible` on.

`ClientEligibility::assertCredit` enforces this at each of these write paths:

| Write path | Where |
|---|---|
| Application create and update | `LoanApplicationService::checkReferences` |
| Application submit | `LoanApplicationService::submit` |
| Approval decision (approve only; return and reject stay possible) | `LoanApprovalService::decide` |
| Loan account opening | `LoanAccountService::openFromApprovedApplication` |
| Disbursement instruction and its approval | `LoanDisbursementService::initiate` / `approve` |

The application form lists only eligible clients.

## 5. Loan applications

```
draft ──submit──► submitted ──appraisal──► under_review ──approve (last level)──► approved
  ▲                   │  └── approve (level < required) ──► under_review ─┘
  │                   ├── return ──► returned ──edit + submit (new cycle)──► submitted
  └── edit            └── reject ──► rejected (terminal: apply again with a new application)
```

| Step | Actor | Code (application branch) | Server rules |
|---|---|---|---|
| Create draft | Loan Officer | `loans.applications.create` | Rules listed below |
| Edit (draft or returned) | Loan Officer | `loans.applications.update` in the old and new branch | Same rules. If the assigned officer can no longer originate in the branch, the editor takes the file over |
| Submit | Loan Officer / Branch Manager | `loans.applications.submit` | All of the create rules are checked again, plus the rules listed below |
| Appraise | Credit Analyst / Loan Officer | `loans.appraisals.create` / `.update` | Rules listed below |

**Create rules:**
- The client is in the branch and eligible (§4).
- If a group is given, it is active, in the same branch, and the client is a current member (joined, not left).
- The product is active and within its effective dates; the amount and term are within the product limits.
- Collateral currency equals the product currency.
- The server stores the fee quote.
- The assigned officer is the creator.

**Additional submit rules:**
- The branch is active.
- The assigned officer is still an active member who may originate in the branch.
- The guarantors and collateral the product requires are present.
- Submitting clears any previous approved amount and rejection reason.

**Appraisal rules:**
- The application is submitted or under review.
- Only one appraisal row exists per application.
- The recommended amount is not above the requested amount.
- A positive recommendation needs income above expenses plus debt.
- Appraising moves `submitted` to `under_review`.
- The appraisal is locked once a decision exists in the current cycle.
- After a return and resubmission, the old appraisal is stale (appraised before the last submission). Any authorised appraiser redoes it and becomes its officer.

## 6. Approval decisions — one rule, two entry points

Both entry points call `LoanApprovalService::decide` and differ only in the permission code:

| Entry point | Route | Code |
|---|---|---|
| Loan approval register | `POST /loans/applications/{id}/approval` (`loans.approvals.decide`) | `loans.approvals.decide` |
| Approval queue | `POST /approvals/{id}/decide` | `approvals.decide` (seeded: Branch Manager, Credit Approver) |

Rules, in order, under a row lock on the application and the client. All decision tables must be InnoDB, otherwise the service returns 503.

1. The application is visible (accessible branch), the user holds the code in its branch, and the branch is active.
2. **Stale-page protection:** the form's `decision_token` must match the current fingerprint (status, amount, submission time, last decision, appraisal). Any decision, appraisal change or resubmission made after the page was opened makes the decision fail with "changed after you opened it".
3. The status is `submitted` or `under_review`.
4. **Maker-checker:** the assigned officer and the appraiser of the current submission cannot decide. An approver decides at most once per cycle. A cycle ends with a return or rejection.
5. The level (number of approvals in the cycle + 1) is at most `loans.approval_levels`.
6. **Approve only:**
   - the credit rule (§4);
   - the appraisal requirement (current-submission appraisal recommending approval);
   - the amount is positive with at most 4 decimals;
   - it is ≤ the requested amount, ≤ the previous level's amount, ≤ the appraisal recommended amount, and within the product's minimum and maximum;
   - it is ≤ the approver's highest applicable limit;
   - upfront fees are below the amount.
7. Reject and return require notes. Rejection stores them as `rejection_reason`.
8. Outcomes:

   | Decision | Application status |
   |---|---|
   | approve at the last level | `approved`, with `approved_amount` |
   | approve at an earlier level | `under_review` |
   | return | `returned` (editable; resubmitting starts a new cycle) |
   | reject | `rejected` (terminal) |

   Each decision appends a `loan_approvals` row and an audit log entry that records the entry point.

Both screens show the same eligibility from the same service: the level, the limit, and why approval is blocked. They offer "Approve" only when the server would accept it.

**Concurrency:** `ConcurrentLoanDecisionTest` runs two separate PHP processes against a disposable database, released at the same instant, in three races:
- two approvers;
- one approver through both entry points;
- an approve against a reject.

Exactly one decision is recorded each time, and the loser gets the stale-page error. Without the row lock the test fails: a mutation check produced two approvals.

## 7. Production data notes

Findings from a disposable copy of the production export (`msp_upgrade`):

| Tenant | Finding | Effect |
|---|---|---|
| 1–3 | Clients 1–3 are legacy `verified` | Not eligible for new credit until reviewed (D‑13). Existing loan accounts are unaffected |
| 1 | KYC requirement "Document Type 1" is factory residue (D24) | Must be replaced with a real type before any approval can succeed |
| 1 | Active product fee has method `cash` and event `Charge Event 1` | The product is refused for new applications until corrected |
| 5 | Requires both `NIDA` and `passport`; its documents are typed "National ID" | Clients 8–9 are `approved` without verified documents and are preserved. Their next material change requires both documents (D‑15) |
| 5 | Application 4 (approved) | Its client is active and approved, so it is eligible |
| 5 | `client_type` "Lend" | Treated as an individual (D‑18) |

## 8. Tests

| File | Covers |
|---|---|
| `tests/Feature/V1/ClientKycWorkflowTest.php` | Individual and organisational registration with contact and employment; branch refusal; group membership dates, overlap and rejoin; guarantor digest; collateral document; private download scoping; full KYC lifecycle with configured requirements, stale versions, returns, rejection, resubmission, invalidation and audit events; self-approval and the owner-override setting; legacy verified interpretation |
| `tests/Feature/V1/LoanDecisionWorkflowTest.php` | Product terms, availability, fee quote and tampering, misconfigured fees; client eligibility at create and submit; officer standing at submit; appraisal requirement and maker-checker for officer and appraiser; amount rules; stale token; two levels across both entry points; branch-aware limits with institution and tenant scopes; return, resubmit, new cycle and re-appraisal; reject terminal and reapply; credit rule at approval, account opening and disbursement; both decision pages rendering the same rule |
| `tests/Feature/V1/ConcurrentLoanDecisionTest.php` with `tools/v1/concurrent_decision.php` | Three simultaneous-decision races in separate processes |
