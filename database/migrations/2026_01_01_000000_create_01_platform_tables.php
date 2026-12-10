<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('sys_users', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid');
            $table->string('name');
            $table->string('email');
            $table->dateTime('email_verified_at')->nullable();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->dateTime('password_changed_at')->nullable();
            $table->boolean('is_platform_admin')->default(false);
            $table->string('status');
            $table->dateTime('last_login_at')->nullable();
            $table->string('last_login_ip')->nullable();
            $table->string('remember_token')->nullable();
            $table->timestamps();
            $table->unique(['email']);
            $table->unique(['uuid']);
        });
        Schema::create('sys_password_reset_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('token');
            $table->dateTime('created_at')->nullable();
        });
        Schema::create('sys_personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('tokenable_type');
            $table->bigInteger('tokenable_id');
            $table->string('name');
            $table->string('token');
            $table->text('abilities')->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['token']);
        });
        Schema::create('sys_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->json('value')->nullable();
            $table->boolean('is_secret')->default(false);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['key']);
        });
        Schema::create('sys_feature_flags', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->boolean('enabled')->default(false);
            $table->json('configuration')->nullable();
            $table->timestamps();
            $table->unique(['code']);
        });
        Schema::create('sys_currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->string('symbol')->nullable();
            $table->integer('decimal_places')->default(0);
            $table->boolean('active')->default(false);
            $table->timestamps();
            $table->unique(['code']);
        });
        Schema::create('sys_countries', function (Blueprint $table) {
            $table->id();
            $table->string('iso2');
            $table->string('iso3');
            $table->string('name');
            $table->string('dial_code')->nullable();
            $table->timestamps();
            $table->unique(['iso2']);
        });
        Schema::create('sys_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue');
            $table->longText('payload');
            $table->integer('attempts')->default(0);
            $table->bigInteger('reserved_at')->nullable();
            $table->bigInteger('available_at');
            $table->bigInteger('created_at_epoch');
        });
        Schema::create('sys_failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid');
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at');
            $table->unique(['uuid']);
        });
        Schema::create('sys_job_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_id');
            $table->string('name');
            $table->integer('total_jobs')->default(0);
            $table->integer('pending_jobs')->default(0);
            $table->integer('failed_jobs')->default(0);
            $table->longText('failed_job_ids');
            $table->text('options')->nullable();
            $table->bigInteger('cancelled_at')->nullable();
            $table->bigInteger('created_at_epoch');
            $table->bigInteger('finished_at')->nullable();
            $table->unique(['batch_id']);
        });
        Schema::create('sys_cache', function (Blueprint $table) {
            $table->id();
            $table->string('cache_key');
            $table->longText('value');
            $table->bigInteger('expiration');
            $table->unique(['cache_key']);
        });
        Schema::create('sys_cache_locks', function (Blueprint $table) {
            $table->id();
            $table->string('cache_key');
            $table->string('owner');
            $table->bigInteger('expiration');
            $table->unique(['cache_key']);
        });
    }

    public function down(): void {
        Schema::dropIfExists('sys_cache_locks');
        Schema::dropIfExists('sys_cache');
        Schema::dropIfExists('sys_job_batches');
        Schema::dropIfExists('sys_failed_jobs');
        Schema::dropIfExists('sys_jobs');
        Schema::dropIfExists('sys_countries');
        Schema::dropIfExists('sys_currencies');
        Schema::dropIfExists('sys_feature_flags');
        Schema::dropIfExists('sys_settings');
        Schema::dropIfExists('sys_personal_access_tokens');
        Schema::dropIfExists('sys_password_reset_tokens');
        Schema::dropIfExists('sys_users');
    }
};
