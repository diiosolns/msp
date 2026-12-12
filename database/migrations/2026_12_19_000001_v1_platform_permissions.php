<?php

use App\Services\Access\PlatformPermissionResolver;
use App\Services\Access\TenantRoleProvisioner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Decision D-5: platform staff are authorised by platform.* codes held through platform roles.
 *
 * Inserts the new catalogue codes (platform.access.*, platform.tenant_accounting.*) into sys_permissions and the
 * platform role definitions into the existing Spatie tables (permissions, roles, role_has_permissions). Inserts only;
 * nothing is deleted or rewritten, and NO role is assigned to any login: after an upgrade the operator assigns the
 * Super Administrator role explicitly (php artisan v1:platform-role, docs/V1_OPERATIONS.md §3). Idempotent.
 *
 * Adds sys_platform_audit_events: platform-wide privilege changes (role assigned / revoked) need a durable record,
 * and audit_logs / audit_security_events require a tenant_id that such events do not have.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sys_platform_audit_events')) {
            Schema::create('sys_platform_audit_events', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('actor_user_id')->nullable()->comment('NULL = operator shell command');
                $table->string('action', 100);
                $table->unsignedBigInteger('target_user_id')->nullable();
                $table->json('details')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->dateTime('occurred_at');
                $table->timestamp('created_at')->nullable();
                $table->index(['target_user_id', 'occurred_at']);
                $table->index(['action', 'occurred_at']);
            });
        }
        app(TenantRoleProvisioner::class)->syncCatalogue();
        PlatformPermissionResolver::provision();
    }

    public function down(): void
    {
        // Forward-only: catalogue and role definitions are kept (they are referenced by audit history).
    }
};
