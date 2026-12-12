<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 9D: optional profile photo per login (additive, nullable; existing rows unchanged). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sys_users', 'avatar_path')) {
            Schema::table('sys_users', function (Blueprint $table) {
                $table->string('avatar_path')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sys_users', 'avatar_path')) {
            Schema::table('sys_users', function (Blueprint $table) {
                $table->dropColumn('avatar_path');
            });
        }
    }
};
