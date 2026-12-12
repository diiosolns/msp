<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Support\Money\Decimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;

final class ReportBuilder
{
    public function __construct(
        private readonly ReportCatalog $catalog,
        private readonly ReportAccess $access
    ) {}

    public function filters(array $validated): array
    {
        $branch = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $this->access->assertBranchScopeAvailable($branch);
        return [
            'branch_id' => $branch,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'search' => trim($validated['search'] ?? ''),
        ];
    }

    public function query(string $type, array $filters): Builder
    {
        $definition = $this->catalog->definition($type);
        $table = $definition['table'];
        abort_unless($table && Schema::hasTable($table), 503, 'Required report table is not available: '.($table ?? ''));
        abort_unless(Schema::hasColumn($table, 'tenant_id'), 503, 'Tenant scope missing on report table.');
        $q = DB::table($table)->where($table.'.tenant_id', $this->access->tenantId());
        $ids = $this->access->assertBranchScopeAvailable($filters['branch_id']);
        $branchColumn = $type === 'branches' ? 'id'
            : (Schema::hasColumn($table, 'branch_id') ? 'branch_id' : null);
        // Never silently leak institution-wide records to a non-owner if branch linkage is absent.
        if (!$this->access->owner() && !$branchColumn) {
            abort(403, 'This report has no branch identifier; restricted reporting is unavailable.');
        }
        if ($ids) {
            abort_unless($branchColumn, 503, 'Branch-scoped reporting is unavailable for this dataset.');
            $q->whereIn($table.'.'.$branchColumn, $ids);
        }
        if ($type === 'arrears') {
            abort_unless(Schema::hasColumn($table, 'days_past_due'), 503, 'Arrears aging data unavailable.');
            $q->where($table.'.days_past_due', '>', 0);
        }
        $dateColumn = $this->catalog->column($table, $definition['date']);
        if (($filters['from'] || $filters['to']) && !$dateColumn) {
            abort(422, 'Date filtering is unavailable for this report.');
        }
        if ($dateColumn && $filters['from']) $q->whereDate($table.'.'.$dateColumn, '>=', $filters['from']);
        if ($dateColumn && $filters['to']) $q->whereDate($table.'.'.$dateColumn, '<=', $filters['to']);
        if ($filters['search'] !== '') {
            $columns = array_values(array_filter($definition['search'], fn($c) => Schema::hasColumn($table, $c)));
            if ($columns) {
                $search = str_replace(['%', '_', '\\'], ['\\%', '\\_', '\\\\'], $filters['search']);
                $q->where(function (Builder $q) use ($columns, $search, $table): void {
                    foreach ($columns as $column) $q->orWhere($table.'.'.$column, 'like', '%'.$search.'%');
                });
            }
        }
        $select = array_values(array_unique(array_filter($this->catalog->fields($type))));
        if (Schema::hasColumn($table, 'id') && !in_array('id', $select, true)) $select[] = 'id';
        abort_unless($select, 503, 'No report columns are available.');
        return $q->select(array_map(fn($c) => $table.'.'.$c, $select));
    }

    public function rows(string $type, array $filters, int $limit): Collection
    {
        if ($type === 'regulatory') return $this->regulatory($filters);
        $q = $this->query($type, $filters);
        $table = $this->catalog->definition($type)['table'];
        if (Schema::hasColumn($table, 'id')) $q->orderBy($table.'.id');
        return $q->limit($limit)->get()->map(fn($row) => $this->displayRow($type, $row));
    }

    public function cursor(string $type, array $filters): iterable
    {
        if ($type === 'regulatory') {
            foreach ($this->regulatory($filters) as $row) yield $row;
            return;
        }
        $q = $this->query($type, $filters);
        $table = $this->catalog->definition($type)['table'];
        if (Schema::hasColumn($table, 'id')) $q->orderBy($table.'.id');
        foreach ($q->cursor() as $row) yield $this->displayRow($type, $row);
    }

    public function displayRow(string $type, object $row): array
    {
        $out = [];
        foreach ($this->catalog->fields($type) as $label => $column) {
            $out[$label] = $column ? ($row->{$column} ?? null) : null;
        }
        return $out;
    }

    public function total(string $type, array $filters): int
    {
        return $type === 'regulatory' ? $this->regulatory($filters)->count()
            : $this->query($type, $filters)->count();
    }

