# Microfinance Management System — User Manual

This is the offline counterpart of the in-app Help Centre. It describes intended workflows; your actual permissions, approval levels, and enabled features control what you can perform.

## Getting started
**Category:** Basics  
**Intended audience:** All users

Learn how to sign in, identify your workspace, and navigate the system.

### Sign in securely

1. Open your institution or platform sign-in page.
2. Enter your assigned email and password.
3. Confirm that the displayed institution and branch are correct before working with records.
4. Use My Profile to review your assigned roles, branches and permissions.
5. If two-factor sign-in is on for your login, enter the 6-digit code from your authenticator app on the next page within 5 minutes. If you have no access to the app, open *Use a recovery code instead* and enter one of your recovery codes; each works once.

### Turn on two-factor sign-in

1. Open My Profile → Security → *Set up two-factor sign-in* and confirm your password.
2. Add the key to an authenticator app (scan the link or type the key shown in groups of four).
3. Enter the 6-digit code the app shows. Two-factor sign-in is on only after this code is accepted.
4. Save the 8 recovery codes somewhere safe. They are shown once; *New recovery codes* (password required) replaces all of them.
5. To turn it off, confirm your password and enter a current code or a recovery code.

Five wrong codes at sign-in lock the second step for a minute. A code that has already been used is refused, even within its 30 seconds.

### Navigate the workspace

1. Use the sidebar to open Clients, Loans, Savings, Accounting, Payments or Reports, where your permissions allow.
2. Use page filters to choose a branch and reporting period.
3. Use the breadcrumb or dashboard to return to the main workspace.

### Page layout, loading and submitting

1. Each page shows a breadcrumb trail above the title (only links you may open), the title with the record's status, and the page's actions on the right (below the title on a phone).
2. Amounts are shown with their currency, right-aligned. Negative amounts are red and start with a minus sign.
3. On a phone, wide tables become one block per row, each value labelled with its column; nothing is hidden. Some tables scroll sideways instead: focus them and use the arrow keys.
4. A thin bar at the top of the window appears when a page takes a moment to open. It does not measure progress; press Esc to hide it.
5. When you submit a form, the button you pressed changes to what is happening, for example "Submitting for approval…". Pressing it again does nothing. The record is only "Posted" or "Approved" when the next page says so.
6. If a submission takes longer than 15 seconds, a notice tells you not to submit again. Open the record or its register (use **Check status** where shown) and look for your reference before trying anything else. A payment, deposit or withdrawal is never sent twice by the page itself.
7. If a form has an error, the page returns with your entries kept, and the cursor in the first field to correct, with the message under it.
8. The moon/sun button in the top bar switches between light and dark mode, for you only.
9. The brush icon opens **Institution branding**: the institution's accent colour, font, grey tone and corner radius. Only administrators who may change institution settings can choose them; they preview a choice at once and **Save for the institution** applies it for everyone (decision D‑39). Everyone else sees the panel read-only.

### First-time checklist

1. Update your name, phone number and password from My Profile, and upload a profile photo (PNG, JPG or WebP, up to 2 MB) under **Profile photo**. It is shown in the top bar and the menu to people in your institutions; **Remove photo** returns to your initials.
2. Confirm your assigned institution and branch.
3. Review the applicable operating procedures and approval limits with your administrator.
4. Contact support if an expected menu item is missing.

---

## Institution setup
**Category:** Administration  
**Intended audience:** Owner / administrators

Guidance for owners and authorized institution administrators.

### Institution information

1. Verify the registered legal name, contact details and institution status.
2. Confirm the base currency and operating settings.
3. Upload the institution logo where branding settings are available.
4. Check any license and subscription requirements before onboarding users.

### Follow the setup guide

1. Open Setup Guide in the sidebar (owners and staff who may view institution settings). The dashboard shows the percentage complete and the next step until setup is finished.
2. Work through the steps in order. Each step has an Open button to the screen where it is done; a step is ticked (Completed) automatically once its records exist.
3. Steps marked Done by the platform (registration, subscription, activation, financial year) are completed by the platform administrator; ask them if one stays open.
4. Turn on two-factor sign-in for every owner, add staff with their own logins and give each one a role before serving clients.

