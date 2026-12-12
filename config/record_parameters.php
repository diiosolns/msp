<?php

/*
| V1-D96: which table each record parameter of a tenant route names, keyed by the URI up to and including the
| parameter (earlier parameters written as *). App\Http\Middleware\EnsureTenantRecord answers 404 before any
| validation when the id is unknown or belongs to another institution; tests/Feature/V1/RouteSweep.php sweeps
| every route with this same map. `users/{user}` is the membership id (tenant_users), not the user id.
*/
return [
    'tables' => [
        'approvals/{application}' => 'loan_applications', 'clients/groups/{group}' => 'client_groups',
        'clients/groups/*/members/{member}' => 'client_group_members', 'clients/kyc/{kyc}' => 'client_kyc_reviews',
        'clients/documents/{document}' => 'client_documents', 'clients/guarantors/{guarantor}' => 'client_guarantors',
        'clients/collaterals/{collateral}' => 'client_collaterals', 'clients/{client}' => 'client_profiles',
        'clients/*/documents/{document}' => 'client_documents', 'clients/*/contacts/{contact}' => 'client_contacts',
        'loans/products/{product}' => 'loan_products', 'loans/applications/{application}' => 'loan_applications',
        'loans/appraisals/{appraisal}' => 'loan_appraisals', 'loans/approvals/{approval}' => 'loan_approvals',
        'loans/accounts/{account}' => 'loan_accounts', 'loans/accounts/{loan}' => 'loan_accounts',
        'loans/disbursements/{id}' => 'loan_disbursements', 'loans/disbursements/{disbursement}' => 'loan_disbursements',
        'loans/schedules/{schedule}' => 'loan_schedules', 'loans/reschedules/{reschedule}' => 'loan_reschedules',
        'loans/reschedules/{id}' => 'loan_reschedules', 'loans/repayments/{repayment}' => 'loan_repayments',
        'loans/allocations/{allocation}' => 'loan_repayment_allocations', 'loans/overdue/{id}' => 'loan_accounts',
        'loans/collections/{collection}' => 'loan_collection_cases', 'loans/penalties/{penalty}' => 'loan_penalties',
        'loans/penalties/waivers/{waiver}' => 'loan_penalty_waivers', 'loans/write-offs/{write_off}' => 'loan_write_offs',
        'loans/recoveries/{recovery}' => 'loan_recoveries', 'savings/transactions/{transaction}' => 'savings_transactions',
        'savings/holds/{hold}' => 'savings_holds', 'savings/accounts/{account}' => 'savings_accounts',
        'savings/products/{product}' => 'savings_products', 'savings/interest/{interest}' => 'savings_interest_accruals',
        'payments/mobile-money/{payment}' => 'pay_transactions', 'payments/bank/{payment}' => 'pay_transactions',
        'payments/refunds/{refund}' => 'pay_refunds', 'payments/reconciliations/{reconciliation}' => 'pay_reconciliations',
        'payments/reconciliations/*/lines/{line}' => 'pay_reconciliation_lines', 'payments/settlements/{settlement}' => 'pay_transactions',
        'payments/methods/{method}' => 'pay_methods', 'payments/webhooks/{webhook}' => 'pay_webhook_events',
        'payments/{payment}' => 'pay_transactions', 'accounting/chart-of-accounts/{chart_of_account}' => 'acc_chart_of_accounts',
        'accounting/journals/{journal}' => 'acc_journal_entries', 'accounting/balances/{balance}' => 'acc_account_balances',
        'accounting/mappings/{mapping}' => 'acc_gl_mappings', 'accounting/periods/{period}' => 'acc_fiscal_periods',
        'accounting/expenses/{expense}' => 'acc_expenses', 'accounting/bank-reconciliations/{bank_reconciliation}' => 'acc_bank_reconciliations',
        'accounting/bank-reconciliations/*/lines/{line}' => 'acc_bank_statement_lines',
        'accounting/expense-categories/{expense_category}' => 'acc_expense_categories', 'accounting/vendors/{vendor}' => 'acc_vendors',
        'accounting/bank-accounts/{bank_account}' => 'acc_bank_accounts', 'accounting/cashboxes/{cashbox}' => 'acc_cashboxes',
        'accounting/cash-movements/{cash_movement}' => 'acc_cash_movements', 'reports/exports/{export}' => 'report_exports',
        'branches/assignments/{assignment}' => 'branch_user_assignments', 'branches/{branch}' => 'branch_offices',
        'users/{user}' => 'tenant_users', 'roles/{role}' => 'sys_roles', 'users/role-assignments/{assignment}' => 'sys_user_roles',
        'users/direct-permissions/{grant}' => 'sys_user_permissions', 'settings/approval-limits/{approval_limit}' => 'sys_approval_limits',
        'notifications/templates/{template}' => 'notif_templates', 'notifications/delivery/{delivery}' => 'notif_delivery_logs',
        'notifications/{notification}' => 'notif_messages', 'audit/security/{security}' => 'audit_security_events',
        'audit/{audit}' => 'audit_logs', 'tenant/integrations/{integration}' => 'tenant_integrations',
        'tenant/number-sequences/{number_sequence}' => 'tenant_number_sequences',
        'tenant/kyc-requirements/{kyc_requirement}' => 'tenant_kyc_requirements', 'tenant/subscription/{subscription}' => 'sub_subscriptions',
    ],

    // Parameters that are not record ids (a catalogue code, a report type or format, a compliance page slug).
    'not_records' => ['permissions/{permission}', 'reports/download/{type}', 'reports/download/*/{format}', 'compliance/{id}'],
];
