<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9 (V1-D10): time-based one-time passwords (RFC 6238) for sign-in.
 *
 * Additive and resumable: nullable columns on sys_users only, no existing value changes. The secret and the recovery
 * code hashes are stored encrypted with the application key; last_used_step stops a code being used twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $add = [
            'two_factor_secret' => fn (Blueprint $t) => $t->text('two_factor_secret')->nullable(),
            'two_factor_recovery_codes' => fn (Blueprint $t) => $t->text('two_factor_recovery_codes')->nullable(),
            'two_factor_confirmed_at' => fn (Blueprint $t) => $t->dateTime('two_factor_confirmed_at')->nullable(),
            'two_factor_last_used_step' => fn (Blueprint $t) => $t->unsignedBigInteger('two_factor_last_used_step')->nullable(),
        ];
        foreach ($add as $column => $definition) {
            if (! Schema::hasColumn('sys_users', $column)) {
                Schema::table('sys_users', fn (Blueprint $t) => $definition($t));
            }
        }
    }

    public function down(): void
    {
        foreach (['two_factor_last_used_step', 'two_factor_confirmed_at', 'two_factor_recovery_codes', 'two_factor_secret'] as $column) {
            if (Schema::hasColumn('sys_users', $column)) {
                Schema::table('sys_users', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
