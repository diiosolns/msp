<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('branch_offices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('code');
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('region')->nullable();
            $table->string('district')->nullable();
            $table->unsignedBigInteger('manager_user_id')->nullable();
            $table->string('status');
            $table->date('opened_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('branch_user_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('user_id');
            $table->boolean('is_primary')->default(false);
            $table->dateTime('assigned_at');
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'branch_id', 'user_id']);
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('sys_roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('scope');
            $table->boolean('is_system')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('sys_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('module');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['code']);
        });
        Schema::create('sys_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->timestamps();
            $table->unique(['role_id', 'permission_id']);
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('sys_user_roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->dateTime('assigned_at');
            $table->timestamps();
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('sys_user_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('permission_id');
            $table->string('effect');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamps();
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'id']);
        });
        Schema::create('sys_approval_limits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('transaction_type');
            $table->string('currency_code');
            $table->decimal('maximum_amount', 20, 4);
            $table->boolean('active')->default(false);
            $table->timestamps();
            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
        });
    }

    public function down(): void {
        Schema::dropIfExists('sys_approval_limits');
        Schema::dropIfExists('sys_user_permissions');
        Schema::dropIfExists('sys_user_roles');
        Schema::dropIfExists('sys_role_permissions');
        Schema::dropIfExists('sys_permissions');
        Schema::dropIfExists('sys_roles');
        Schema::dropIfExists('branch_user_assignments');
        Schema::dropIfExists('branch_offices');
    }
};
