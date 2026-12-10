<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('notif_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('code');
            $table->string('channel');
            $table->string('subject')->nullable();
            $table->longText('body');
            $table->string('locale');
            $table->boolean('enabled')->default(false);
            $table->json('variables')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'code', 'locale', 'channel']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('notif_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('template_id')->nullable();
            $table->string('channel');
            $table->string('recipient');
            $table->string('subject')->nullable();
            $table->longText('body');
            $table->string('reference_type')->nullable();
            $table->bigInteger('reference_id')->nullable();
            $table->string('status');
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('notif_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('message_id');
            $table->string('provider');
            $table->string('provider_message_id')->nullable();
            $table->integer('attempt_number')->default(0);
            $table->string('response_code')->nullable();
            $table->json('response_payload')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->string('status');
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('action');
            $table->string('entity_type');
            $table->bigInteger('entity_id')->nullable();
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('audit_security_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('event_type');
            $table->string('severity');
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->json('details')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('doc_files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('owner_type');
            $table->bigInteger('owner_id');
            $table->string('document_type');
            $table->string('storage_disk');
            $table->string('storage_path');
            $table->string('original_name');
            $table->string('mime_type')->nullable();
            $table->bigInteger('size_bytes');
            $table->string('checksum')->nullable();
            $table->string('visibility');
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->dateTime('uploaded_at');
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('sys_api_clients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->string('client_key');
            $table->string('secret_hash');
            $table->json('abilities')->nullable();
            $table->json('allowed_ips')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'client_key']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('sys_webhook_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('event_type');
            $table->string('target_url');
            $table->text('secret_encrypted');
            $table->boolean('active')->default(false);
            $table->json('retry_policy')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('sys_webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('subscription_id');
            $table->uuid('event_id');
            $table->json('payload');
            $table->integer('attempts')->default(0);
            $table->integer('last_response_code')->default(0)->nullable();
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->string('status');
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('report_type');
            $table->json('filters')->nullable();
            $table->unsignedBigInteger('requested_by');
            $table->string('status');
            $table->string('file_path')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
Schema::create('ops_daily_snapshots', function (Blueprint $table) {
    $table->id();

    $table->unsignedBigInteger('tenant_id');
    $table->unsignedBigInteger('branch_id')->nullable();

    $table->date('snapshot_date');
    $table->string('currency_code', 3);

    $table->integer('active_clients')->default(0);
    $table->integer('active_loans')->default(0);

    $table->decimal('gross_loan_portfolio', 20, 4);
    $table->decimal('par_1', 20, 4);
    $table->decimal('par_30', 20, 4);
    $table->decimal('par_90', 20, 4);
    $table->decimal('collections', 20, 4);
    $table->decimal('savings_balance', 20, 4);

    $table->timestamps();

    // Unique snapshot per tenant, branch, date and currency
    $table->unique(
        ['tenant_id', 'snapshot_date', 'branch_id', 'currency_code'],
        'ods_tenant_date_branch_currency_uk'
    );

    // Tenant index
    $table->index('tenant_id', 'ods_tenant_idx');

    // Branch index
    $table->index('branch_id', 'ods_branch_idx');

    // Tenant-scoped unique identifier
    $table->unique(
        ['tenant_id', 'id'],
        'ods_tenant_id_uk'
    );
});
    }

    public function down(): void {
        Schema::dropIfExists('ops_daily_snapshots');
        Schema::dropIfExists('report_exports');
        Schema::dropIfExists('sys_webhook_deliveries');
        Schema::dropIfExists('sys_webhook_subscriptions');
        Schema::dropIfExists('sys_api_clients');
        Schema::dropIfExists('doc_files');
        Schema::dropIfExists('audit_security_events');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notif_delivery_logs');
        Schema::dropIfExists('notif_messages');
        Schema::dropIfExists('notif_templates');
    }
};
