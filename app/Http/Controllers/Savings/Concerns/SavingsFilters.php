<?php
namespace App\Http\Controllers\Savings\Concerns;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

trait SavingsFilters
{
    private function filters(Request $request, bool $dates = false): array
    {
        $rules = [
            'search' => ['nullable','string','max:120'], 'status' => ['nullable','string','max:40'],
            'branch_id' => ['nullable','integer','min:1'], 'per_page' => ['nullable','integer', Rule::in([10,20,50,100])],
        ];
        if ($dates) $rules += ['date_from' => ['nullable','date_format:Y-m-d'],
            'date_to' => ['nullable','date_format:Y-m-d','after_or_equal:date_from']];
        return $request->validate($rules);
    }
    private function pageSize(array $filters): int { return (int) ($filters['per_page'] ?? 20); }
    private function dates($query, array $filters, string $column): void
    {
        if (!empty($filters['date_from'])) $query->whereDate($column, '>=', $filters['date_from']);
        if (!empty($filters['date_to'])) $query->whereDate($column, '<=', $filters['date_to']);
    }
}