The guide has 17 steps: registration and owner, subscription, activation, owner two-factor sign-in, institution profile, branches, staff, staff roles, financial year and periods, chart of accounts, ledger mappings, cash boxes or bank accounts, KYC documents, loan products, savings products, approval limits, and customer message templates (or notifications switched off).

### Logo and branding

1. Upload the logo on **Institution settings → Institution profile** (PNG, JPG or WebP, up to 2 MB). It appears at the top of the menu for everyone in the institution.
2. Choose the institution's colours and font from the brush icon in the top bar (**Institution branding**), then **Save for the institution**.

### Configuration

1. Set up branches before allocating staff or clients.
2. Configure loan and savings products and applicable rates.
3. Review approval limits and maker-checker requirements.
4. Test the workflow using a non-production sample before going live.

---

## Branch management
**Category:** Administration  
**Intended audience:** Owner / branch managers

Branch access is determined by the institution owner and authorized administrators.

### Manage branches

1. Open the Branches module if you have the appropriate permission.
2. Create or edit a branch with its code, name and contact details.
3. Assign users to their approved branches.
4. Review branch status before processing transactions.

### Branch-level operations

1. Select a branch in supported lists and reports.
2. Verify that branch users cannot view or modify records from other branches.
3. Escalate cross-branch transfer requirements to the institution administrator.

---

## Users, roles and permissions
**Category:** Administration  
**Intended audience:** Owner / administrators

User permissions and branch assignment are enforced by the application.

### Invite and assign

1. Create or invite a user through the authorized user-management workflow.
2. Assign a role appropriate to the employee’s duties.
3. Assign branch membership and any permitted institution-wide scope.
4. Verify permissions before the user begins processing financial transactions.

### Review access

1. Open My Profile to see your own roles, branch scope and permissions.
2. An owner may have institution-wide visibility but transaction approval limits can still apply.
3. Do not share passwords or use another person’s account.
4. Request role changes from your institution administrator; profile editing cannot grant privileges.

---

## Client management and KYC
**Category:** Operations  
**Intended audience:** Client officers / managers

Client details should be accurate and supported by required identification.

### Register a client

1. Open Clients and choose New Client if permitted.
2. Enter identifying and contact details accurately.
3. Attach the required KYC documents using the document module.
4. Review for duplicate clients before saving.

### Maintain client records

1. Update contact information when verified.
2. Record guarantors and collateral in the appropriate client or loan workflow.
3. Use client status and branch filters when searching.
4. Avoid exporting personal information unless your role requires it.

---

## Loan products and pricing
**Category:** Lending  
**Intended audience:** Loan managers / administrators

Product settings determine available terms and repayment rules.

### Set up products

1. Define product name, code, permitted principal ranges and duration.
2. Configure interest and fees according to institutional policy.
3. Review repayment frequency and any grace-period rules.
4. Have an authorized approver review changes before the product is used.

### Check pricing

1. Verify the terms shown on the application against the approved product.
2. Record any exceptions through the designated approval process.

---

## Loan applications and appraisal
**Category:** Lending  
**Intended audience:** Loan officers / credit managers

A submitted application is not an approved loan.

### Create an application

1. Select an eligible client and a loan product.
2. Enter the requested amount, purpose and proposed repayment period.
3. Attach supporting documents and guarantor/collateral details where applicable.
4. Submit the application for review.

### Appraise

1. Verify KYC, repayment capacity, credit exposure and supporting documents.
2. Record findings and recommendations.
3. Return incomplete applications for correction rather than bypassing review.

---

## Approval queue and maker-checker
**Category:** Lending  
**Intended audience:** Configured approvers

Approval rights depend on configured roles, branches, levels and amount limits.

### Work your queue

