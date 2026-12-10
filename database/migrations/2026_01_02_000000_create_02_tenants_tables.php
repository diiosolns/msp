<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('sub_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 20, 4);
            $table->string('currency_code');
            $table->string('billing_cycle');
            $table->integer('max_branches')->default(0)->nullable();
            $table->integer('max_users')->default(0)->nullable();
            $table->integer('max_clients')->default(0)->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $table->unique(['code']);
        });
        Schema::create('tenant_institutions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid');
            $table->string('code');
            $table->string('slug');
            $table->string('legal_name');
            $table->string('trading_name')->nullable();
            $table->string('registration_number')->nullable();
            $table->string('tax_number')->nullable();
            $table->string('license_number')->nullable();
            $table->date('license_expiry')->nullable();
            $table->string('institution_type');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->string('country_code');
            $table->string('currency_code');
            $table->string('timezone');
            $table->string('logo_path')->nullable();
            $table->string('status');
            $table->dateTime('onboarded_at')->nullable();
            $table->dateTime('suspended_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['uuid']);
            $table->unique(['code']);
            $table->unique(['slug']);
        });
        Schema::create('tenant_domains', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('domain');
            $table->boolean('is_primary')->default(false);
            $table->dateTime('verified_at')->nullable();
            $table->string('status');
            $table->timestamps();
            $table->unique(['domain']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('tenant_users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->string('employee_number')->nullable();
            $table->string('job_title')->nullable();
            $table->string('status');
            $table->date('joined_at')->nullable();
            $table->date('left_at')->nullable();
            $table->boolean('is_owner')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('setting_key');
            $table->json('setting_value')->nullable();
            $table->text('encrypted_value')->nullable();
            $table->string('category')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'setting_key']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('tenant_integrations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('provider');
            $table->string('integration_type');
            $table->string('display_name')->nullable();
            $table->text('encrypted_credentials')->nullable();
            $table->json('configuration')->nullable();
            $table->string('webhook_secret_hash')->nullable();
            $table->string('status');
            $table->dateTime('last_synced_at')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('tenant_number_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('entity_type');
            $table->string('prefix')->nullable();
            $table->integer('year')->default(0)->nullable();
            $table->bigInteger('next_number');
            $table->integer('padding')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'entity_type', 'year']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('tenant_kyc_requirements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('document_type');
            $table->boolean('is_required')->default(false);
            $table->json('validation_rules')->nullable();
            $table->boolean('expiry_required')->default(false);
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('sub_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('plan_id');
            $table->string('status');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->dateTime('trial_ends_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('billing_currency');
            $table->decimal('agreed_price', 20, 4);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('sub_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('subscription_id');
            $table->string('invoice_number');
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('subtotal', 20, 4);
            $table->decimal('tax', 20, 4);
            $table->decimal('total', 20, 4);
            $table->decimal('amount_paid', 20, 4);
            $table->string('currency_code');
            $table->string('status');
            $table->dateTime('issued_at');
            $table->dateTime('due_at')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('sub_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('invoice_id');
            $table->decimal('amount', 20, 4);
            $table->string('currency_code');
            $table->string('provider')->nullable();
            $table->string('provider_reference')->nullable();
            $table->string('payment_method');
            $table->dateTime('paid_at')->nullable();
            $table->string('status');
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('sub_usage_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('metric');
            $table->bigInteger('quantity');
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
    }

    public function down(): void {
        Schema::dropIfExists('sub_usage_snapshots');
        Schema::dropIfExists('sub_payments');
        Schema::dropIfExists('sub_invoices');
        Schema::dropIfExists('sub_subscriptions');
        Schema::dropIfExists('tenant_kyc_requirements');
        Schema::dropIfExists('tenant_number_sequences');
        Schema::dropIfExists('tenant_integrations');
        Schema::dropIfExists('tenant_settings');
        Schema::dropIfExists('tenant_users');
        Schema::dropIfExists('tenant_domains');
        Schema::dropIfExists('tenant_institutions');
        Schema::dropIfExists('sub_plans');
    }
};
