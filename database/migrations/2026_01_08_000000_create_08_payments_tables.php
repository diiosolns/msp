<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('pay_methods', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('code');
            $table->string('name');
            $table->string('method_type');
            $table->boolean('enabled')->default(false);
            $table->json('configuration')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('pay_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->uuid('uuid');
            $table->string('transaction_number');
            $table->unsignedBigInteger('method_id')->nullable();
            $table->string('provider')->nullable();
            $table->string('provider_reference')->nullable();
            $table->string('direction');
            $table->string('purpose');
            $table->string('source_type')->nullable();
            $table->bigInteger('source_id')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->decimal('amount', 20, 4);
            $table->string('currency_code');
            $table->decimal('fee_amount', 20, 4);
            $table->string('status');
            $table->string('idempotency_key')->nullable();
            $table->dateTime('initiated_at');
            $table->dateTime('completed_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('raw_metadata')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'transaction_number']);
            $table->unique(['uuid']);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('pay_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('integration_id')->nullable();
            $table->string('provider');
            $table->string('provider_event_id');
            $table->string('event_type');
            $table->boolean('signature_valid')->default(false);
            $table->json('payload');
            $table->dateTime('received_at');
            $table->dateTime('processed_at')->nullable();
            $table->string('processing_status');
            $table->text('failure_reason')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'provider', 'provider_event_id']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('pay_refunds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('payment_transaction_id');
            $table->string('refund_reference');
            $table->decimal('amount', 20, 4);
            $table->text('reason')->nullable();
            $table->string('status');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('pay_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('provider');
            $table->date('reconciliation_date');
            $table->decimal('expected_amount', 20, 4);
            $table->decimal('settled_amount', 20, 4);
            $table->decimal('difference', 20, 4);
            $table->string('status');
            $table->unsignedBigInteger('prepared_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('pay_reconciliation_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('reconciliation_id');
            $table->unsignedBigInteger('payment_transaction_id')->nullable();
            $table->string('provider_reference');
            $table->decimal('provider_amount', 20, 4);
            $table->decimal('internal_amount', 20, 4);
            $table->decimal('difference', 20, 4);
            $table->string('match_status');
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
    }

    public function down(): void {
        Schema::dropIfExists('pay_reconciliation_lines');
        Schema::dropIfExists('pay_reconciliations');
        Schema::dropIfExists('pay_refunds');
        Schema::dropIfExists('pay_webhook_events');
        Schema::dropIfExists('pay_transactions');
        Schema::dropIfExists('pay_methods');
    }
};