    public function summary(string $type, array $filters): array
    {
        if ($type === 'regulatory') return [];
        $table = $this->catalog->definition($type)['table'];
        $q = $this->query($type, $filters);
        $result = ['Records' => (clone $q)->count()];
        // V1-D30: amounts are never added across currencies. One currency: the figures plus a Currency line;
        // several: one set of figures per currency, labelled with the code.
        $currencies = $this->currencies($table, $q);
        if ($currencies->count() <= 1) {
            if ($currencies->count() === 1) $result['Currency'] = $currencies->first();
            return $result + $this->moneySummary($type, $table, $q, '');
        }
        $column = $this->catalog->column($table, ['currency_code']);
        foreach ($currencies as $currency) {
            $result += $this->moneySummary($type, $table, (clone $q)->where($table.'.'.$column, $currency), ' ('.$currency.')');
        }
        return $result;
    }

    /** Distinct currency codes in the filtered rows (empty when the table has no currency column). */
    private function currencies(string $table, $q): Collection
    {
        $column = $this->catalog->column($table, ['currency_code']);
        if (!$column) return collect();
        return (clone $q)->reorder()->select($table.'.'.$column.' as report_currency')->distinct()->pluck('report_currency')
            ->filter()->map(fn ($c) => (string) $c)->unique()->sort()->values();
    }

    private function moneySummary(string $type, string $table, $q, string $suffix): array
    {
        $result = [];
        foreach ($this->catalog->definition($type)['money'] as $label) {
            $column = $this->catalog->fields($type)[$label] ?? null;
            if ($column) $result[$label.$suffix] = Decimal::fmt((clone $q)->sum($table.'.'.$column));
        }
        if ($type === 'portfolio' || $type === 'arrears') {
            $column = $this->catalog->column($table, ['days_past_due']);
            $balance = $this->catalog->column($table, ['principal_outstanding']);
            if ($column && $balance) {
                $atRisk = Decimal::fmt((clone $q)->where($table.'.'.$column, '>=', 30)->sum($table.'.'.$balance));
                $result['PAR30 amount'.$suffix] = $atRisk;
                if ($type === 'portfolio') {
                    $denominator = (clone $q)->sum($table.'.'.$balance);
                    $result['PAR30 %'.$suffix] = Decimal::isPositive($denominator) ? Decimal::fmt(Decimal::div(Decimal::mul($atRisk, '100', 8), $denominator, 2), 2) : '0.00';
                }
            }
        }
        return $result;
    }

    /** Internal monitoring figures only; all inputs are tenant/branch scoped. */
    public function regulatory(array $filters): Collection
    {
        $output = collect();
        foreach (['clients' => 'Registered clients', 'portfolio' => 'Loan accounts', 'arrears' => 'Overdue loan accounts', 'savings' => 'Savings accounts'] as $type => $name) {
            $table = $this->catalog->definition($type)['table'];
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'tenant_id')) continue;
            // query() enforces the same authorization, branch, and date rules.
            $output->push(['Indicator' => $name, 'Value' => $this->query($type, $filters)->count(), 'Unit' => 'accounts']);
        }
        foreach (['portfolio' => ['Principal outstanding', 'Outstanding loan principal'],
                  'savings' => ['Ledger balance', 'Savings ledger balance']] as $type => $metric) {
            $table = $this->catalog->definition($type)['table'];
            if (!Schema::hasTable($table)) continue;
            $col = $this->catalog->fields($type)[$metric[0]] ?? null;
            if (!$col) continue;
            $q = $this->query($type, $filters);
            $currencyColumn = $this->catalog->column($table, ['currency_code']);
            $currencies = $this->currencies($table, $q);
            if ($currencies->isEmpty()) {
                $output->push(['Indicator' => $metric[1], 'Value' => Decimal::fmt((clone $q)->sum($table.'.'.$col)), 'Unit' => 'currency']);
                continue;
            }
            foreach ($currencies as $currency) {
                // One line per currency (V1-D30); the unit names the currency.
                $output->push(['Indicator' => $metric[1], 'Value' => Decimal::fmt((clone $q)->where($table.'.'.$currencyColumn, $currency)->sum($table.'.'.$col)), 'Unit' => $currency]);
            }
        }
        return $output;
    }
}
