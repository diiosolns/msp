<?php
namespace App\Services\Audit;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AuditQueryService
{
    public function __construct(private readonly AuditAccess $access) {}

    public function filters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable','string','max:160'],
            'action' => ['nullable','string','max:255'],
            'entity_type' => ['nullable','string','max:255'],
            'severity' => ['nullable','in:info,low,medium,high,critical'],
            'event_type' => ['nullable','string','max:255'],
            'actor_user_id' => ['nullable','integer','min:1'],
            'user_id' => ['nullable','integer','min:1'],
            'correlation_id' => ['nullable','uuid'],
            'from' => ['nullable','date_format:Y-m-d'],
            'to' => ['nullable','date_format:Y-m-d','after_or_equal:from'],
            'per_page' => ['nullable','integer','in:10,25,50,100'],
        ]);
    }

    public function query(string $type, array $filters): Builder
    {
        $security = $type === 'security';
        $table = $security ? 'audit_security_events' : 'audit_logs';
        $query = DB::table($table)->where('tenant_id', $this->access->tenantId());
        if (!empty($filters['q'])) {
            $term = addcslashes($filters['q'], '%_\\');
            $cols = $security ? ['event_type','ip_address','user_agent'] : ['action','entity_type','ip_address','correlation_id'];
            $query->where(function (Builder $q) use ($term, $cols) {
                foreach ($cols as $column) $q->orWhere($column, 'like', "%{$term}%");
            });
        }
        foreach ($security ? ['severity','event_type','user_id'] : ['action','entity_type','actor_user_id','correlation_id'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') $query->where($field, $filters[$field]);
        }
        if (!empty($filters['from'])) $query->where('occurred_at', '>=', $filters['from'].' 00:00:00');
        if (!empty($filters['to'])) $query->where('occurred_at', '<=', $filters['to'].' 23:59:59');
        return $query;
    }

    public function page(string $type, array $filters)
    {
        return $this->query($type, $filters)->orderByDesc('occurred_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
    }

    public function find(string $type, int $id): object
    {
        $table = $type === 'security' ? 'audit_security_events' : 'audit_logs';
        return DB::table($table)->where('tenant_id', $this->access->tenantId())->where('id', $id)->first() ?? abort(404);
    }

    /** Values present in this institution's log, for the filter selects. */
    public function filterOptions(string $type): array
    {
        $security = $type === 'security';
        $table = $security ? 'audit_security_events' : 'audit_logs';
        $tenant = $this->access->tenantId();
        $distinct = fn (string $column) => DB::table($table)->where('tenant_id', $tenant)->whereNotNull($column)->where($column, '!=', '')
            ->distinct()->orderBy($column)->limit(500)->pluck($column)
            ->mapWithKeys(fn ($v) => [(string) $v => (string) $v])->all();
        $userColumn = $security ? 'user_id' : 'actor_user_id';
        $userIds = DB::table($table)->where('tenant_id', $tenant)->whereNotNull($userColumn)->distinct()->limit(1000)->pluck($userColumn);
        $users = DB::table('sys_users')->whereIn('id', $userIds)->orderBy('name')->get(['id', 'name', 'email'])
            ->mapWithKeys(fn ($u) => [(string) $u->id => $u->name.($u->email ? ' ('.$u->email.')' : '')])->all();
        return $security
            ? ['event_type' => $distinct('event_type'), 'users' => $users]
            : ['action' => $distinct('action'), 'entity_type' => $distinct('entity_type'), 'users' => $users];
    }

    public function stats(string $type): array
    {
        $table = $type === 'security' ? 'audit_security_events' : 'audit_logs';
        $base = DB::table($table)->where('tenant_id', $this->access->tenantId());
        $stats = [
            'total' => (clone $base)->count(),
            'today' => (clone $base)->whereDate('occurred_at', today())->count(),
            'last_30_days' => (clone $base)->where('occurred_at', '>=', now()->subDays(30))->count(),
        ];
        if ($type === 'security') {
            $stats['high'] = (clone $base)->where('severity', 'high')->where('occurred_at', '>=', now()->subDays(30))->count();
            $stats['critical'] = (clone $base)->where('severity', 'critical')->where('occurred_at', '>=', now()->subDays(30))->count();
        }
        return $stats;
    }

    public function export(string $type, array $filters): StreamedResponse
    {
        $columns = $type === 'security'
            ? ['id','occurred_at','user_id','event_type','severity','ip_address','user_agent','details']
            : ['id','occurred_at','actor_user_id','action','entity_type','entity_id','ip_address','user_agent','correlation_id','before_values','after_values'];
        $filename = ($type === 'security' ? 'security-events' : 'audit-logs').'-'.now()->format('Ymd-His').'.csv';
        return response()->streamDownload(function () use ($type, $filters, $columns) {
            $output = fopen('php://output', 'w');
            fputcsv($output, $columns);
            $count = 0;
            foreach ($this->query($type, $filters)->orderBy('id')->cursor() as $row) {
                $values = [];
                foreach ($columns as $column) {
                    $value = (string) ($row->{$column} ?? '');
                    // Protect users who open exported logs in spreadsheet software from formula injection.
                    if (preg_match('/^[\s\x00-\x1F]*[=+\-@]/u', $value)) $value = "'".$value;
                    $values[] = $value;
                }
                fputcsv($output, $values);
                if (++$count >= (int) config('audit_compliance.max_export_rows', 10000)) break;
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
