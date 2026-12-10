<?php

namespace App\Services\Accounting;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\ValidationException;

final class BankingDateFilter
{
    /**
     * Resolve the selected reporting period.
     *
     * Defaults to the current month when no period is selected.
     */
    public static function resolve(Request $request): array
    {
        $request->validate([
            'period' => [
                'nullable',
                'in:all,today,yesterday,this_week,last_week,this_month,last_month,this_quarter,last_quarter,this_year,last_year,last_7_days,last_30_days,custom',
            ],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'in:10,25,50,100'],
        ]);

        $period = $request->query('period') ?: 'this_month';

        $today = CarbonImmutable::today();

        [$from, $to] = match ($period) {
            'today' => [
                $today,
                $today,
            ],

            'yesterday' => [
                $today->subDay(),
                $today->subDay(),
            ],

            'this_week' => [
                $today->startOfWeek(),
                $today->endOfWeek(),
            ],

            'last_week' => [
                $today->subWeek()->startOfWeek(),
                $today->subWeek()->endOfWeek(),
            ],

            'this_month' => [
                $today->startOfMonth(),
                $today->endOfMonth(),
            ],

            'last_month' => [
                $today->subMonthNoOverflow()->startOfMonth(),
                $today->subMonthNoOverflow()->endOfMonth(),
            ],

            'this_quarter' => [
                $today->startOfQuarter(),
                $today->endOfQuarter(),
            ],

            'last_quarter' => [
                $today->subQuarter()->startOfQuarter(),
                $today->subQuarter()->endOfQuarter(),
            ],

            'this_year' => [
                $today->startOfYear(),
                $today->endOfYear(),
            ],

            'last_year' => [
                $today->subYear()->startOfYear(),
                $today->subYear()->endOfYear(),
            ],

            'last_7_days' => [
                $today->subDays(6),
                $today,
            ],

            'last_30_days' => [
                $today->subDays(29),
                $today,
            ],

            'custom' => [
                $request->filled('from')
                    ? CarbonImmutable::createFromFormat(
                        '!Y-m-d',
                        $request->query('from')
                    )
                    : null,

                $request->filled('to')
                    ? CarbonImmutable::createFromFormat(
                        '!Y-m-d',
                        $request->query('to')
                    )
                    : null,
            ],

            'all' => [
                null,
                null,
            ],
        };

        if ($period === 'custom' && !$from && !$to) {
            throw ValidationException::withMessages([
                'from' => 'Enter at least one date for a custom date range.',
            ]);
        }

        if ($from && $to && $from->gt($to)) {
            throw ValidationException::withMessages([
                'to' => 'The end date must not be earlier than the start date.',
            ]);
        }

        return [
            'period' => $period,
            'from' => $from?->toDateString(),
            'to' => $to?->toDateString(),
        ];
    }

    /**
     * Apply date filtering to a single date or datetime column.
     *
     * Supports:
     * - Eloquent Builder (Model::query())
     * - Query Builder (DB::table())
     */
    public static function apply(
        EloquentBuilder|QueryBuilder $query,
        string $column,
        array $dates
    ): EloquentBuilder|QueryBuilder {
        $from = $dates['from'] ?? null;
        $to = $dates['to'] ?? null;

        if ($from !== null && $from !== '') {
            $query->whereDate($column, '>=', $from);
        }

        if ($to !== null && $to !== '') {
            $query->whereDate($column, '<=', $to);
        }

        return $query;
    }

    /**
     * Apply date-range overlap filtering.
     *
     * A record overlaps the selected period when:
     *
     * record.end_date >= selected.from
     * AND
     * record.start_date <= selected.to
     *
     * Useful for:
     * - Bank reconciliations
     * - Fiscal periods
     * - Fiscal years
     */
    public static function overlap(
        EloquentBuilder|QueryBuilder $query,
        string $startColumn,
        string $endColumn,
        array $dates
    ): EloquentBuilder|QueryBuilder {
        $from = $dates['from'] ?? null;
        $to = $dates['to'] ?? null;

        if ($from !== null && $from !== '') {
            $query->whereDate(
                $endColumn,
                '>=',
                $from
            );
        }

        if ($to !== null && $to !== '') {
            $query->whereDate(
                $startColumn,
                '<=',
                $to
            );
        }

        return $query;
    }
}
