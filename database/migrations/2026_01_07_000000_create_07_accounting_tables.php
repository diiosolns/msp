<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('acc_fiscal_years', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status');
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('acc_fiscal_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('fiscal_year_id');
            $table->integer('period_number')->default(0);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status');
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'fiscal_year_id', 'period_number']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('acc_chart_of_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('account_code');
            $table->string('account_name');
            $table->string('account_type');
            $table->string('normal_balance');
            $table->unsignedBigInteger('parent_account_id')->nullable();
            $table->string('currency_code')->nullable();
            $table->boolean('is_control_account')->default(false);
            $table->boolean('allow_manual_posting')->default(false);
            $table->string('status');
            $table->timestamps();
            $table->unique(['tenant_id', 'account_code']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('acc_journal_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('journal_number');
            $table->date('posting_date');
            $table->date('document_date');
            $table->text('description');
            $table->string('source_module');
            $table->string('source_type')->nullable();
            $table->bigInteger('source_id')->nullable();
            $table->string('currency_code');
            $table->decimal('exchange_rate', 18, 8);
            $table->decimal('total_debit', 20, 4);
            $table->decimal('total_credit', 20, 4);
            $table->string('status');
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->unsignedBigInteger('reversed_by_id')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'journal_number']);
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('acc_journal_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('account_id');
            $table->string('description')->nullable();
            $table->decimal('debit', 20, 4);
            $table->decimal('credit', 20, 4);
            $table->string('currency_code');
            $table->decimal('base_debit', 20, 4);
            $table->decimal('base_credit', 20, 4);
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedBigInteger('loan_id')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        /*Schema::create('acc_account_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('fiscal_period_id');
            $table->decimal('opening_debit', 20, 4);
            $table->decimal('opening_credit', 20, 4);
            $table->decimal('period_debit', 20, 4);
            $table->decimal('period_credit', 20, 4);
            $table->decimal('closing_debit', 20, 4);
            $table->decimal('closing_credit', 20, 4);
            $table->timestamps();
            $table->unique(['tenant_id', 'account_id', 'fiscal_period_id', 'branch_id']);
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'id']);
        });*/
        Schema::create('acc_account_balances', function (Blueprint $table) {
    $table->id();

    $table->unsignedBigInteger('tenant_id');
    $table->unsignedBigInteger('account_id');
    $table->unsignedBigInteger('branch_id')->nullable();
    $table->unsignedBigInteger('fiscal_period_id');

    $table->decimal('opening_debit', 20, 4);
    $table->decimal('opening_credit', 20, 4);
    $table->decimal('period_debit', 20, 4);
    $table->decimal('period_credit', 20, 4);
    $table->decimal('closing_debit', 20, 4);
    $table->decimal('closing_credit', 20, 4);

    $table->timestamps();

    // Unique account balance per tenant, period and branch
    $table->unique(
        ['tenant_id', 'account_id', 'fiscal_period_id', 'branch_id'],
        'aab_tenant_account_period_branch_uk'
    );

    // Tenant index
    $table->index('tenant_id', 'aab_tenant_idx');

    // Branch index
    $table->index('branch_id', 'aab_branch_idx');

    // Tenant-scoped unique identifier
    $table->unique(
        ['tenant_id', 'id'],
        'aab_tenant_id_uk'
    );
});
        Schema::create('acc_gl_mappings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('source_event');
            $table->string('product_type')->nullable();
            $table->bigInteger('product_id')->nullable();
            $table->unsignedBigInteger('debit_account_id');
            $table->unsignedBigInteger('credit_account_id');
            $table->json('configuration')->nullable();
            $table->boolean('active')->default(false);
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('acc_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('code');
            $table->string('name');
            $table->unsignedBigInteger('gl_account_id');
            $table->string('status');
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('acc_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('expense_number');
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->text('description');
            $table->date('expense_date');
            $table->decimal('amount', 20, 4);
            $table->string('currency_code');
            $table->decimal('tax_amount', 20, 4);
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->string('status');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('acc_vendors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('vendor_code');
            $table->string('name');
            $table->string('tax_number')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('status');
            $table->timestamps();
            $table->unique(['tenant_id', 'vendor_code']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('acc_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('account_name');
            $table->string('bank_name');
            $table->text('account_number_encrypted');
            $table->string('account_number_hash');
            $table->string('currency_code');
            $table->unsignedBigInteger('gl_account_id');
            $table->string('status');
            $table->timestamps();
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('acc_cashboxes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('code');
            $table->string('name');
            $table->unsignedBigInteger('gl_account_id');
            $table->unsignedBigInteger('custodian_user_id')->nullable();
            $table->decimal('opening_balance', 20, 4);
            $table->string('status');
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('acc_cash_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('cashbox_id');
            $table->string('movement_type');
            $table->decimal('amount', 20, 4);
            $table->string('reference');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('initiated_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->string('status');
            $table->timestamps();
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('acc_bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('bank_account_id');
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('statement_opening', 20, 4);
            $table->decimal('statement_closing', 20, 4);
            $table->decimal('ledger_closing', 20, 4);
            $table->decimal('difference', 20, 4);
            $table->string('status');
            $table->unsignedBigInteger('prepared_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('acc_bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('reconciliation_id');
            $table->date('transaction_date');
            $table->text('description')->nullable();
            $table->string('reference')->nullable();
            $table->decimal('debit', 20, 4);
            $table->decimal('credit', 20, 4);
            $table->unsignedBigInteger('matched_journal_line_id')->nullable();
            $table->string('match_status');
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
    }

    public function down(): void {
        Schema::dropIfExists('acc_bank_statement_lines');
        Schema::dropIfExists('acc_bank_reconciliations');
        Schema::dropIfExists('acc_cash_movements');
        Schema::dropIfExists('acc_cashboxes');
        Schema::dropIfExists('acc_bank_accounts');
        Schema::dropIfExists('acc_vendors');
        Schema::dropIfExists('acc_expenses');
        Schema::dropIfExists('acc_expense_categories');
        Schema::dropIfExists('acc_gl_mappings');
        Schema::dropIfExists('acc_account_balances');
        Schema::dropIfExists('acc_journal_lines');
        Schema::dropIfExists('acc_journal_entries');
        Schema::dropIfExists('acc_chart_of_accounts');
        Schema::dropIfExists('acc_fiscal_periods');
        Schema::dropIfExists('acc_fiscal_years');
    }
};