1. Open Approvals → My Queue.
2. Open an application to review the requested amount, supporting information and previous decisions.
3. Check whether the application is actionable for your role and branch.
4. Approve, reject or return with the required notes.

### Important controls

1. A user should not approve their own request where maker-checker restrictions apply.
2. An institution owner is not automatically exempt from monetary approval limits.
3. If a record is missing, confirm branch access and current approval level.

### Approval limits and client exposure

1. Your limit applies to the client's total exposure, not only to this application: the client's open loan principal and approved loans not yet disbursed, plus the amount you approve, must fit within your limit.
2. The decision form shows your limit, the client's current exposure and the most you may approve. If the exposure already uses your limit, you can still reject or return the application for a higher authority.
3. At a later approval level you may approve a lower amount than the previous level, never a higher one.

---

## Loan disbursement
**Category:** Lending  
**Intended audience:** Authorized finance / loans users

Disbursement should occur only after all mandatory approvals and checks.

### Before payment

1. Confirm final approval status and approved amount.
2. Verify beneficiary details and authorized disbursement channel.
3. Review applicable fees and accounting entries.

### Complete disbursement

1. Record the transaction reference and date.
2. Confirm that the loan account and repayment schedule were created correctly.
3. Reconcile the payout against the payment or bank ledger.

---

## Loan repayments and collections
**Category:** Lending  
**Intended audience:** Cashiers / collections / loan officers

Always verify allocation and reconciliation.

### Record payment

1. Find the correct loan account.
2. Select the authorized payment channel and enter the amount/reference.
3. Verify the allocation to principal, interest, fees and penalties according to system rules.
4. Save and issue an acknowledgment if configured.

### Manage arrears

1. Use arrears reports to identify overdue accounts.
2. Record follow-up actions and agreed repayment arrangements.
3. Escalate rescheduling and write-off requests for authorization.

---

## Savings accounts and transactions
**Category:** Savings  
**Intended audience:** Savings / cashier users

Savings access and transaction rights vary by role.

### Open an account

1. Select an eligible client and savings product.
2. Confirm required documentation and account terms.
3. Submit the account for any configured approval.

### Process transactions

1. Select the account and branch.
2. Record deposits or withdrawals with a verifiable reference.
3. Check the ledger balance and transaction history.
4. Follow cash-handling and dual-control procedures.

---

## Cash, banking and reconciliation
**Category:** Finance  
**Intended audience:** Accountants / cashiers

Use authorized ledgers and reconcile regularly.

### Daily operations

1. Confirm the opening cashbox or bank position.
2. Record receipts and disbursements using the correct accounts.
3. Reconcile transactions against supporting documents.
4. Escalate unreconciled differences promptly.

### Bank reconciliation

1. Open Cash & Banking, then Bank Reconciliation, and prepare one for a bank account and period. The opening balance must equal the closing balance of the last approved reconciliation, and the period must start the day after it.
2. Import the statement lines (date, description, reference, debit, credit). Opening plus credits minus debits must equal the closing balance.
3. Review the automatic matches; match the rest manually with a note. Deposits in transit and outstanding payments from earlier periods are carried in and clear once.
4. Draft adjustment journals for bank fees and interest; each line clears only when its journal is posted.
5. Submit when the difference is 0.0000 and no exception remains. Another user approves or returns it; only an approved reconciliation can be exported.
6. Never balance with a plug: fix the underlying record, or supersede with a corrected statement. See the Reconciliation and period close guide.

---

## Accounting and journals
**Category:** Finance  
**Intended audience:** Accountants / finance managers

Journal posting and reversal require appropriate access.

### Record entries

1. Select the correct ledger accounts and transaction date.
2. Ensure total debits equal total credits.
3. Attach supporting evidence and follow review requirements.

### Close and review

1. Post or reject every journal dated in the period. A period with unposted journals cannot be closed.
2. Approve the provider and bank reconciliations for the period and post their fee and interest journals.
3. Reconcile cash, bank, loan and savings control accounts; investigate unusual balances and post authorized corrections.
4. Export the signed reconciliations and the period reports, then ask platform staff with the period-closing right (Platform Super Administrator or Platform Administrator) to close the period. A closed period accepts no postings and cannot be reopened from the screen.

