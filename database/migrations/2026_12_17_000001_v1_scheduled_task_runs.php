<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8: one row per scheduled task run (per institution where the task is institution-scoped).
 *
 * A run left "running" by a killed process is marked "interrupted" by the next run of the same task; the tasks
 * themselves are idempotent (unique indexes and row locks), so the next run simply continues the work.
 * Additive and resumable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sys_scheduled_task_runs')) {
            return;
        }
        Schema::create('sys_scheduled_task_runs', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->id();
            $t->string('task', 80);
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->unsignedBigInteger('run_as_user_id')->nullable();
            $t->string('status', 20); // running | completed | skipped | failed | interrupted
            $t->dateTime('started_at');
            $t->dateTime('finished_at')->nullable();
            $t->string('host', 120)->nullable();
            $t->unsignedInteger('pid')->nullable();
            $t->json('summary')->nullable();
            $t->string('message', 1000)->nullable();
            $t->timestamps();
            $t->index(['task', 'status']);
            $t->index(['tenant_id', 'task', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sys_scheduled_task_runs');
    }
};
