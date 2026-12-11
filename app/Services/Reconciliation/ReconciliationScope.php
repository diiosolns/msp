<?php

namespace App\Services\Reconciliation;

use App\Services\Access\PermissionResolver;
use App\Support\TenantAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Tenant and branch scope, maker/checker identity and history for both reconciliation workflows.
 *
 * A reconciliation header is either branch-scoped (branch_id set: users holding the code in that branch) or
 * institution-wide (branch_id NULL: only users holding the code institution-wide). Every read of headers,
 * lines, exports and every action goes through here, so a branch user can never see another branch's or an
 * institution-wide reconciliation by id.
 */
final class ReconciliationScope
{
    public function __construct(private readonly TenantAccess $access, private readonly PermissionResolver $resolver) {}

    public function tenant(): int
    {
        return $this->access->id();
    }

    public function user(): int
    {
        return (int) auth()->id();
    }

    public function wide(string $code): bool
    {
        return auth()->check() && $this->resolver->allowsInstitutionWide($this->tenant(), $this->user(), $code);
    }

    /** @return list<int> */
    public function branches(string $code): array
    {
        return $this->access->branchIdsFor($code);
    }

    /** Restricts a header query to what the user may see with $code. */
    public function headers(Builder $q, string $code, string $branchColumn = 'branch_id'): Builder
    {
        $branches = $this->branches($code);
        $wide = $this->wide($code);
        return $q->where(function ($w) use ($branches, $wide, $branchColumn) {
            $w->whereIn($branchColumn, $branches ?: [0]);
            if ($wide) {
                $w->orWhereNull($branchColumn);
            }
        });
    }

    public function can(string $code, ?int $branchId): bool
    {
        if (!auth()->check()) {
            return false;
        }
        return $branchId === null ? $this->wide($code) : $this->access->canManage($code, $branchId);
    }

    public function authorize(string $code, ?int $branchId): void
    {
        abort_unless($this->can($code, $branchId), 403, 'Insufficient permission for this reconciliation scope.');
    }

    public function event(string $workflow, int $reconciliationId, string $event, ?string $note = null, array $data = [], ?int $lineId = null): void
    {
        DB::table('reconciliation_events')->insert([
            'tenant_id' => $this->tenant(), 'workflow' => $workflow, 'reconciliation_id' => $reconciliationId, 'line_id' => $lineId,
            'actor_id' => auth()->id(), 'event' => $event, 'note' => $note,
            'data' => $data ? json_encode($data, JSON_THROW_ON_ERROR) : null, 'created_at' => now(),
        ]);
        $table = $workflow === 'provider' ? 'pay_reconciliations' : 'acc_bank_reconciliations';
        $this->access->record('reconciliation.' . $workflow . '.' . $event, $table, $reconciliationId, null, array_filter(['note' => $note, 'line_id' => $lineId] + $data));
    }

    public function events(string $workflow, int $reconciliationId)
    {
        return DB::table('reconciliation_events')->where('tenant_id', $this->tenant())->where('workflow', $workflow)
            ->where('reconciliation_id', $reconciliationId)->orderBy('id')->get();
    }

    /**
     * Records the items an approved reconciliation clears. The unique (tenant, workflow, active_key) index makes a
     * second clearance of the same item fail, also under concurrency.
     *
     * @param list<array{0:string,1:int}> $items [item_type, item_id]
     */
    public function clear(string $workflow, int $reconciliationId, array $items): void
    {
        $tenant = $this->tenant();
        foreach (array_chunk($items, 500) as $chunk) {
            DB::table('reconciliation_clearances')->insert(array_map(fn ($i) => [
                'tenant_id' => $tenant, 'workflow' => $workflow, 'reconciliation_id' => $reconciliationId,
                'item_type' => $i[0], 'item_id' => $i[1], 'active_key' => $i[0] . ':' . $i[1], 'released_at' => null, 'created_at' => now(),
            ], $chunk));
        }
    }

    public function release(string $workflow, int $reconciliationId): void
    {
        DB::table('reconciliation_clearances')->where('tenant_id', $this->tenant())->where('workflow', $workflow)
            ->where('reconciliation_id', $reconciliationId)->whereNotNull('active_key')
            ->update(['active_key' => null, 'released_at' => now()]);
    }

    /** @param list<string> $keys "type:id" */
    public function clearedElsewhere(string $workflow, array $keys, int $exceptReconciliationId): array
    {
        if (!$keys) {
            return [];
        }
        return DB::table('reconciliation_clearances')->where('tenant_id', $this->tenant())->where('workflow', $workflow)
            ->whereIn('active_key', $keys)->where('reconciliation_id', '<>', $exceptReconciliationId)->pluck('reconciliation_id', 'active_key')->all();
    }

    /** Signed CSV body: content plus an HMAC over it with the application key (tamper evidence for the file). */
    public static function sign(string $csv): string
    {
        $key = (string) config('app.key');
        $mac = hash_hmac('sha256', $csv, $key);
        return $csv . 'content_sha256,' . hash('sha256', $csv) . "\n" . 'hmac_sha256,' . $mac . "\n";
    }

    public static function csvRow(array $values): string
    {
        return implode(',', array_map(function ($v) {
            $v = $v === null ? '' : (string) $v;
            // Neutralise spreadsheet formulas and quote every field.
            if ($v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) && !is_numeric($v)) {
                $v = "'" . $v;
            }
            return '"' . str_replace('"', '""', $v) . '"';
        }, $values)) . "\n";
    }
}