---

## Payment integrations and transactions
**Category:** Finance  
**Intended audience:** Finance / payment users

External payment confirmations must be verified before fulfillment.

### Track a payment

1. Open the payment transaction register.
2. Search by reference, customer, date or status.
3. Check the provider response and internal posting status.

### Exceptions

1. Do not mark a failed or pending payment as successful without provider confirmation.
2. Settlements in exception or disputed status are resolved by an independent user with a note, after the provider confirms the facts; a disputed settlement cannot be posted.
3. Use the Payment Reconciliation screen to match provider statements; see the Reconciliation and period close guide.
4. Contact support with a transaction reference, not credentials or secret API keys.

---

## Reconciliation and period close
**Category:** Finance  
**Intended audience:** Accountants / branch managers / finance managers

Every reconciliation is prepared by one person and approved by another. Exceptions are cleared by fixing facts, never by editing a status or adding a balancing amount.

### Provider (payment) reconciliation

1. Open Payments, then Payment Reconciliation. Choose the provider account, branch, currency, direction and settlement window, and the cut-off grace in minutes.
2. Import the provider statement (reference, transaction_time, type, direction, currency, gross_amount, fee_amount, net_amount). The same file twice, or an overlapping window, is refused.
3. Review each exception: statement only, internal only, amount, currency, direction, date or type mismatch, unrecorded reversal, duplicate, ambiguous reference, fee.
4. Rematch with a reason, mark an internal-only payment inside the grace period as timing (carried once to the next window), or investigate with the provider.
5. Draft the provider fee journal; fee lines clear when that journal is posted. Recompute after each correction.
6. Submit when there is no exception and nothing is unexplained.

### Bank reconciliation

1. Open Cash & Banking, then Bank Reconciliation. Choose the bank account and period, and enter the statement opening and closing balances.
2. Import the statement lines. Opening continuity, period dates and the statement arithmetic are checked at import.
3. Match lines automatically or manually with a note. Draft fee and interest adjustment journals and post them.
4. Check the difference: statement closing plus deposits in transit minus outstanding payments, against book closing adjusted for unrecorded fees and interest. It must be 0.0000.
5. Timing items older than 180 days become exceptions and must be investigated.

### Approval and approved export

1. A different user with approve permission in the branch reviews the totals and the exception history, then approves or returns with a reason.
2. If someone else changed the reconciliation while it was open, the action is refused; reload the page.
3. Export is available only for approved or superseded reconciliations. The CSV carries a SHA-256 and an HMAC signature: file it unchanged as period evidence.
4. To correct an approved reconciliation, supersede it with a corrected statement. The approved version stays in force until the new one is approved.

### Period cut-off

1. Finish the period's postings; confirm or cancel every settlement for the period.
2. Post or reject every journal dated in the period.
3. Approve every provider window and every bank account reconciliation up to the period end.
4. Export the signed reconciliations, the trial balance and the period reports.
5. Ask platform staff with the period-closing right to close the period. Closing is refused while journals are unposted, and a closed period accepts no postings.

### Next-period carry-forward

1. The next bank reconciliation starts the day after the last approved one, with its closing balance as the opening balance.
2. Deposits in transit and outstanding payments are brought forward automatically and clear once, when the statement shows them.
3. Provider timing items are carried into the next window once; if they still do not arrive they are reported as carried unsettled.
4. Escalate any exception older than 5 working days to the branch manager.

---

## Reports and exports
**Category:** Reporting  
**Intended audience:** Authorized reporting users

Exports may contain confidential financial or personal information.

### Prepare a report

1. Open Reports and select portfolio, arrears, savings, accounting, regulatory or another available category.
2. Choose the period and branch scope you are authorized to access.
3. Review the on-screen summary and filters.
4. Export to CSV, Excel or PDF if you have export permission.

