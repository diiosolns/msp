<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('savings_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('code');
            $table->string('name');
            $table->string('product_type');
            $table->string('currency_code');
            $table->decimal('min_opening_balance', 20, 4);
            $table->decimal('min_balance', 20, 4);
            $table->decimal('annual_interest_rate', 18, 8);
            $table->string('interest_calculation');
            $table->string('interest_posting_frequency');
            $table->integer('withdrawal_limit')->default(0)->nullable();
            $table->decimal('withdrawal_fee', 20, 4)->nullable();
            $table->string('status');
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('savings_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->uuid('uuid');
            $table->string('account_number');
            $table->unsignedBigInteger('client_id');
            $table->unsignedBigInteger('savings_product_id');
            $table->string('currency_code');
            $table->decimal('ledger_balance', 20, 4);
            $table->decimal('available_balance', 20, 4);
            $table->decimal('accrued_interest', 20, 4);
            $table->string('status');
            $table->dateTime('opened_at');
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'account_number']);
            $table->unique(['uuid']);
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('savings_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('savings_account_id');
            $table->string('transaction_number');
            $table->string('transaction_type');
            $table->decimal('amount', 20, 4);
            $table->decimal('balance_after', 20, 4);
            $table->date('value_date');
            $table->dateTime('posted_at')->nullable();
            $table->unsignedBigInteger('payment_transaction_id')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('reversed_by_id')->nullable();
            $table->string('status');
            $table->unsignedBigInteger('initiated_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'transaction_number']);
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'id']);
        });
        /*Schema::create('savings_interest_accruals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('savings_account_id');
            $table->date('date');
            $table->decimal('opening_balance', 20, 4);
            $table->decimal('interest_amount', 20, 4);
            $table->decimal('annual_rate', 18, 8);
            $table->boolean('posted')->default(false);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'savings_account_id', 'date']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });*/
        Schema::create('savings_interest_accruals', function (Blueprint $table) {
    $table->id();

    $table->unsignedBigInteger('tenant_id');
    $table->unsignedBigInteger('savings_account_id');

    $table->date('accrual_date');

    $table->decimal('opening_balance', 20, 4);
    $table->decimal('interest_amount', 20, 4);
    $table->decimal('annual_rate', 18, 8);

    $table->boolean('posted')->default(false);

    $table->unsignedBigInteger('journal_entry_id')->nullable();

    $table->timestamps();

    // Prevent duplicate daily interest accruals
    $table->unique(
        ['tenant_id', 'savings_account_id', 'accrual_date'],
        'sia_tenant_account_date_unique'
    );

    // Tenant lookup index
    $table->index('tenant_id', 'sia_tenant_idx');

    // Tenant-scoped unique record identifier
    $table->unique(
        ['tenant_id', 'id'],
        'sia_tenant_id_unique'
    );
});
        Schema::create('savings_holds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('savings_account_id');
            $table->string('reason');
            $table->decimal('amount', 20, 4);
            $table->unsignedBigInteger('placed_by');
            $table->dateTime('placed_at');
            $table->unsignedBigInteger('released_by')->nullable();
            $table->dateTime('released_at')->nullable();
            $table->string('status');
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
    }

    public function down(): void {
        Schema::dropIfExists('savings_holds');
        Schema::dropIfExists('savings_interest_accruals');
        Schema::dropIfExists('savings_transactions');
        Schema::dropIfExists('savings_accounts');
        Schema::dropIfExists('savings_products');
    }
};
