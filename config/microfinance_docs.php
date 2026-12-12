<?php

return [
    [
        'slug' => 'getting-started',
        'title' => 'Getting started',
        'category' => 'Basics',
        'subtitle' => 'Start using your workspace',
        'intro' => 'Learn how to sign in, identify your workspace, and navigate the system.',
        'audience' => 'All users',
        'sections' => [
            [
                'heading' => 'Sign in securely',
                'steps' => [
                    'Open your institution or platform sign-in page.',
                    'Enter your assigned email and password.',
                    'Confirm that the displayed institution and branch are correct before working with records.',
                    'Use My Profile to review your assigned roles, branches and permissions, and to upload or remove your profile photo (PNG, JPG or WebP, up to 2 MB).',
                    'If two-factor sign-in is on for your login, enter the 6-digit code from your authenticator app on the next page within 5 minutes. Without the app, choose Use a recovery code instead; each recovery code works once.',
                ],
            ],
            [
                'heading' => 'Turn on two-factor sign-in',
                'steps' => [
                    'Open My Profile, then Security, choose Set up two-factor sign-in and confirm your password.',
                    'Add the key to an authenticator app: open the link or type the key shown in groups of four.',
                    'Enter the 6-digit code the app shows. Two-factor sign-in is on only after this code is accepted.',
                    'Save the 8 recovery codes somewhere safe. They are shown once; New recovery codes (password required) replaces all of them.',
                    'Five wrong codes lock the second step for a minute. A code that was already used is refused.',
                ],
            ],
            [
                'heading' => 'Navigate the workspace',
                'steps' => [
                    'Use the sidebar to open Clients, Loans, Savings, Accounting, Payments or Reports, where your permissions allow.',
                    'Use page filters to choose a branch and reporting period.',
                    'Use the breadcrumb or dashboard to return to the main workspace.',
                ],
            ],
            [
                'heading' => 'First-time checklist',
                'steps' => [
                    'Update your name, phone number and password from My Profile.',
                    'Confirm your assigned institution and branch.',
                    'Review the applicable operating procedures and approval limits with your administrator.',
                    'Contact support if an expected menu item is missing.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'institution-setup',
        'title' => 'Institution setup',
        'category' => 'Administration',
        'subtitle' => 'Institution settings and operating structure',
        'intro' => 'Guidance for owners and authorized institution administrators.',
        'audience' => 'Owner / administrators',
        'sections' => [
            [
                'heading' => 'Institution information',
                'steps' => [
                    'Verify the registered legal name, contact details and institution status.',
                    'Confirm the base currency and operating settings.',
                    'Upload the institution logo on Institution settings, Institution profile (PNG, JPG or WebP, up to 2 MB); it appears at the top of the menu for everyone in the institution.',
                    'Choose the institution colours and font from the brush icon in the top bar (Institution branding) and select Save for the institution. Only administrators who may change institution settings can do this.',
                    'Check any license and subscription requirements before onboarding users.',
                ],
            ],
            [
                'heading' => 'Follow the setup guide',
                'steps' => [
                    'Open Setup Guide in the sidebar (owners and staff who may view institution settings). The dashboard shows the percentage complete and the next step until setup is finished.',
                    'Work through the steps in order. Each step has an Open button to the screen where it is done; a step is ticked (Completed) automatically once its records exist.',
                    'Steps marked Done by the platform (registration, subscription, activation, financial year) are completed by the platform administrator; ask them if one stays open.',
                    'Turn on two-factor sign-in for every owner, add staff with their own logins and give each one a role before serving clients.',
                ],
            ],
            [
                'heading' => 'Configuration',
                'steps' => [
                    'Set up branches before allocating staff or clients.',
                    'Configure loan and savings products and applicable rates.',
                    'Review approval limits and maker-checker requirements.',
                    'Test the workflow using a non-production sample before going live.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'branches',
        'title' => 'Branch management',
        'category' => 'Administration',
        'subtitle' => 'Create and maintain branch workspaces',
        'intro' => 'Branch access is determined by the institution owner and authorized administrators.',
        'audience' => 'Owner / branch managers',
        'sections' => [
            [
                'heading' => 'Manage branches',
                'steps' => [
                    'Open the Branches module if you have the appropriate permission.',
                    'Create or edit a branch with its code, name and contact details.',
                    'Assign users to their approved branches.',
                    'Review branch status before processing transactions.',
                ],
            ],
            [
                'heading' => 'Branch-level operations',
                'steps' => [
                    'Select a branch in supported lists and reports.',
                    'Verify that branch users cannot view or modify records from other branches.',
                    'Escalate cross-branch transfer requirements to the institution administrator.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'users-and-access',
        'title' => 'Users, roles and permissions',
        'category' => 'Administration',
        'subtitle' => 'Understand access rights and approvals',
        'intro' => 'User permissions and branch assignment are enforced by the application.',
        'audience' => 'Owner / administrators',
        'sections' => [
            [
                'heading' => 'Invite and assign',
                'steps' => [
                    'Create or invite a user through the authorized user-management workflow.',
                    'Assign a role appropriate to the employee’s duties.',
                    'Assign branch membership and any permitted institution-wide scope.',
                    'Verify permissions before the user begins processing financial transactions.',
                ],
            ],
            [
                'heading' => 'Review access',
                'steps' => [
                    'Open My Profile to see your own roles, branch scope and permissions.',
                    'An owner may have institution-wide visibility but transaction approval limits can still apply.',
                    'Do not share passwords or use another person’s account.',
                    'Request role changes from your institution administrator; profile editing cannot grant privileges.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'clients',
        'title' => 'Client management and KYC',
        'category' => 'Operations',
        'subtitle' => 'Register and maintain borrower and depositor profiles',
        'intro' => 'Client details should be accurate and supported by required identification.',
        'audience' => 'Client officers / managers',
        'sections' => [
            [
                'heading' => 'Register a client',
                'steps' => [
                    'Open Clients and choose New Client if permitted.',
                    'Enter identifying and contact details accurately.',
                    'Attach the required KYC documents using the document module.',
                    'Review for duplicate clients before saving.',
                ],
            ],
            [
                'heading' => 'Maintain client records',
                'steps' => [
                    'Update contact information when verified.',
                    'Record guarantors and collateral in the appropriate client or loan workflow.',
                    'Use client status and branch filters when searching.',
                    'Avoid exporting personal information unless your role requires it.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'loan-products',
        'title' => 'Loan products and pricing',
        'category' => 'Lending',
        'subtitle' => 'Configure available lending products',
        'intro' => 'Product settings determine available terms and repayment rules.',
        'audience' => 'Loan managers / administrators',
        'sections' => [
            [
                'heading' => 'Set up products',
                'steps' => [
                    'Define product name, code, permitted principal ranges and duration.',
                    'Configure interest and fees according to institutional policy.',
                    'Review repayment frequency and any grace-period rules.',
                    'Have an authorized approver review changes before the product is used.',
                ],
            ],
            [
                'heading' => 'Check pricing',
                'steps' => [
                    'Verify the terms shown on the application against the approved product.',
                    'Record any exceptions through the designated approval process.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'loan-applications',
        'title' => 'Loan applications and appraisal',
        'category' => 'Lending',
        'subtitle' => 'Submit and assess credit applications',
        'intro' => 'A submitted application is not an approved loan.',
        'audience' => 'Loan officers / credit managers',
        'sections' => [
            [
                'heading' => 'Create an application',
                'steps' => [
                    'Select an eligible client and a loan product.',
                    'Enter the requested amount, purpose and proposed repayment period.',
                    'Attach supporting documents and guarantor/collateral details where applicable.',
                    'Submit the application for review.',
                ],
            ],
            [
                'heading' => 'Appraise',
                'steps' => [
                    'Verify KYC, repayment capacity, credit exposure and supporting documents.',
                    'Record findings and recommendations.',
                    'Return incomplete applications for correction rather than bypassing review.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'approvals',
        'title' => 'Approval queue and maker-checker',
        'category' => 'Lending',
        'subtitle' => 'Review pending credit decisions',
        'intro' => 'Approval rights depend on configured roles, branches, levels and amount limits.',
        'audience' => 'Configured approvers',
        'sections' => [
            [
                'heading' => 'Work your queue',
                'steps' => [
                    'Open Approvals → My Queue.',
                    'Open an application to review the requested amount, supporting information and previous decisions.',
                    'Check whether the application is actionable for your role and branch.',
                    'Approve, reject or return with the required notes.',
                ],
            ],
            [
                'heading' => 'Important controls',
                'steps' => [
                    'A user should not approve their own request where maker-checker restrictions apply.',
                    'An institution owner is not automatically exempt from monetary approval limits.',
                    'If a record is missing, confirm branch access and current approval level.',
                ],
            ],
            [
                'heading' => 'Approval limits and client exposure',
                'steps' => [
                    'Your limit applies to the client\'s total exposure, not only to this application: the client\'s open loan principal and approved loans not yet disbursed, plus the amount you approve, must fit within your limit.',
                    'The decision form shows your limit, the client\'s current exposure and the most you may approve. If the exposure already uses your limit, you can still reject or return the application for a higher authority.',
                    'At a later approval level you may approve a lower amount than the previous level, never a higher one.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'loan-disbursement',
        'title' => 'Loan disbursement',
        'category' => 'Lending',
        'subtitle' => 'Release approved loans safely',
        'intro' => 'Disbursement should occur only after all mandatory approvals and checks.',
        'audience' => 'Authorized finance / loans users',
        'sections' => [
            [
                'heading' => 'Before payment',
                'steps' => [
                    'Confirm final approval status and approved amount.',
                    'Verify beneficiary details and authorized disbursement channel.',
                    'Review applicable fees and accounting entries.',
                ],
            ],
            [
                'heading' => 'Complete disbursement',
                'steps' => [
                    'Record the transaction reference and date.',
                    'Confirm that the loan account and repayment schedule were created correctly.',
                    'Reconcile the payout against the payment or bank ledger.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'repayments',
        'title' => 'Loan repayments and collections',
        'category' => 'Lending',
        'subtitle' => 'Record repayments and follow up arrears',
        'intro' => 'Always verify allocation and reconciliation.',
        'audience' => 'Cashiers / collections / loan officers',
        'sections' => [
            [
                'heading' => 'Record payment',
                'steps' => [
                    'Find the correct loan account.',
                    'Select the authorized payment channel and enter the amount/reference.',
                    'Verify the allocation to principal, interest, fees and penalties according to system rules.',
                    'Save and issue an acknowledgment if configured.',
                ],
            ],
            [
                'heading' => 'Manage arrears',
                'steps' => [
                    'Use arrears reports to identify overdue accounts.',
                    'Record follow-up actions and agreed repayment arrangements.',
                    'Escalate rescheduling and write-off requests for authorization.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'savings',
        'title' => 'Savings accounts and transactions',
        'category' => 'Savings',
        'subtitle' => 'Open and operate savings accounts',
        'intro' => 'Savings access and transaction rights vary by role.',
        'audience' => 'Savings / cashier users',
        'sections' => [
            [
                'heading' => 'Open an account',
                'steps' => [
                    'Select an eligible client and savings product.',
                    'Confirm required documentation and account terms.',
                    'Submit the account for any configured approval.',
                ],
            ],
            [
                'heading' => 'Process transactions',
                'steps' => [
                    'Select the account and branch.',
                    'Record deposits or withdrawals with a verifiable reference.',
                    'Check the ledger balance and transaction history.',
                    'Follow cash-handling and dual-control procedures.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'cash-and-banking',
        'title' => 'Cash, banking and reconciliation',
        'category' => 'Finance',
        'subtitle' => 'Control cashboxes and bank movements',
        'intro' => 'Use authorized ledgers and reconcile regularly.',
        'audience' => 'Accountants / cashiers',
        'sections' => [
            [
                'heading' => 'Daily operations',
                'steps' => [
                    'Confirm the opening cashbox or bank position.',
                    'Record receipts and disbursements using the correct accounts.',
                    'Reconcile transactions against supporting documents.',
                    'Escalate unreconciled differences promptly.',
                ],
            ],
            [
                'heading' => 'Bank reconciliation',
                'steps' => [
                    'Open Cash & Banking, then Bank Reconciliation, and prepare one for a bank account and period. The opening balance must equal the closing balance of the last approved reconciliation, and the period must start the day after it.',
                    'Import the statement lines (date, description, reference, debit, credit). Opening plus credits minus debits must equal the closing balance.',
                    'Review the automatic matches; match the rest manually with a note. Deposits in transit and outstanding payments from earlier periods are carried in and clear once.',
                    'Draft adjustment journals for bank fees and interest; each line clears only when its journal is posted.',
                    'Submit when the difference is 0.0000 and no exception remains. Another user approves or returns it; only an approved reconciliation can be exported.',
                    'Never balance with a plug: fix the underlying record, or supersede with a corrected statement. See the Reconciliation and period close guide.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'accounting',
        'title' => 'Accounting and journals',
        'category' => 'Finance',
        'subtitle' => 'Understand the general ledger',
        'intro' => 'Journal posting and reversal require appropriate access.',
        'audience' => 'Accountants / finance managers',
        'sections' => [
            [
                'heading' => 'Record entries',
                'steps' => [
                    'Select the correct ledger accounts and transaction date.',
                    'Ensure total debits equal total credits.',
                    'Attach supporting evidence and follow review requirements.',
                ],
            ],
            [
                'heading' => 'Close and review',
                'steps' => [
                    'Post or reject every journal dated in the period. A period with unposted journals cannot be closed.',
                    'Approve the provider and bank reconciliations for the period and post their fee and interest journals.',
                    'Reconcile cash, bank, loan and savings control accounts; investigate unusual balances and post authorized corrections.',
                    'Export the signed reconciliations and the period reports, then ask platform staff with the period-closing right (Platform Super Administrator or Platform Administrator) to close the period. A closed period accepts no postings and cannot be reopened from the screen.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'payments',
        'title' => 'Payment integrations and transactions',
        'category' => 'Finance',
        'subtitle' => 'Monitor electronic payment flows',
        'intro' => 'External payment confirmations must be verified before fulfillment.',
        'audience' => 'Finance / payment users',
        'sections' => [
            [
                'heading' => 'Track a payment',
                'steps' => [
                    'Open the payment transaction register.',
                    'Search by reference, customer, date or status.',
                    'Check the provider response and internal posting status.',
                ],
            ],
            [
                'heading' => 'Exceptions',
                'steps' => [
                    'Do not mark a failed or pending payment as successful without provider confirmation.',
                    'Settlements in exception or disputed status are resolved by an independent user with a note, after the provider confirms the facts; a disputed settlement cannot be posted.',
                    'Use the Payment Reconciliation screen to match provider statements; see the Reconciliation and period close guide.',
                    'Contact support with a transaction reference, not credentials or secret API keys.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'reconciliation',
        'title' => 'Reconciliation and period close',
        'category' => 'Finance',
        'subtitle' => 'Provider and bank reconciliation, exceptions, cut-off and carry-forward',
        'intro' => 'Every reconciliation is prepared by one person and approved by another. Exceptions are cleared by fixing facts, never by editing a status or adding a balancing amount.',
        'audience' => 'Accountants / branch managers / finance managers',
        'sections' => [
            [
                'heading' => 'Provider (payment) reconciliation',
                'steps' => [
                    'Open Payments, then Payment Reconciliation. Choose the provider account, branch, currency, direction and settlement window, and the cut-off grace in minutes.',
                    'Import the provider statement (reference, transaction_time, type, direction, currency, gross_amount, fee_amount, net_amount). The same file twice, or an overlapping window, is refused.',
                    'Review each exception: statement only, internal only, amount, currency, direction, date or type mismatch, unrecorded reversal, duplicate, ambiguous reference, fee.',
                    'Rematch with a reason, mark an internal-only payment inside the grace period as timing (carried once to the next window), or investigate with the provider.',
                    'Draft the provider fee journal; fee lines clear when that journal is posted. Recompute after each correction.',
                    'Submit when there is no exception and nothing is unexplained.',
                ],
            ],
            [
                'heading' => 'Bank reconciliation',
                'steps' => [
                    'Open Cash & Banking, then Bank Reconciliation. Choose the bank account and period, and enter the statement opening and closing balances.',
                    'Import the statement lines. Opening continuity, period dates and the statement arithmetic are checked at import.',
                    'Match lines automatically or manually with a note. Draft fee and interest adjustment journals and post them.',
                    'Check the difference: statement closing plus deposits in transit minus outstanding payments, against book closing adjusted for unrecorded fees and interest. It must be 0.0000.',
                    'Timing items older than 180 days become exceptions and must be investigated.',
                ],
            ],
            [
                'heading' => 'Approval and approved export',
                'steps' => [
                    'A different user with approve permission in the branch reviews the totals and the exception history, then approves or returns with a reason.',
                    'If someone else changed the reconciliation while it was open, the action is refused; reload the page.',
                    'Export is available only for approved or superseded reconciliations. The CSV carries a SHA-256 and an HMAC signature: file it unchanged as period evidence.',
                    'To correct an approved reconciliation, supersede it with a corrected statement. The approved version stays in force until the new one is approved.',
                ],
            ],
            [
                'heading' => 'Period cut-off',
                'steps' => [
                    'Finish the period\'s postings; confirm or cancel every settlement for the period.',
                    'Post or reject every journal dated in the period.',
                    'Approve every provider window and every bank account reconciliation up to the period end.',
                    'Export the signed reconciliations, the trial balance and the period reports.',
                    'Ask platform staff with the period-closing right to close the period. Closing is refused while journals are unposted, and a closed period accepts no postings.',
                ],
            ],
            [
                'heading' => 'Next-period carry-forward',
                'steps' => [
                    'The next bank reconciliation starts the day after the last approved one, with its closing balance as the opening balance.',
                    'Deposits in transit and outstanding payments are brought forward automatically and clear once, when the statement shows them.',
                    'Provider timing items are carried into the next window once; if they still do not arrive they are reported as carried unsettled.',
                    'Escalate any exception older than 5 working days to the branch manager.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'reports',
        'title' => 'Reports and exports',
        'category' => 'Reporting',
        'subtitle' => 'Generate institution and branch reports',
        'intro' => 'Exports may contain confidential financial or personal information.',
        'audience' => 'Authorized reporting users',
        'sections' => [
            [
                'heading' => 'Prepare a report',
                'steps' => [
                    'Open Reports and select portfolio, arrears, savings, accounting, regulatory or another available category.',
                    'Choose the period and branch scope you are authorized to access.',
                    'Review the on-screen summary and filters.',
                    'Export to CSV, Excel or PDF if you have export permission.',
                ],
            ],
            [
                'heading' => 'Interpret output',
                'steps' => [
                    'Portfolio and arrears balances may be point-in-time snapshots rather than reconstructed historical balances.',
                    'Check the report date, institution, branch, currency and filters.',
                    'PDF output should include configured institution/branch branding.',
                    'Store exports securely and delete expired local copies.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'subscriptions',
        'title' => 'Subscriptions and billing',
        'category' => 'Administration',
        'subtitle' => 'Manage the institution subscription',
        'intro' => 'Subscription visibility depends on your role and platform configuration.',
        'audience' => 'Owners / platform admins',
        'sections' => [
            [
                'heading' => 'Review billing',
                'steps' => [
                    'Open subscription or billing settings if enabled.',
                    'Check the plan, billing period, invoice and payment status.',
                    'Contact the platform support team about account-wide billing discrepancies.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'security',
        'title' => 'Security and privacy',
        'category' => 'Security',
        'subtitle' => 'Protect user accounts and client data',
        'intro' => 'Follow least-privilege and institution data-protection practices.',
        'audience' => 'All users',
        'sections' => [
            [
                'heading' => 'Account security',
                'steps' => [
                    'Use a strong unique password and change it in My Profile.',
                    'Turn on two-factor sign-in in My Profile and keep the recovery codes offline.',
                    'Do not disclose passwords, OTPs or API credentials.',
                    'Sign out from shared computers.',
                    'Report suspicious account activity promptly.',
                ],
            ],
            [
                'heading' => 'Data protection',
                'steps' => [
                    'Access only records needed for your duties.',
                    'Do not export sensitive client data to personal devices without authorization.',
                    'Verify tenant and branch context before acting.',
                    'Report suspected data exposure to the platform administrator.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'troubleshooting',
        'title' => 'Troubleshooting and FAQs',
        'category' => 'Help',
        'subtitle' => 'Resolve common issues',
        'intro' => 'Basic checks before contacting support.',
        'audience' => 'All users',
        'sections' => [
            [
                'heading' => 'Missing menu or access denied',
                'steps' => [
                    'Confirm the current institution and branch.',
                    'Open My Profile to review assigned roles and permissions.',
                    'Ask your administrator to verify access; never bypass permission checks.',
                ],
            ],
            [
                'heading' => 'A report will not download',
                'steps' => [
                    'Check that your role includes export permission.',
                    'Retry with a smaller reporting period.',
                    'If an Excel file cannot open, verify it is a newly generated .xlsx file and contact support with the report type and timestamp.',
                ],
            ],
            [
                'heading' => 'Cannot approve an application',
                'steps' => [
                    'Verify the current approval level, amount limit, branch assignment and maker-checker restrictions.',
                    'Confirm the application has not already been processed.',
                ],
            ],
            [
                'heading' => 'Email or WhatsApp support unavailable',
                'steps' => [
                    'Ask the platform owner to configure the support email/WhatsApp contacts.',
                    'Check the email transport settings if support messages are not delivered.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'client-kyc',
        'title' => 'KYC and identity verification',
        'category' => 'Operations',
        'subtitle' => 'Verify client identity and compliance',
        'intro' => 'Complete due diligence before activating high-risk products.',
        'audience' => 'Client officers / compliance',
        'sections' => [
            [
                'heading' => 'Identity checks',
                'steps' => [
                    'Collect the institution-approved identification and contact information.',
                    'Verify the identification against the original or approved verification source.',
                    'Record the verification date, result and responsible officer.',
                    'Escalate inconsistent or suspicious details under your compliance procedure.',
                ],
            ],
            [
                'heading' => 'Record maintenance',
                'steps' => [
                    'Retain only necessary documents under your retention policy.',
                    'Restrict document downloads to authorized roles.',
                    'Update expired identification and log material changes.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'guarantors',
        'title' => 'Guarantors and references',
        'category' => 'Lending',
        'subtitle' => 'Maintain guarantor relationships',
        'intro' => 'Guarantor obligations require consent and verified information.',
        'audience' => 'Loan officers / credit managers',
        'sections' => [
            [
                'heading' => 'Capture a guarantor',
                'steps' => [
                    'Link the guarantor to the correct client and loan application.',
                    'Record approved identity and contact details.',
                    'Verify consent and any supporting guarantees.',
                    'Check guarantor exposure before loan approval.',
                ],
            ],
            [
                'heading' => 'Manage changes',
                'steps' => [
                    'Review release or substitution requests under your approval policy.',
                    'Maintain a clear audit trail of guarantor changes.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'collateral',
        'title' => 'Collateral and securities',
        'category' => 'Lending',
        'subtitle' => 'Register, value and release collateral',
        'intro' => 'Security records should be linked to the relevant loan and supporting evidence.',
        'audience' => 'Credit / collateral officers',
        'sections' => [
            [
                'heading' => 'Register collateral',
                'steps' => [
                    'Record the asset category, ownership and identifying details.',
                    'Attach valuation and title documents as required.',
                    'Link the collateral to the loan application.',
                    'Confirm that valuations and legal checks are current.',
                ],
            ],
            [
                'heading' => 'Release collateral',
                'steps' => [
                    'Verify that release conditions have been met.',
                    'Obtain required approvals and retain evidence of release.',
                    'Update the collateral status and custody records.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'documents',
        'title' => 'Documents and attachments',
        'category' => 'Operations',
        'subtitle' => 'Manage files safely',
        'intro' => 'Files can contain confidential client and institution information.',
        'audience' => 'Authorized operational users',
        'sections' => [
            [
                'heading' => 'Upload',
                'steps' => [
                    'Choose the correct client, loan or transaction record.',
                    'Select the required document type and verify that the file is legible.',
                    'Use approved file formats and check for duplicate or obsolete versions.',
                ],
            ],
            [
                'heading' => 'Access and retention',
                'steps' => [
                    'Download documents only for authorized work.',
                    'Do not share links publicly or place sensitive files in public web directories.',
                    'Follow the institution retention and disposal schedule.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'repayment-schedules',
        'title' => 'Repayment schedules and rescheduling',
        'category' => 'Lending',
        'subtitle' => 'Review expected installments and changes',
        'intro' => 'Schedule amendments may change accounting and borrower obligations.',
        'audience' => 'Credit managers / authorized staff',
        'sections' => [
            [
                'heading' => 'Review schedule',
                'steps' => [
                    'Open the loan account and inspect due dates, installment amounts and outstanding balance.',
                    'Compare expected installments against actual repayments and arrears.',
                    'Explain any schedule differences to the client.',
                ],
            ],
            [
                'heading' => 'Reschedule',
                'steps' => [
                    'Record the reason, proposed terms and supporting evidence.',
                    'Obtain required authorization before changing terms.',
                    'Review the regenerated schedule and confirm the change was communicated.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'collections',
        'title' => 'Collections and recovery',
        'category' => 'Lending',
        'subtitle' => 'Manage overdue loans and recovery activities',
        'intro' => 'Collection actions must comply with applicable law and institution policy.',
        'audience' => 'Collections / credit managers',
        'sections' => [
            [
                'heading' => 'Prioritize cases',
                'steps' => [
                    'Review arrears aging, days past due and outstanding balances.',
                    'Assign follow-up cases to authorized collections officers.',
                    'Record contacts, commitments and outcomes accurately.',
                ],
            ],
            [
                'heading' => 'Escalate',
                'steps' => [
                    'Use approved escalation and restructuring procedures.',
                    'Avoid unauthorized fees or collection actions.',
                    'Keep audit evidence for recovery and write-off decisions.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'audit',
        'title' => 'Audit logs and compliance',
        'category' => 'Security',
        'subtitle' => 'Review traceability and exceptions',
        'intro' => 'Audit data is sensitive and should be available only to designated personnel.',
        'audience' => 'Auditors / compliance / admins',
        'sections' => [
            [
                'heading' => 'Review activity',
                'steps' => [
                    'Open audit or compliance reports if permitted.',
                    'Filter by user, action, module and date.',
                    'Investigate unusual permission changes, transaction reversals or failed logins.',
                ],
            ],
            [
                'heading' => 'Handle findings',
                'steps' => [
                    'Record the finding, supporting evidence, owner and remediation date.',
                    'Preserve original evidence and avoid changing historical audit events.',
                    'Escalate suspected misuse to the appropriate platform or institution administrator.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'notifications',
        'title' => 'Notifications and messaging',
        'category' => 'Operations',
        'subtitle' => 'Communicate with clients and staff',
        'intro' => 'SMS, email and in-app notices may depend on enabled integrations.',
        'audience' => 'Communications / administrators',
        'sections' => [
            [
                'heading' => 'Prepare messages',
                'steps' => [
                    'Use approved templates for reminders, alerts and operational notices.',
                    'Verify recipients and ensure message content does not expose confidential balances unnecessarily.',
                    'Check provider configuration and sender identification before bulk dispatch.',
                ],
            ],
            [
                'heading' => 'Delivery review',
                'steps' => [
                    'Monitor message delivery status and failed attempts.',
                    'Temporary provider errors are retried automatically after 5 and 15 minutes (3 attempts in all). A rejected message fails at once and can be retried with Retry message after correcting the cause.',
                    'When a message shows Delivery is unknown (a timeout or an interrupted send), it may already have arrived and is never resent automatically. Check the provider log or ask the recipient; to send it again, tick the confirmation, give a reason and choose Resend message. The resend is recorded in the audit trail.',
                    'Reconcile provider charges and retry only according to approved rules.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'integrations',
        'title' => 'API and payment integrations',
        'category' => 'Administration',
        'subtitle' => 'Manage connected providers securely',
        'intro' => 'Integration access and credentials require strong administrative controls.',
        'audience' => 'Platform / integration administrators',
        'sections' => [
            [
                'heading' => 'Configure integrations',
                'steps' => [
                    'Obtain official provider credentials through an authorized account.',
                    'Store secrets in secure environment or secrets management, never in client-side JavaScript.',
                    'Test in the provider sandbox where available.',
                    'Configure and verify signed webhooks and idempotency handling.',
                ],
            ],
            [
                'heading' => 'Monitor',
                'steps' => [
                    'Review integration errors, webhook delivery and transaction reconciliation.',
                    'Rotate compromised credentials promptly.',
                    'Share only the minimum necessary data with external services.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'regulatory-monitoring',
        'title' => 'Regulatory reporting and data governance',
        'category' => 'Reporting',
        'subtitle' => 'Prepare supervisory information carefully',
        'intro' => 'Internal indicators do not automatically constitute an official regulatory return.',
        'audience' => 'Compliance / reporting managers',
        'sections' => [
            [
                'heading' => 'Prepare data',
                'steps' => [
                    'Confirm the applicable reporting template, period, currency and entity scope.',
                    'Reconcile operational, accounting and financial totals.',
                    'Check for duplicates, missing values and cross-branch inconsistencies.',
                ],
            ],
            [
                'heading' => 'Review and submit',
                'steps' => [
                    'Have authorized personnel validate the report.',
                    'Record approval and version history.',
                    'Use the regulator-approved submission method; do not assume the generic export fulfills statutory filing obligations.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'platform-administration',
        'title' => 'Platform administration',
        'category' => 'Administration',
        'subtitle' => 'Operate the central multi-tenant platform',
        'intro' => 'Platform-level controls must remain separate from tenant business operations.',
        'audience' => 'Platform administrators',
        'sections' => [
            [
                'heading' => 'Platform roles',
                'steps' => [
                    'Each platform page needs a platform role: Platform Super Administrator, Platform Administrator, Platform Billing Manager, Platform Support Agent or Platform Security Auditor. Being a platform user alone opens nothing.',
                    'Assign or remove roles on Platform → Users → user → Platform roles. You cannot change your own roles or grant a role with more rights than you hold, and the last Super Administrator cannot be removed.',
                    'Every role change is recorded with who made it and when.',
                ],
            ],
            [
                'heading' => 'Platform and institution setup guides',
                'steps' => [
                    'Open Platform Setup in the sidebar to see how far the platform is set up: owner and two-factor, platform staff and roles, currencies, countries, plans, email, SMS, scheduler and the first live institution. Each step is ticked automatically when done and has a link to its screen.',
                    'The same page lists every institution with its setup percentage and next step. Setup guide (also on Institution onboarding and the institution page) opens the institution checklist; steps marked Done by the platform link to the platform screen, the rest are done by the institution owner.',
                ],
            ],
            [
                'heading' => 'Manage institutions',
                'steps' => [
                    'Self-registered institutions wait in status pending. Check the registration and licence, then set the status to active to approve it; until then nobody can use the institution.',
                    'Review institution registration and onboarding status.',
                    'Configure approved subscription and operating parameters.',
                    'Verify tenant domain mapping and tenant isolation before activation.',
                ],
            ],
            [
                'heading' => 'Operate the platform',
                'steps' => [
                    'Monitor background jobs, failed integrations and application health.',
                    'Review platform-level audit events and administrator access.',
                    'Coordinate backups, patching, incident response and service notices.',
                ],
            ],
        ],
    ],
    [
        'slug' => 'data-exports',
        'title' => 'Data exports and retention',
        'category' => 'Reporting',
        'subtitle' => 'Safeguard downloaded CSV, Excel and PDF files',
        'intro' => 'Exported reports may remain accessible outside the application.',
        'audience' => 'Authorized reporting users',
        'sections' => [
            [
                'heading' => 'Export safely',
                'steps' => [
                    'Choose only the branch and period required for your work.',
                    'Check export permission and selected format.',
                    'Verify the generated file opens and contains the expected institution/branch context.',
                ],
            ],
            [
                'heading' => 'Protect exports',
                'steps' => [
                    'Store reports in approved encrypted locations.',
                    'Avoid forwarding personal or financial data to unauthorized recipients.',
                    'Delete temporary copies when no longer needed and follow the retention policy.',
                ],
            ],
        ],
    ],
];