### Interpret output

1. Portfolio and arrears balances may be point-in-time snapshots rather than reconstructed historical balances.
2. Check the report date, institution, branch, currency and filters.
3. PDF output should include configured institution/branch branding.
4. Store exports securely and delete expired local copies.

---

## Subscriptions and billing
**Category:** Administration  
**Intended audience:** Owners / platform admins

Subscription visibility depends on your role and platform configuration.

### Review billing

1. Open subscription or billing settings if enabled.
2. Check the plan, billing period, invoice and payment status.
3. Contact the platform support team about account-wide billing discrepancies.

---

## Security and privacy
**Category:** Security  
**Intended audience:** All users

Follow least-privilege and institution data-protection practices.

### Account security

1. Use a strong unique password and change it in My Profile.
2. Turn on two-factor sign-in in My Profile and keep the recovery codes offline.
3. Do not disclose passwords, OTPs or API credentials.
4. Sign out from shared computers.
5. Report suspicious account activity promptly.

### Data protection

1. Access only records needed for your duties.
2. Do not export sensitive client data to personal devices without authorization.
3. Verify tenant and branch context before acting.
4. Report suspected data exposure to the platform administrator.

---

## Troubleshooting and FAQs
**Category:** Help  
**Intended audience:** All users

Basic checks before contacting support.

### Missing menu or access denied

1. Confirm the current institution and branch.
2. Open My Profile to review assigned roles and permissions.
3. Ask your administrator to verify access; never bypass permission checks.

### A report will not download

1. Check that your role includes export permission.
2. Retry with a smaller reporting period.
3. If an Excel file cannot open, verify it is a newly generated .xlsx file and contact support with the report type and timestamp.

### Cannot approve an application

1. Verify the current approval level, amount limit, branch assignment and maker-checker restrictions.
2. Confirm the application has not already been processed.

### Email or WhatsApp support unavailable

1. Ask the platform owner to configure the support email/WhatsApp contacts.
2. Check the email transport settings if support messages are not delivered.

---

## KYC and identity verification
**Category:** Operations  
**Intended audience:** Client officers / compliance

Complete due diligence before activating high-risk products.

### Identity checks

1. Collect the institution-approved identification and contact information.
2. Verify the identification against the original or approved verification source.
3. Record the verification date, result and responsible officer.
4. Escalate inconsistent or suspicious details under your compliance procedure.

### Record maintenance

1. Retain only necessary documents under your retention policy.
2. Restrict document downloads to authorized roles.
3. Update expired identification and log material changes.

---

## Guarantors and references
**Category:** Lending  
**Intended audience:** Loan officers / credit managers

Guarantor obligations require consent and verified information.

### Capture a guarantor

1. Link the guarantor to the correct client and loan application.
2. Record approved identity and contact details.
3. Verify consent and any supporting guarantees.
4. Check guarantor exposure before loan approval.

### Manage changes

1. Review release or substitution requests under your approval policy.
2. Maintain a clear audit trail of guarantor changes.

---

## Collateral and securities
**Category:** Lending  
**Intended audience:** Credit / collateral officers

Security records should be linked to the relevant loan and supporting evidence.

### Register collateral

1. Record the asset category, ownership and identifying details.
2. Attach valuation and title documents as required.
3. Link the collateral to the loan application.
4. Confirm that valuations and legal checks are current.

### Release collateral

1. Verify that release conditions have been met.
2. Obtain required approvals and retain evidence of release.
3. Update the collateral status and custody records.

---

## Documents and attachments
**Category:** Operations  
**Intended audience:** Authorized operational users

Files can contain confidential client and institution information.

### Upload

1. Choose the correct client, loan or transaction record.
2. Select the required document type and verify that the file is legible.
3. Use approved file formats and check for duplicate or obsolete versions.

### Access and retention

1. Download documents only for authorized work.
2. Do not share links publicly or place sensitive files in public web directories.
3. Follow the institution retention and disposal schedule.

