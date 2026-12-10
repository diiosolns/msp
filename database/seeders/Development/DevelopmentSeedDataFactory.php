<?php

namespace Database\Seeders\Development;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

final class DevelopmentSeedDataFactory
{
    public function __construct(private array $schema, private array $foreignKeys) {}

    public function seedTable(string $table, int $rows = 3): void
    {
        if (DB::table($table)->exists()) return;
        if (!isset($this->schema[$table])) throw new RuntimeException("Missing seed schema for {$table}.");
        $fields = array_column($this->schema[$table], null, 'name');
        for ($i = 1; $i <= $rows; $i++) {
            $row = [];
            // Tenant is the owner of every composite FK; resolve it BEFORE self references.
            if (isset($fields['tenant_id'])) {
                $tenant = DB::table('tenant_institutions')->orderBy('id')->offset($i - 1)->first();
                if (!$tenant) $tenant = DB::table('tenant_institutions')->orderBy('id')->first();
                if (!$tenant) throw new RuntimeException("Cannot seed {$table}: no tenant_institutions records.");
                $row['tenant_id'] = $tenant->id;
            }
            foreach ($this->foreignKeys[$table] ?? [] as $fk) {
                $locals = $fk['local'];
                $references = $fk['ref'];
                $pending = array_values(array_filter($locals, fn ($col) => !array_key_exists($col, $row)));
                if (!$pending) continue;
                $query = DB::table($fk['table']);
                // Match any known components of the FK, including tenant_id.
                foreach ($locals as $index => $local) {
                    if (array_key_exists($local, $row) && $row[$local] !== null) {
                        $query->where($references[$index], $row[$local]);
                    }
                }
                // A nullable self-reference must start as a root row.
                $optional = true;
                foreach ($pending as $col) {
                    if (!($fields[$col]['nullable'] ?? false)) { $optional = false; break; }
                }
                $count = (clone $query)->count();
                if ($count === 0) {
                    if ($optional) {
                        foreach ($pending as $col) $row[$col] = null;
                        continue;
                    }
                    throw new RuntimeException("Cannot seed {$table}: required FK ".implode(', ', $pending)." has no matching {$fk['table']} record (tenant_id=".($row['tenant_id'] ?? 'none').").");
                }
                $ref = $query->orderBy('id')->offset(($i - 1) % $count)->first();
                foreach ($locals as $index => $local) {
                    if (!array_key_exists($local, $row)) $row[$local] = $ref->{$references[$index]};
                }
            }
            foreach ($this->schema[$table] as $field) {
                $name = $field['name'];
                if ($name === 'id' || array_key_exists($name, $row)) continue;
                $row[$name] = $this->value($table, $name, $field['type'], $field['nullable'], $i, $row);
            }
            DB::table($table)->insert($row);
        }
    }

    private function value(string $table, string $name, string $type, bool $nullable, int $i, array $row = []): mixed
    {
        // Column types must take precedence over column-name heuristics.
        if ($nullable && (str_ends_with($name, '_id') || in_array($name, ['remember_token', 'reserved_at', 'cancelled_at', 'finished_at'], true))) return null;
        if ($type === 'json') {
            if ($name === 'allowed_ips') return json_encode(['127.0.0.'.($i + 1)], JSON_THROW_ON_ERROR);
            if ($name === 'abilities') return json_encode(['*'], JSON_THROW_ON_ERROR);
            return json_encode(['seeded' => true, 'scenario' => $i], JSON_THROW_ON_ERROR);
        }
        if ($type === 'date') return now()->subDays($i)->toDateString();
        if (in_array($type, ['datetime', 'timestamp'], true)) return now()->subDays($i)->format('Y-m-d H:i:s');
        if ($type === 'bool') return $i === 1;
        if (in_array($type, ['int', 'bigint', 'big', 'fk', 'tenant', 'branch'], true)) return $i;
        if ($type === 'money') return 100000 * $i;
        if ($type === 'decimal') return 10.0 * $i;
        if ($name === 'password') return Hash::make('Password@123');
        if ($name === 'email') return strtolower($table)."{$i}@example.test";
        if (str_contains($name, 'email')) return "test{$i}@example.test";
        if ($name === 'phone' || str_contains($name, 'phone')) return '+255710000'.str_pad((string)$i, 3, '0', STR_PAD_LEFT);
        if ($name === 'currency_code') return 'TZS';
        if ($name === 'country_code' || $name === 'iso2') return ['TZ', 'KE', 'UG'][($i - 1) % 3];
        if ($name === 'iso3') return ['TZA', 'KEN', 'UGA'][($i - 1) % 3];
        if ($name === 'timezone') return 'Africa/Dar_es_Salaam';
        if ($name === 'dial_code') return ['+255', '+254', '+256'][($i - 1) % 3];
        if ($name === 'gender') return $i % 2 ? 'male' : 'female';
        if ($name === 'status') return 'active';
        if (str_contains($name, 'kyc_status')) return 'verified';
        if (str_contains($name, 'risk_rating')) return ['low', 'medium', 'high'][($i - 1) % 3];
        if (str_contains($name, 'billing_cycle')) return 'monthly';
        if (str_contains($name, 'institution_type')) return 'microfinance';
        if (str_contains($name, 'client_type')) return $i === 3 ? 'business' : 'individual';
        if (str_contains($name, 'interest_method')) return 'declining_balance';
        if (str_contains($name, 'repayment_frequency')) return 'monthly';
        if (str_contains($name, 'transaction_type')) return 'credit';
        if (str_contains($name, 'entry_type')) return 'manual';
        if (str_contains($name, 'account_type')) return 'asset';
        if (str_contains($name, 'normal_balance')) return 'debit';
        if (str_contains($name, 'method')) return 'cash';
        if (str_contains($name, 'channel')) return 'web';
        if (str_contains($name, 'code') || str_ends_with($name, '_number') || $name === 'reference') return strtoupper(substr($table, 0, 6)).'-'.str_pad((string)$i, 4, '0', STR_PAD_LEFT);
        if ($name === 'uuid' || str_ends_with($name, '_uuid')) return (string) Str::uuid();
        if (str_contains($name, 'slug')) return Str::slug($table.'-'.$i);
        if ($name === 'tokenable_type') return 'App\\Models\\System\\SysUser';
        if (str_contains($name, 'token')) return hash('sha256', $table.'-'.$name.'-'.$i);
        if (str_contains($name, 'ip')) return '127.0.0.'.($i + 1);
        if (str_contains($name, 'path')) return 'development/'.$table.'/'.$i.'.pdf';
        if ($name === 'mime_type') return 'application/pdf';
        if (str_contains($name, 'url') || $name === 'endpoint') return 'https://example.test/'.$table.'/'.$i;
        if (in_array($type, ['text', 'longText'], true)) return "Development seed data for {$table}.{$name} scenario {$i}";
        if ($nullable && $i === 3) return null;
        return Str::limit(Str::headline($name).' '.$i, 190, '');
    }
}
