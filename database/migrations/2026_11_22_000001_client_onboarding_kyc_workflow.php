<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!\App\Support\Database\MySqlFamily::is()) {
            throw new RuntimeException('This migration requires MySQL. Review engine conversion before deploying elsewhere.');
        }
        // ALTER TABLE implicitly commits. Take a full backup and pause writes before migrating.
        $tables = DB::select("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE='BASE TABLE' AND LEFT(TABLE_NAME,7) = 'client_'");
        foreach ($tables as $table) {
            $name = (string) $table->name;
            if (!preg_match('/^client_[a-z0-9_]+$/', $name)) continue;
            $engine = DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$name]);
            if ($engine && strtoupper((string) $engine->engine) !== 'INNODB') {
                DB::statement('ALTER TABLE `'.$name.'` ENGINE=InnoDB');
            }
        }
        Schema::table('client_profiles', function (Blueprint $table) {
            if (!Schema::hasColumn('client_profiles', 'kyc_assigned_to')) $table->unsignedBigInteger('kyc_assigned_to')->nullable();
            if (!Schema::hasColumn('client_profiles', 'kyc_submitted_by')) $table->unsignedBigInteger('kyc_submitted_by')->nullable();
            if (!Schema::hasColumn('client_profiles', 'kyc_submitted_at')) $table->dateTime('kyc_submitted_at')->nullable();
            if (!Schema::hasColumn('client_profiles', 'kyc_decided_by')) $table->unsignedBigInteger('kyc_decided_by')->nullable();
            if (!Schema::hasColumn('client_profiles', 'kyc_decided_at')) $table->dateTime('kyc_decided_at')->nullable();
            if (!Schema::hasColumn('client_profiles', 'kyc_version')) $table->unsignedInteger('kyc_version')->default(0);
        });
        if (Schema::hasTable('client_addresses') && !Schema::hasColumn('client_addresses','address_line')) {
            Schema::table('client_addresses',fn(Blueprint $table) => $table->text('address_line')->nullable());
        }
        if (!Schema::hasTable('client_kyc_events')) {
            Schema::create('client_kyc_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('client_id');
                $table->unsignedBigInteger('actor_id');
                $table->string('action', 50);
                $table->string('from_status', 50)->nullable();
                $table->string('to_status', 50)->nullable();
                $table->unsignedInteger('kyc_version');
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['tenant_id','client_id','id'],'client_kyc_events_lookup');
            });
            DB::statement('ALTER TABLE `client_kyc_events` ENGINE=InnoDB');
        }
    }
    public function down(): void
    {
        // Do not downgrade InnoDB tables to MyISAM.
        Schema::dropIfExists('client_kyc_events');
        if (Schema::hasTable('client_addresses') && Schema::hasColumn('client_addresses','address_line')) {
            Schema::table('client_addresses',fn(Blueprint $table) => $table->dropColumn('address_line'));
        }
        Schema::table('client_profiles', function (Blueprint $table) {
            foreach (['kyc_assigned_to','kyc_submitted_by','kyc_submitted_at','kyc_decided_by','kyc_decided_at','kyc_version'] as $column) {
                if (Schema::hasColumn('client_profiles',$column)) $table->dropColumn($column);
            }
        });
    }
};