---

## Repayment schedules and rescheduling
**Category:** Lending  
**Intended audience:** Credit managers / authorized staff

Schedule amendments may change accounting and borrower obligations.

### Review schedule

1. Open the loan account and inspect due dates, installment amounts and outstanding balance.
2. Compare expected installments against actual repayments and arrears.
3. Explain any schedule differences to the client.

### Reschedule

1. Record the reason, proposed terms and supporting evidence.
2. Obtain required authorization before changing terms.
3. Review the regenerated schedule and confirm the change was communicated.

---

## Collections and recovery
**Category:** Lending  
**Intended audience:** Collections / credit managers

Collection actions must comply with applicable law and institution policy.

### Prioritize cases

1. Review arrears aging, days past due and outstanding balances.
2. Assign follow-up cases to authorized collections officers.
3. Record contacts, commitments and outcomes accurately.

### Escalate

1. Use approved escalation and restructuring procedures.
2. Avoid unauthorized fees or collection actions.
3. Keep audit evidence for recovery and write-off decisions.

---

## Audit logs and compliance
**Category:** Security  
**Intended audience:** Auditors / compliance / admins

Audit data is sensitive and should be available only to designated personnel.

### Review activity

1. Open audit or compliance reports if permitted.
2. Filter by user, action, module and date.
3. Investigate unusual permission changes, transaction reversals or failed logins.

### Handle findings

1. Record the finding, supporting evidence, owner and remediation date.
2. Preserve original evidence and avoid changing historical audit events.
3. Escalate suspected misuse to the appropriate platform or institution administrator.

---

## Notifications and messaging
**Category:** Operations  
**Intended audience:** Communications / administrators

SMS, email and in-app notices may depend on enabled integrations.

### Prepare messages

1. Use approved templates for reminders, alerts and operational notices.
2. Verify recipients and ensure message content does not expose confidential balances unnecessarily.
3. Check provider configuration and sender identification before bulk dispatch.

### Delivery review

1. Monitor message delivery status and failed attempts.
2. Temporary provider errors are retried automatically after 5 and 15 minutes (3 attempts in all). A rejected message fails at once and can be retried with Retry message after correcting the cause.
3. When a message shows Delivery is unknown (a timeout or an interrupted send), it may already have arrived and is never resent automatically. Check the provider log or ask the recipient; to send it again, tick the confirmation, give a reason and choose Resend message. The resend is recorded in the audit trail.
4. Reconcile provider charges and retry only according to approved rules.

---

## API and payment integrations
**Category:** Administration  
**Intended audience:** Platform / integration administrators

Integration access and credentials require strong administrative controls.

### Configure integrations

1. Obtain official provider credentials through an authorized account.
2. Store secrets in secure environment or secrets management, never in client-side JavaScript.
3. Test in the provider sandbox where available.
4. Configure and verify signed webhooks and idempotency handling.

### Monitor

1. Review integration errors, webhook delivery and transaction reconciliation.
2. Rotate compromised credentials promptly.
3. Share only the minimum necessary data with external services.

---

## Regulatory reporting and data governance
**Category:** Reporting  
**Intended audience:** Compliance / reporting managers

Internal indicators do not automatically constitute an official regulatory return.

### Prepare data

1. Confirm the applicable reporting template, period, currency and entity scope.
2. Reconcile operational, accounting and financial totals.
3. Check for duplicates, missing values and cross-branch inconsistencies.

### Review and submit

1. Have authorized personnel validate the report.
2. Record approval and version history.
3. Use the regulator-approved submission method; do not assume the generic export fulfills statutory filing obligations.

---

## Platform administration
**Category:** Administration  
**Intended audience:** Platform administrators

Platform-level controls must remain separate from tenant business operations.

### Platform roles

1. Each platform page needs a platform role: Platform Super Administrator, Platform Administrator, Platform Billing Manager, Platform Support Agent or Platform Security Auditor. Being a platform user alone opens nothing.
2. Assign or remove roles on Platform → Users → user → Platform roles. You cannot change your own roles or grant a role with more rights than you hold, and the last Super Administrator cannot be removed.
3. Every role change is recorded with who made it and when.

