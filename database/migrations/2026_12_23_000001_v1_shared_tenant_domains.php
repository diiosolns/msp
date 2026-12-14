<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9G: one domain (for example a reseller's own address) may serve several institutions. The platform-wide
 * unique key on tenant_domains.domain is replaced by (tenant_id, domain): an institution still cannot list the same
 * domain twice. ResolveTenant picks the institution on a shared domain from the signed-in user's membership.
 * No rows are changed. Resumable: each step checks the current index state first.
 */
return new class extends Migration
{
    private const OLD = 'tenant_domains_domain_unique';
    private const NEW = 'tenant_domains_tenant_id_domain_unique';

    public function up(): void
    {
        if (!Schema::hasTable('tenant_domains')) return;
        if (!$this->hasIndex(self::NEW)) {
            Schema::table('tenant_domains', fn (Blueprint $t) => $t->unique(['tenant_id', 'domain'], self::NEW));
        }
        if ($this->hasIndex(self::OLD)) {
            Schema::table('tenant_domains', fn (Blueprint $t) => $t->dropUnique(self::OLD));
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('tenant_domains')) return;
        // Only reversible while no domain is shared by several institutions.
        $shared = DB::table('tenant_domains')->select('domain')->groupBy('domain')->havingRaw('COUNT(*) > 1')->exists();
        if ($shared) {
            throw new RuntimeException('Cannot restore the platform-wide unique domain key: some domains are shared by several institutions.');
        }
        if (!$this->hasIndex(self::OLD)) {
            Schema::table('tenant_domains', fn (Blueprint $t) => $t->unique(['domain'], self::OLD));
        }
        if ($this->hasIndex(self::NEW)) {
            Schema::table('tenant_domains', fn (Blueprint $t) => $t->dropUnique(self::NEW));
        }
    }

    private function hasIndex(string $name): bool
    {
        return collect(Schema::getIndexes('tenant_domains'))->contains(fn (array $i) => $i['name'] === $name);
    }
};
