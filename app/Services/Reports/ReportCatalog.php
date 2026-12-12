<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Illuminate\Support\Facades\Schema;

/** Only whitelisted report fields may be selected, searched or exported. */
final class ReportCatalog
{
    public const DEFINITIONS = [
        'portfolio' => [
            'title' => 'Loan Portfolio', 'table' => 'loan_accounts', 'description' => 'Current loan balances and status by branch.',
            'fields' => [
                'Loan ID' => ['id'], 'Account number' => ['account_number', 'loan_number'],
                'Client ID' => ['client_id'], 'Status' => ['status'],
                // V1-D90: every money row names its currency so exports never mix unlabeled currencies.
                'Currency' => ['currency_code'],
                'Principal outstanding' => ['principal_outstanding'],
                'Disbursed amount' => ['disbursed_amount', 'principal_amount'],
                'Days past due' => ['days_past_due'], 'Created' => ['created_at'],
            ],
            'money' => ['Principal outstanding', 'Disbursed amount'],
            'date' => ['disbursed_at', 'created_at'],
            'search' => ['account_number', 'loan_number', 'status'],
        ],
        'arrears' => [
            'title' => 'Arrears & PAR', 'table' => 'loan_accounts', 'description' => 'Current overdue loans and portfolio at risk; not a historical arrears reconstruction.',
            'fields' => [
                'Loan ID' => ['id'], 'Account number' => ['account_number', 'loan_number'],
                'Client ID' => ['client_id'], 'Status' => ['status'], 'Currency' => ['currency_code'],
                'Days past due' => ['days_past_due'], 'Principal outstanding' => ['principal_outstanding'],
                'Created' => ['created_at'],
            ],
            'money' => ['Principal outstanding'], 'date' => ['created_at'],
            'search' => ['account_number', 'loan_number', 'status'],
        ],
        'savings' => [
            'title' => 'Savings & Deposits', 'table' => 'savings_accounts', 'description' => 'Current savings balances and account statuses.',
            'fields' => [
                'Account ID' => ['id'], 'Account number' => ['account_number'],
                'Client ID' => ['client_id'], 'Status' => ['status'], 'Currency' => ['currency_code'],
                'Ledger balance' => ['ledger_balance'], 'Available balance' => ['available_balance'],
                'Created' => ['created_at'],
            ],
            'money' => ['Ledger balance', 'Available balance'], 'date' => ['created_at'],
            'search' => ['account_number', 'status'],
        ],
        'accounting' => [
            'title' => 'Accounting Journal', 'table' => 'acc_journal_entries', 'description' => 'Journal register; not a trial balance or audited financial statement.',
            'fields' => [
                'Journal ID' => ['id'], 'Reference' => ['entry_number', 'journal_number', 'reference_number'],
                'Description' => ['description', 'narration'], 'Status' => ['status'],
                'Entry date' => ['entry_date', 'posted_at', 'created_at'],
                'Created' => ['created_at'],
            ],
            'money' => [], 'date' => ['entry_date', 'posted_at', 'created_at'],
            'search' => ['entry_number', 'journal_number', 'reference_number', 'description', 'narration'],
        ],
        'clients' => [
            'title' => 'Client Register', 'table' => 'client_profiles', 'description' => 'Branch-scoped client register with limited non-sensitive identifiers.',
            'fields' => [
                'Client ID' => ['id'], 'Client number' => ['client_number', 'client_code'],
                'Name' => ['full_name', 'display_name', 'name'], 'Status' => ['status'],
                'Created' => ['created_at'],
            ],
            'money' => [], 'date' => ['created_at'],
            'search' => ['client_number', 'client_code', 'full_name', 'display_name', 'name'],
        ],
        'branches' => [
            'title' => 'Branch Register', 'table' => 'branch_offices', 'description' => 'Institution branches visible to the current user.',
            'fields' => [
                'Branch ID' => ['id'], 'Branch code' => ['code', 'branch_code'],
                'Branch name' => ['name', 'branch_name'], 'Status' => ['status'],
                'Created' => ['created_at'],
            ],
            'money' => [], 'date' => ['created_at'],
            'search' => ['code', 'branch_code', 'name', 'branch_name'],
        ],
        'regulatory' => [
            'title' => 'Regulatory Monitoring Summary', 'table' => null,
            'description' => 'Internal regulatory monitoring indicators; verify official return definitions before submission.',
            'fields' => ['Indicator' => ['indicator'], 'Value' => ['value'], 'Unit' => ['unit']],
            'money' => [], 'date' => [], 'search' => [],
        ],
    ];

    public function definition(string $type): array
    {
        abort_unless(isset(self::DEFINITIONS[$type]), 404, 'Unknown report.');
        return self::DEFINITIONS[$type];
    }

    public function column(string $table, array $candidates): ?string
    {
        foreach ($candidates as $column) {
            if (Schema::hasColumn($table, $column)) return $column;
        }
        return null;
    }

    public function fields(string $type): array
    {
        $d = $this->definition($type);
        if (!$d['table']) return array_map(fn($c) => $c[0], $d['fields']);
        $mapped = [];
        foreach ($d['fields'] as $label => $candidates) {
            $mapped[$label] = $this->column($d['table'], $candidates);
        }
        return $mapped;
    }
}