### Platform and institution setup guides

1. Open Platform Setup in the sidebar to see how far the platform is set up: owner and two-factor, platform staff and roles, currencies, countries, plans, email, SMS, scheduler and the first live institution. Each step is ticked automatically when done and has a link to its screen.
2. The same page lists every institution with its setup percentage and next step. Setup guide (also on Institution onboarding and the institution page) opens the institution checklist; steps marked Done by the platform link to the platform screen, the rest are done by the institution owner.

### Manage institutions

1. Self-registered institutions wait in status pending. Check the registration and licence, then set the status to active to approve it; until then nobody can use the institution.
2. Review institution registration and onboarding status.
3. Configure approved subscription and operating parameters.
4. Verify tenant domain mapping and tenant isolation before activation.

### Operate the platform

1. Monitor background jobs, failed integrations and application health.
2. Review platform-level audit events and administrator access.
3. Coordinate backups, patching, incident response and service notices.

---

## Data exports and retention
**Category:** Reporting  
**Intended audience:** Authorized reporting users

Exported reports may remain accessible outside the application.

### Export safely

1. Choose only the branch and period required for your work.
2. Check export permission and selected format.
3. Verify the generated file opens and contains the expected institution/branch context.

### Protect exports

1. Store reports in approved encrypted locations.
2. Avoid forwarding personal or financial data to unauthorized recipients.
3. Delete temporary copies when no longer needed and follow the retention policy.

---

## Scheduled tasks, deliveries, reports and branches (V1)

### Scheduled tasks

The nightly overdue refresh, penalty assessment and savings interest accrual (through yesterday) run automatically for every active institution (decision D‑41). They run under the built-in identity **System (scheduled tasks)**, which can do only that task in that institution, cannot sign in and cannot be edited. The audit trail shows this identity as the actor. Suspended or pending institutions are skipped. The manual buttons on the loan and savings screens keep working.

Your administrator must have set up the server's scheduler (see the administrator guide). Until then, nothing runs automatically.

### Message delivery status

Email and SMS messages are sent within a minute of being queued. A message can end in one of these states:

| State | What happened |
|---|---|
| **Sent** | the provider accepted it. With a delivery report, it becomes **Delivered** |
| **Scheduled** | a temporary error occurred; the reason shows the next attempt time. Temporary errors are retried after 5, then 15 minutes |
| **Failed** | the provider rejected it, or the third attempt also failed with a temporary error |
| **Failed: delivery is unknown** | the provider did not answer in time, or sending was interrupted. The message may have arrived, so it is **not** resent automatically. Staff with the notification retry permission may resend it (D‑43): check the provider log or the recipient, tick the confirmation, give a reason and choose **Resend message**. The resend is audited |

Messages of a suspended institution wait until it is reactivated.

### Reports in more than one currency

Report totals are never added across currencies:
- if all records use one currency, the summary shows a **Currency** line;
- otherwise each figure is shown once per currency, for example *Principal outstanding (USD)*.

The regulatory return has one line per currency. CSV, Excel and PDF exports have a **Currency** column on every row.

### Branch page

On a branch's page:
- **Edit** appears only if you may change branches institution-wide;
- **Assign employees** opens the assignment form with that branch already selected;
- **Print** prints the page.

### Plan limits

Your subscription plan may limit the number of branches, clients and active users. Reaching a limit blocks new records, including reactivating a staff member (decision D‑40); the form says which limit was reached. Records you already have above the limit, for example after a move to a smaller plan, are kept and can still be edited (grandfathered); only new ones are refused until you are below the limit or the plan changes.

## Getting support

Open `/help/support` in the application. Use the email form or configured WhatsApp support link. The form sends to the official support mailbox; it does not create a support ticket. Never include passwords, OTPs, secret keys or unnecessary client personal information.
