<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('tenant_domains', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('tenant_users', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('tenant_users', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->foreign('updated_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('tenant_integrations', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('tenant_number_sequences', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('tenant_kyc_requirements', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('sub_subscriptions', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('sub_subscriptions', function (Blueprint $table) {
            $table->foreign('plan_id')->references('id')->on('sub_plans')->restrictOnDelete();
        });
        Schema::table('sub_invoices', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('sub_invoices', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'subscription_id'])->references(['tenant_id', 'id'])->on('sub_subscriptions')->restrictOnDelete();
        });
        Schema::table('sub_payments', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('sub_payments', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'invoice_id'])->references(['tenant_id', 'id'])->on('sub_invoices')->restrictOnDelete();
        });
        Schema::table('sub_usage_snapshots', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('branch_offices', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('branch_offices', function (Blueprint $table) {
            $table->foreign('manager_user_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('branch_user_assignments', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('branch_user_assignments', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('branch_user_assignments', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('sys_roles', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('sys_role_permissions', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('sys_role_permissions', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'role_id'])->references(['tenant_id', 'id'])->on('sys_roles')->restrictOnDelete();
        });
        Schema::table('sys_role_permissions', function (Blueprint $table) {
            $table->foreign('permission_id')->references('id')->on('sys_permissions')->restrictOnDelete();
        });
        Schema::table('sys_user_roles', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('sys_user_roles', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('sys_user_roles', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'role_id'])->references(['tenant_id', 'id'])->on('sys_roles')->restrictOnDelete();
        });
        Schema::table('sys_user_roles', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('sys_user_roles', function (Blueprint $table) {
            $table->foreign('assigned_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('sys_user_permissions', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('sys_user_permissions', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('sys_user_permissions', function (Blueprint $table) {
            $table->foreign('permission_id')->references('id')->on('sys_permissions')->restrictOnDelete();
        });
        Schema::table('sys_user_permissions', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('sys_approval_limits', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('sys_approval_limits', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'role_id'])->references(['tenant_id', 'id'])->on('sys_roles')->restrictOnDelete();
        });
        Schema::table('sys_approval_limits', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('client_profiles', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('client_profiles', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('client_profiles', function (Blueprint $table) {
            $table->foreign('registered_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('client_addresses', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('client_addresses', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('client_documents', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('client_documents', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('client_documents', function (Blueprint $table) {
            $table->foreign('verified_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('client_contacts', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('client_contacts', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('client_employment', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('client_employment', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('client_businesses', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('client_businesses', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('client_groups', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('client_groups', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('client_group_members', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('client_group_members', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'group_id'])->references(['tenant_id', 'id'])->on('client_groups')->restrictOnDelete();
        });
        Schema::table('client_group_members', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('client_guarantors', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('client_guarantors', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('client_collaterals', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('client_collaterals', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('client_kyc_reviews', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('client_kyc_reviews', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('loan_products', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_product_fees', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_product_fees', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'loan_product_id'])->references(['tenant_id', 'id'])->on('loan_products')->restrictOnDelete();
        });
        Schema::table('loan_product_fees', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'gl_account_id'])->references(['tenant_id', 'id'])->on('acc_chart_of_accounts')->restrictOnDelete();
        });
        Schema::table('loan_applications', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_applications', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('loan_applications', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('loan_applications', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'group_id'])->references(['tenant_id', 'id'])->on('client_groups')->restrictOnDelete();
        });
        Schema::table('loan_applications', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'loan_product_id'])->references(['tenant_id', 'id'])->on('loan_products')->restrictOnDelete();
        });
        Schema::table('loan_applications', function (Blueprint $table) {
            $table->foreign('assigned_officer_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_application_documents', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_application_documents', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'application_id'])->references(['tenant_id', 'id'])->on('loan_applications')->restrictOnDelete();
        });
        Schema::table('loan_application_documents', function (Blueprint $table) {
            $table->foreign('uploaded_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_application_documents', function (Blueprint $table) {
            $table->foreign('verified_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_appraisals', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_appraisals', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'application_id'])->references(['tenant_id', 'id'])->on('loan_applications')->restrictOnDelete();
        });
        Schema::table('loan_appraisals', function (Blueprint $table) {
            $table->foreign('officer_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_approvals', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_approvals', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'application_id'])->references(['tenant_id', 'id'])->on('loan_applications')->restrictOnDelete();
        });
        Schema::table('loan_approvals', function (Blueprint $table) {
            $table->foreign('approver_user_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_application_guarantors', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_application_guarantors', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'application_id'])->references(['tenant_id', 'id'])->on('loan_applications')->restrictOnDelete();
        });
        Schema::table('loan_application_guarantors', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'guarantor_id'])->references(['tenant_id', 'id'])->on('client_guarantors')->restrictOnDelete();
        });
        Schema::table('loan_application_collaterals', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_application_collaterals', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'application_id'])->references(['tenant_id', 'id'])->on('loan_applications')->restrictOnDelete();
        });
        Schema::table('loan_application_collaterals', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'collateral_id'])->references(['tenant_id', 'id'])->on('client_collaterals')->restrictOnDelete();
        });
        Schema::table('loan_accounts', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_accounts', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('loan_accounts', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'application_id'])->references(['tenant_id', 'id'])->on('loan_applications')->restrictOnDelete();
        });
        Schema::table('loan_accounts', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('loan_accounts', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'loan_product_id'])->references(['tenant_id', 'id'])->on('loan_products')->restrictOnDelete();
        });
        Schema::table('loan_schedules', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_schedules', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'loan_id'])->references(['tenant_id', 'id'])->on('loan_accounts')->restrictOnDelete();
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'loan_id'])->references(['tenant_id', 'id'])->on('loan_accounts')->restrictOnDelete();
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'payment_transaction_id'])->references(['tenant_id', 'id'])->on('pay_transactions')->restrictOnDelete();
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'journal_entry_id'])->references(['tenant_id', 'id'])->on('acc_journal_entries')->restrictOnDelete();
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->foreign('initiated_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->foreign('approved_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'loan_id'])->references(['tenant_id', 'id'])->on('loan_accounts')->restrictOnDelete();
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'payment_transaction_id'])->references(['tenant_id', 'id'])->on('pay_transactions')->restrictOnDelete();
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'journal_entry_id'])->references(['tenant_id', 'id'])->on('acc_journal_entries')->restrictOnDelete();
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->foreign('received_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'reversed_by_repayment_id'])->references(['tenant_id', 'id'])->on('loan_repayments')->restrictOnDelete();
        });
        Schema::table('loan_repayment_allocations', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_repayment_allocations', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'repayment_id'])->references(['tenant_id', 'id'])->on('loan_repayments')->restrictOnDelete();
        });
        Schema::table('loan_repayment_allocations', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'schedule_id'])->references(['tenant_id', 'id'])->on('loan_schedules')->restrictOnDelete();
        });
        Schema::table('loan_penalties', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_penalties', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'loan_id'])->references(['tenant_id', 'id'])->on('loan_accounts')->restrictOnDelete();
        });
        Schema::table('loan_penalties', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'schedule_id'])->references(['tenant_id', 'id'])->on('loan_schedules')->restrictOnDelete();
        });
        Schema::table('loan_penalties', function (Blueprint $table) {
            $table->foreign('waived_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_penalties', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'journal_entry_id'])->references(['tenant_id', 'id'])->on('acc_journal_entries')->restrictOnDelete();
        });
        Schema::table('loan_reschedules', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_reschedules', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'loan_id'])->references(['tenant_id', 'id'])->on('loan_accounts')->restrictOnDelete();
        });
        Schema::table('loan_reschedules', function (Blueprint $table) {
            $table->foreign('requested_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_reschedules', function (Blueprint $table) {
            $table->foreign('approved_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_collection_cases', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_collection_cases', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'loan_id'])->references(['tenant_id', 'id'])->on('loan_accounts')->restrictOnDelete();
        });
        Schema::table('loan_collection_cases', function (Blueprint $table) {
            $table->foreign('assigned_to')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_collection_actions', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_collection_actions', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'case_id'])->references(['tenant_id', 'id'])->on('loan_collection_cases')->restrictOnDelete();
        });
        Schema::table('loan_collection_actions', function (Blueprint $table) {
            $table->foreign('performed_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_write_offs', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_write_offs', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'loan_id'])->references(['tenant_id', 'id'])->on('loan_accounts')->restrictOnDelete();
        });
        Schema::table('loan_write_offs', function (Blueprint $table) {
            $table->foreign('requested_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_write_offs', function (Blueprint $table) {
            $table->foreign('approved_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('loan_write_offs', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'journal_entry_id'])->references(['tenant_id', 'id'])->on('acc_journal_entries')->restrictOnDelete();
        });
        Schema::table('loan_recoveries', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('loan_recoveries', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'loan_id'])->references(['tenant_id', 'id'])->on('loan_accounts')->restrictOnDelete();
        });
        Schema::table('loan_recoveries', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'write_off_id'])->references(['tenant_id', 'id'])->on('loan_write_offs')->restrictOnDelete();
        });
        Schema::table('loan_recoveries', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'payment_transaction_id'])->references(['tenant_id', 'id'])->on('pay_transactions')->restrictOnDelete();
        });
        Schema::table('loan_recoveries', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'journal_entry_id'])->references(['tenant_id', 'id'])->on('acc_journal_entries')->restrictOnDelete();
        });
        Schema::table('savings_products', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'savings_product_id'])->references(['tenant_id', 'id'])->on('savings_products')->restrictOnDelete();
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'savings_account_id'])->references(['tenant_id', 'id'])->on('savings_accounts')->restrictOnDelete();
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'payment_transaction_id'])->references(['tenant_id', 'id'])->on('pay_transactions')->restrictOnDelete();
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'journal_entry_id'])->references(['tenant_id', 'id'])->on('acc_journal_entries')->restrictOnDelete();
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'reversed_by_id'])->references(['tenant_id', 'id'])->on('savings_transactions')->restrictOnDelete();
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->foreign('initiated_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->foreign('approved_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('savings_interest_accruals', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('savings_interest_accruals', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'savings_account_id'])->references(['tenant_id', 'id'])->on('savings_accounts')->restrictOnDelete();
        });
        Schema::table('savings_interest_accruals', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'journal_entry_id'])->references(['tenant_id', 'id'])->on('acc_journal_entries')->restrictOnDelete();
        });
        Schema::table('savings_holds', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('savings_holds', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'savings_account_id'])->references(['tenant_id', 'id'])->on('savings_accounts')->restrictOnDelete();
        });
        Schema::table('acc_fiscal_years', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_fiscal_years', function (Blueprint $table) {
            $table->foreign('closed_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('acc_fiscal_periods', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_fiscal_periods', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'fiscal_year_id'])->references(['tenant_id', 'id'])->on('acc_fiscal_years')->restrictOnDelete();
        });
        Schema::table('acc_fiscal_periods', function (Blueprint $table) {
            $table->foreign('closed_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('acc_chart_of_accounts', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_chart_of_accounts', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'parent_account_id'])->references(['tenant_id', 'id'])->on('acc_chart_of_accounts')->restrictOnDelete();
        });
        Schema::table('acc_journal_entries', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_journal_entries', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('acc_journal_entries', function (Blueprint $table) {
            $table->foreign('posted_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('acc_journal_entries', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'reversed_by_id'])->references(['tenant_id', 'id'])->on('acc_journal_entries')->restrictOnDelete();
        });
        Schema::table('acc_journal_lines', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_journal_lines', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'journal_entry_id'])->references(['tenant_id', 'id'])->on('acc_journal_entries')->restrictOnDelete();
        });
        Schema::table('acc_journal_lines', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'account_id'])->references(['tenant_id', 'id'])->on('acc_chart_of_accounts')->restrictOnDelete();
        });
        Schema::table('acc_journal_lines', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('acc_journal_lines', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'loan_id'])->references(['tenant_id', 'id'])->on('loan_accounts')->restrictOnDelete();
        });
        Schema::table('acc_account_balances', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_account_balances', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'account_id'])->references(['tenant_id', 'id'])->on('acc_chart_of_accounts')->restrictOnDelete();
        });
        Schema::table('acc_account_balances', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('acc_account_balances', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'fiscal_period_id'])->references(['tenant_id', 'id'])->on('acc_fiscal_periods')->restrictOnDelete();
        });
        Schema::table('acc_gl_mappings', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_gl_mappings', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'debit_account_id'])->references(['tenant_id', 'id'])->on('acc_chart_of_accounts')->restrictOnDelete();
        });
        Schema::table('acc_gl_mappings', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'credit_account_id'])->references(['tenant_id', 'id'])->on('acc_chart_of_accounts')->restrictOnDelete();
        });
        Schema::table('acc_expense_categories', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_expense_categories', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'gl_account_id'])->references(['tenant_id', 'id'])->on('acc_chart_of_accounts')->restrictOnDelete();
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'category_id'])->references(['tenant_id', 'id'])->on('acc_expense_categories')->restrictOnDelete();
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'vendor_id'])->references(['tenant_id', 'id'])->on('acc_vendors')->restrictOnDelete();
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'payment_account_id'])->references(['tenant_id', 'id'])->on('acc_chart_of_accounts')->restrictOnDelete();
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'journal_entry_id'])->references(['tenant_id', 'id'])->on('acc_journal_entries')->restrictOnDelete();
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->foreign('requested_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->foreign('approved_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('acc_vendors', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_bank_accounts', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_bank_accounts', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('acc_bank_accounts', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'gl_account_id'])->references(['tenant_id', 'id'])->on('acc_chart_of_accounts')->restrictOnDelete();
        });
        Schema::table('acc_cashboxes', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_cashboxes', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('acc_cashboxes', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'gl_account_id'])->references(['tenant_id', 'id'])->on('acc_chart_of_accounts')->restrictOnDelete();
        });
        Schema::table('acc_cashboxes', function (Blueprint $table) {
            $table->foreign('custodian_user_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('acc_cash_movements', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_cash_movements', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('acc_cash_movements', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'cashbox_id'])->references(['tenant_id', 'id'])->on('acc_cashboxes')->restrictOnDelete();
        });
        Schema::table('acc_cash_movements', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'journal_entry_id'])->references(['tenant_id', 'id'])->on('acc_journal_entries')->restrictOnDelete();
        });
        Schema::table('acc_cash_movements', function (Blueprint $table) {
            $table->foreign('initiated_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('acc_cash_movements', function (Blueprint $table) {
            $table->foreign('approved_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('acc_bank_reconciliations', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_bank_reconciliations', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'bank_account_id'])->references(['tenant_id', 'id'])->on('acc_bank_accounts')->restrictOnDelete();
        });
        Schema::table('acc_bank_reconciliations', function (Blueprint $table) {
            $table->foreign('prepared_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('acc_bank_reconciliations', function (Blueprint $table) {
            $table->foreign('approved_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        
        /*
        Schema::table('acc_bank_statement_lines', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('acc_bank_statement_lines', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'reconciliation_id'])->references(['tenant_id', 'id'])->on('acc_bank_reconciliations')->restrictOnDelete();
        });
        Schema::table('acc_bank_statement_lines', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'matched_journal_line_id'])->references(['tenant_id', 'id'])->on('acc_journal_lines')->restrictOnDelete();
        });*/
        
        Schema::table('acc_bank_statement_lines', function (Blueprint $table) {

    // Tenant foreign key
    $table->foreign(
        'tenant_id',
        'absl_tenant_fk'
    )
    ->references('id')
    ->on('tenant_institutions')
    ->restrictOnDelete();

    // Bank reconciliation foreign key
    $table->foreign(
        ['tenant_id', 'reconciliation_id'],
        'absl_reconciliation_fk'
    )
    ->references(['tenant_id', 'id'])
    ->on('acc_bank_reconciliations')
    ->restrictOnDelete();

    // Matched journal line foreign key
    $table->foreign(
        ['tenant_id', 'matched_journal_line_id'],
        'absl_journal_line_fk'
    )
    ->references(['tenant_id', 'id'])
    ->on('acc_journal_lines')
    ->restrictOnDelete();

});
        
        
        
        Schema::table('pay_methods', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('pay_transactions', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('pay_transactions', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branch_offices')->restrictOnDelete();
        });
        Schema::table('pay_transactions', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'method_id'])->references(['tenant_id', 'id'])->on('pay_methods')->restrictOnDelete();
        });
        Schema::table('pay_transactions', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('pay_webhook_events', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('pay_webhook_events', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'integration_id'])->references(['tenant_id', 'id'])->on('tenant_integrations')->restrictOnDelete();
        });
        Schema::table('pay_refunds', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('pay_refunds', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'payment_transaction_id'])->references(['tenant_id', 'id'])->on('pay_transactions')->restrictOnDelete();
        });
        Schema::table('pay_refunds', function (Blueprint $table) {
            $table->foreign('requested_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('pay_refunds', function (Blueprint $table) {
            $table->foreign('approved_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('pay_reconciliations', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('pay_reconciliations', function (Blueprint $table) {
            $table->foreign('prepared_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('pay_reconciliations', function (Blueprint $table) {
            $table->foreign('approved_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        
        
       /* Schema::table('pay_reconciliation_lines', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('pay_reconciliation_lines', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'reconciliation_id'])->references(['tenant_id', 'id'])->on('pay_reconciliations')->restrictOnDelete();
        });
        Schema::table('pay_reconciliation_lines', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'payment_transaction_id'])->references(['tenant_id', 'id'])->on('pay_transactions')->restrictOnDelete();
        });*/
        
        Schema::table('pay_reconciliation_lines', function (Blueprint $table) {

    // Tenant foreign key
    $table->foreign(
        'tenant_id',
        'prl_tenant_fk'
    )
    ->references('id')
    ->on('tenant_institutions')
    ->restrictOnDelete();

    // Reconciliation foreign key
    $table->foreign(
        ['tenant_id', 'reconciliation_id'],
        'prl_reconciliation_fk'
    )
    ->references(['tenant_id', 'id'])
    ->on('pay_reconciliations')
    ->restrictOnDelete();

    // Payment transaction foreign key
    $table->foreign(
        ['tenant_id', 'payment_transaction_id'],
        'prl_payment_transaction_fk'
    )
    ->references(['tenant_id', 'id'])
    ->on('pay_transactions')
    ->restrictOnDelete();

});
        
        
        
        Schema::table('notif_templates', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('notif_messages', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('notif_messages', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'client_id'])->references(['tenant_id', 'id'])->on('client_profiles')->restrictOnDelete();
        });
        Schema::table('notif_messages', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('notif_messages', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'template_id'])->references(['tenant_id', 'id'])->on('notif_templates')->restrictOnDelete();
        });
        Schema::table('notif_delivery_logs', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('notif_delivery_logs', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'message_id'])->references(['tenant_id', 'id'])->on('notif_messages')->restrictOnDelete();
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreign('actor_user_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('audit_security_events', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('audit_security_events', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('doc_files', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('doc_files', function (Blueprint $table) {
            $table->foreign('uploaded_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('sys_api_clients', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('sys_webhook_subscriptions', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('sys_webhook_deliveries', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('sys_webhook_deliveries', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'subscription_id'])->references(['tenant_id', 'id'])->on('sys_webhook_subscriptions')->restrictOnDelete();
        });
        Schema::table('report_exports', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
        Schema::table('report_exports', function (Blueprint $table) {
            $table->foreign('requested_by')->references('id')->on('sys_users')->restrictOnDelete();
        });
        Schema::table('ops_daily_snapshots', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenant_institutions')->restrictOnDelete();
        });
    }

    public function down(): void {
        Schema::table('ops_daily_snapshots', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('report_exports', function (Blueprint $table) {
            $table->dropForeign('requested_by');
        });
        Schema::table('report_exports', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('sys_webhook_deliveries', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'subscription_id']);
        });
        Schema::table('sys_webhook_deliveries', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('sys_webhook_subscriptions', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('sys_api_clients', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('doc_files', function (Blueprint $table) {
            $table->dropForeign('uploaded_by');
        });
        Schema::table('doc_files', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('audit_security_events', function (Blueprint $table) {
            $table->dropForeign('user_id');
        });
        Schema::table('audit_security_events', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign('actor_user_id');
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('notif_delivery_logs', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'message_id']);
        });
        Schema::table('notif_delivery_logs', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('notif_messages', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'template_id']);
        });
        Schema::table('notif_messages', function (Blueprint $table) {
            $table->dropForeign('user_id');
        });
        Schema::table('notif_messages', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('notif_messages', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('notif_templates', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('pay_reconciliation_lines', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'payment_transaction_id']);
        });
        Schema::table('pay_reconciliation_lines', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'reconciliation_id']);
        });
        Schema::table('pay_reconciliation_lines', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('pay_reconciliations', function (Blueprint $table) {
            $table->dropForeign('approved_by');
        });
        Schema::table('pay_reconciliations', function (Blueprint $table) {
            $table->dropForeign('prepared_by');
        });
        Schema::table('pay_reconciliations', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('pay_refunds', function (Blueprint $table) {
            $table->dropForeign('approved_by');
        });
        Schema::table('pay_refunds', function (Blueprint $table) {
            $table->dropForeign('requested_by');
        });
        Schema::table('pay_refunds', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'payment_transaction_id']);
        });
        Schema::table('pay_refunds', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('pay_webhook_events', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'integration_id']);
        });
        Schema::table('pay_webhook_events', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('pay_transactions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('pay_transactions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'method_id']);
        });
        Schema::table('pay_transactions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('pay_transactions', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('pay_methods', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_bank_statement_lines', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'matched_journal_line_id']);
        });
        Schema::table('acc_bank_statement_lines', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'reconciliation_id']);
        });
        Schema::table('acc_bank_statement_lines', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_bank_reconciliations', function (Blueprint $table) {
            $table->dropForeign('approved_by');
        });
        Schema::table('acc_bank_reconciliations', function (Blueprint $table) {
            $table->dropForeign('prepared_by');
        });
        Schema::table('acc_bank_reconciliations', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'bank_account_id']);
        });
        Schema::table('acc_bank_reconciliations', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_cash_movements', function (Blueprint $table) {
            $table->dropForeign('approved_by');
        });
        Schema::table('acc_cash_movements', function (Blueprint $table) {
            $table->dropForeign('initiated_by');
        });
        Schema::table('acc_cash_movements', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'journal_entry_id']);
        });
        Schema::table('acc_cash_movements', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'cashbox_id']);
        });
        Schema::table('acc_cash_movements', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('acc_cash_movements', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_cashboxes', function (Blueprint $table) {
            $table->dropForeign('custodian_user_id');
        });
        Schema::table('acc_cashboxes', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'gl_account_id']);
        });
        Schema::table('acc_cashboxes', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('acc_cashboxes', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_bank_accounts', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'gl_account_id']);
        });
        Schema::table('acc_bank_accounts', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('acc_bank_accounts', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_vendors', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->dropForeign('approved_by');
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->dropForeign('requested_by');
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'journal_entry_id']);
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'payment_account_id']);
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'vendor_id']);
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'category_id']);
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('acc_expenses', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_expense_categories', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'gl_account_id']);
        });
        Schema::table('acc_expense_categories', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_gl_mappings', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'credit_account_id']);
        });
        Schema::table('acc_gl_mappings', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'debit_account_id']);
        });
        Schema::table('acc_gl_mappings', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_account_balances', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'fiscal_period_id']);
        });
        Schema::table('acc_account_balances', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('acc_account_balances', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'account_id']);
        });
        Schema::table('acc_account_balances', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_journal_lines', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'loan_id']);
        });
        Schema::table('acc_journal_lines', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('acc_journal_lines', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'account_id']);
        });
        Schema::table('acc_journal_lines', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'journal_entry_id']);
        });
        Schema::table('acc_journal_lines', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_journal_entries', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'reversed_by_id']);
        });
        Schema::table('acc_journal_entries', function (Blueprint $table) {
            $table->dropForeign('posted_by');
        });
        Schema::table('acc_journal_entries', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('acc_journal_entries', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_chart_of_accounts', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'parent_account_id']);
        });
        Schema::table('acc_chart_of_accounts', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_fiscal_periods', function (Blueprint $table) {
            $table->dropForeign('closed_by');
        });
        Schema::table('acc_fiscal_periods', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'fiscal_year_id']);
        });
        Schema::table('acc_fiscal_periods', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('acc_fiscal_years', function (Blueprint $table) {
            $table->dropForeign('closed_by');
        });
        Schema::table('acc_fiscal_years', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('savings_holds', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'savings_account_id']);
        });
        Schema::table('savings_holds', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('savings_interest_accruals', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'journal_entry_id']);
        });
        Schema::table('savings_interest_accruals', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'savings_account_id']);
        });
        Schema::table('savings_interest_accruals', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->dropForeign('approved_by');
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->dropForeign('initiated_by');
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'reversed_by_id']);
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'journal_entry_id']);
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'payment_transaction_id']);
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'savings_account_id']);
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('savings_transactions', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'savings_product_id']);
        });
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('savings_accounts', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('savings_products', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_recoveries', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'journal_entry_id']);
        });
        Schema::table('loan_recoveries', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'payment_transaction_id']);
        });
        Schema::table('loan_recoveries', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'write_off_id']);
        });
        Schema::table('loan_recoveries', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'loan_id']);
        });
        Schema::table('loan_recoveries', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_write_offs', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'journal_entry_id']);
        });
        Schema::table('loan_write_offs', function (Blueprint $table) {
            $table->dropForeign('approved_by');
        });
        Schema::table('loan_write_offs', function (Blueprint $table) {
            $table->dropForeign('requested_by');
        });
        Schema::table('loan_write_offs', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'loan_id']);
        });
        Schema::table('loan_write_offs', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_collection_actions', function (Blueprint $table) {
            $table->dropForeign('performed_by');
        });
        Schema::table('loan_collection_actions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'case_id']);
        });
        Schema::table('loan_collection_actions', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_collection_cases', function (Blueprint $table) {
            $table->dropForeign('assigned_to');
        });
        Schema::table('loan_collection_cases', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'loan_id']);
        });
        Schema::table('loan_collection_cases', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_reschedules', function (Blueprint $table) {
            $table->dropForeign('approved_by');
        });
        Schema::table('loan_reschedules', function (Blueprint $table) {
            $table->dropForeign('requested_by');
        });
        Schema::table('loan_reschedules', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'loan_id']);
        });
        Schema::table('loan_reschedules', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_penalties', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'journal_entry_id']);
        });
        Schema::table('loan_penalties', function (Blueprint $table) {
            $table->dropForeign('waived_by');
        });
        Schema::table('loan_penalties', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'schedule_id']);
        });
        Schema::table('loan_penalties', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'loan_id']);
        });
        Schema::table('loan_penalties', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_repayment_allocations', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'schedule_id']);
        });
        Schema::table('loan_repayment_allocations', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'repayment_id']);
        });
        Schema::table('loan_repayment_allocations', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'reversed_by_repayment_id']);
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->dropForeign('received_by');
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'journal_entry_id']);
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'payment_transaction_id']);
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'loan_id']);
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->dropForeign('approved_by');
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->dropForeign('initiated_by');
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'journal_entry_id']);
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'payment_transaction_id']);
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'loan_id']);
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('loan_disbursements', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_schedules', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'loan_id']);
        });
        Schema::table('loan_schedules', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_accounts', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'loan_product_id']);
        });
        Schema::table('loan_accounts', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('loan_accounts', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'application_id']);
        });
        Schema::table('loan_accounts', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('loan_accounts', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_application_collaterals', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'collateral_id']);
        });
        Schema::table('loan_application_collaterals', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'application_id']);
        });
        Schema::table('loan_application_collaterals', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_application_guarantors', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'guarantor_id']);
        });
        Schema::table('loan_application_guarantors', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'application_id']);
        });
        Schema::table('loan_application_guarantors', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_approvals', function (Blueprint $table) {
            $table->dropForeign('approver_user_id');
        });
        Schema::table('loan_approvals', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'application_id']);
        });
        Schema::table('loan_approvals', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_appraisals', function (Blueprint $table) {
            $table->dropForeign('officer_id');
        });
        Schema::table('loan_appraisals', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'application_id']);
        });
        Schema::table('loan_appraisals', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_application_documents', function (Blueprint $table) {
            $table->dropForeign('verified_by');
        });
        Schema::table('loan_application_documents', function (Blueprint $table) {
            $table->dropForeign('uploaded_by');
        });
        Schema::table('loan_application_documents', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'application_id']);
        });
        Schema::table('loan_application_documents', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_applications', function (Blueprint $table) {
            $table->dropForeign('assigned_officer_id');
        });
        Schema::table('loan_applications', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'loan_product_id']);
        });
        Schema::table('loan_applications', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'group_id']);
        });
        Schema::table('loan_applications', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('loan_applications', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('loan_applications', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_product_fees', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'gl_account_id']);
        });
        Schema::table('loan_product_fees', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'loan_product_id']);
        });
        Schema::table('loan_product_fees', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('loan_products', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('client_kyc_reviews', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('client_kyc_reviews', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('client_collaterals', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('client_collaterals', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('client_guarantors', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('client_guarantors', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('client_group_members', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('client_group_members', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'group_id']);
        });
        Schema::table('client_group_members', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('client_groups', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('client_groups', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('client_businesses', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('client_businesses', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('client_employment', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('client_employment', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('client_contacts', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('client_contacts', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('client_documents', function (Blueprint $table) {
            $table->dropForeign('verified_by');
        });
        Schema::table('client_documents', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('client_documents', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('client_addresses', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'client_id']);
        });
        Schema::table('client_addresses', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('client_profiles', function (Blueprint $table) {
            $table->dropForeign('registered_by');
        });
        Schema::table('client_profiles', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('client_profiles', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('sys_approval_limits', function (Blueprint $table) {
            $table->dropForeign('user_id');
        });
        Schema::table('sys_approval_limits', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'role_id']);
        });
        Schema::table('sys_approval_limits', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('sys_user_permissions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('sys_user_permissions', function (Blueprint $table) {
            $table->dropForeign('permission_id');
        });
        Schema::table('sys_user_permissions', function (Blueprint $table) {
            $table->dropForeign('user_id');
        });
        Schema::table('sys_user_permissions', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('sys_user_roles', function (Blueprint $table) {
            $table->dropForeign('assigned_by');
        });
        Schema::table('sys_user_roles', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('sys_user_roles', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'role_id']);
        });
        Schema::table('sys_user_roles', function (Blueprint $table) {
            $table->dropForeign('user_id');
        });
        Schema::table('sys_user_roles', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('sys_role_permissions', function (Blueprint $table) {
            $table->dropForeign('permission_id');
        });
        Schema::table('sys_role_permissions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'role_id']);
        });
        Schema::table('sys_role_permissions', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('sys_roles', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('branch_user_assignments', function (Blueprint $table) {
            $table->dropForeign('user_id');
        });
        Schema::table('branch_user_assignments', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id']);
        });
        Schema::table('branch_user_assignments', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('branch_offices', function (Blueprint $table) {
            $table->dropForeign('manager_user_id');
        });
        Schema::table('branch_offices', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('sub_usage_snapshots', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('sub_payments', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'invoice_id']);
        });
        Schema::table('sub_payments', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('sub_invoices', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'subscription_id']);
        });
        Schema::table('sub_invoices', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('sub_subscriptions', function (Blueprint $table) {
            $table->dropForeign('plan_id');
        });
        Schema::table('sub_subscriptions', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('tenant_kyc_requirements', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('tenant_number_sequences', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('tenant_integrations', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->dropForeign('updated_by');
        });
        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('tenant_users', function (Blueprint $table) {
            $table->dropForeign('user_id');
        });
        Schema::table('tenant_users', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
        Schema::table('tenant_domains', function (Blueprint $table) {
            $table->dropForeign('tenant_id');
        });
    }
};
