<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Accounting\LegacyOpeningService;
use App\Support\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Decision D-44 (with D-7, D-33): bring pre-V1 journals and balances into V1 through reviewed journals.
 *
 *   php artisan v1:legacy-ledger [--tenant=1] [--json=path]                 inventory only (default, changes nothing)
 *   php artisan v1:legacy-ledger --tenant=1 --prepare --maker=a@b.tz --date=2026-12-31 --reference="Board minute 12/2026"
 *       [--loan=ID ...] [--savings=ID ...]                                    draft opening journals (all candidates, or the ids)
 *
 * Nothing is posted and no pre-V1 row is changed: --prepare drafts one opening journal per account as the named maker,
 * who must be an active member holding accounting.journals.create. Another user reviews, approves and posts each
 * journal in Accounting > Journals. See docs/V1_OPERATIONS.md §8.8.
 */
final class V1LegacyLedger extends Command
{
    protected $signature = 'v1:legacy-ledger {--tenant= : Institution id} {--prepare : Draft opening journals}
        {--maker= : Email of the institution user drafting the journals} {--date= : Posting date (Y-m-d) of the opening journals}
        {--reference= : Approval reference written into each journal description} {--loan=* : Only these loan account ids}
        {--savings=* : Only these savings account ids} {--json= : Also write the inventory as JSON}';

    protected $description = 'List pre-V1 journals and unbacked balances, and draft reviewed opening journals for them (D-44)';

    public function handle(LegacyOpeningService $service): int
    {
        $tenantOption = $this->option('tenant');
        $tenants = DB::table('tenant_institutions')->when($tenantOption, fn ($q, $t) => $q->where('id', (int) $t))->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id);
        if ($tenantOption && $tenants->isEmpty()) {
            $this->error("No institution {$tenantOption}.");
            return self::FAILURE;
        }
        if ($this->option('prepare')) {
            return $tenantOption ? $this->prepare($service, (int) $tenantOption) : $this->refuse('--prepare needs --tenant.');
        }
        $reports = [];
        foreach ($tenants as $tenant) {
            $report = $service->report($tenant);
            if (!$report['legacy_journals'] && !$report['loans'] && !$report['savings']) {
                continue;
            }
            $reports[] = $report;
            $this->print($report);
        }
        if ($reports === []) {
            $this->info('No pre-V1 journals or unbacked balances.');
        }
        if ($path = $this->option('json')) {
            file_put_contents((string) $path, json_encode($reports, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }
        $this->line('Nothing was changed. Opening journals are drafted only with --prepare, and posted only by a reviewer in Accounting.');
        return self::SUCCESS;
    }

    private function refuse(string $message): int
    {
        $this->error($message);
        return self::FAILURE;
    }

    private function print(array $r): void
    {
        $this->newLine();
        $this->info("Institution {$r['tenant']}");
        $this->table(['GL mapping', 'Account id'], collect($r['mappings'])->map(fn ($v, $k) => [$k, $v ?? 'not configured'])->values()->all());
        if ($r['legacy_journals']) {
            $this->table(['Pre-V1 journal', 'Number', 'Status', 'Date', 'Total', 'Lines', 'Note'],
                array_map(fn ($j) => [$j['id'], $j['number'], $j['status'], $j['date'], $j['currency'] . ' ' . $j['total'], $j['lines'], $j['note']], $r['legacy_journals']));
            $this->line('Pre-V1 journals are kept as found and are in no V1 total; they are never posted or edited.');
        }
        $opening = fn ($o) => $o ? "#{$o['id']} {$o['status']}" : '—';
        if ($r['loans']) {
            $this->table(['Loan', 'Number', 'Branch', 'Currency', 'Principal outstanding', 'GL now', 'Interest outstanding (not booked)', 'Opening journal'],
                array_map(fn ($l) => [$l['account_id'], $l['number'], $l['branch_id'], $l['currency'], $l['amount'], $l['gl'] ?? '—', $l['interest_outstanding'], $opening($l['opening_journal'])], $r['loans']));
        }
        if ($r['savings']) {
            $this->table(['Savings', 'Number', 'Branch', 'Currency', 'Stored balance', 'V1 ledger', 'Pre-V1 rows', 'Opening journal'],
                array_map(fn ($s) => [$s['account_id'], $s['number'], $s['branch_id'], $s['currency'], $s['amount'], $s['v1_ledger'], $s['pre_v1_rows'], $opening($s['opening_journal'])], $r['savings']));
        }
    }

    private function prepare(LegacyOpeningService $service, int $tenant): int
    {
        $date = (string) $this->option('date');
        $reference = trim((string) $this->option('reference'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $this->refuse('--date (Y-m-d) is required: the posting date of the opening journals, in an open fiscal period.');
        }
        if (mb_strlen($reference) < 5) {
            return $this->refuse('--reference is required: the approval behind these balances (e.g. a board minute or audit sign-off).');
        }
        $maker = User::query()->where('email', (string) $this->option('maker'))->first();
        if (!$maker) {
            return $this->refuse('--maker must be the email of an existing institution user.');
        }
        app(TenantContext::class)->set($tenant);
        Auth::guard('web')->setUser($maker);

        $report = $service->report($tenant);
        $loanIds = array_map('intval', (array) $this->option('loan'));
        $savingsIds = array_map('intval', (array) $this->option('savings'));
        $only = $loanIds !== [] || $savingsIds !== [];
        $work = [];
        foreach ($report['loans'] as $l) {
            if (!$only || in_array($l['account_id'], $loanIds, true)) $work[] = ['loan', $l];
        }
        foreach ($report['savings'] as $s) {
            if (!$only || in_array($s['account_id'], $savingsIds, true)) $work[] = ['savings', $s];
        }
        if ($work === []) {
            $this->info('No matching pre-V1 balance to bring in.');
            return self::SUCCESS;
        }
        $failed = 0;
        $rows = [];
        foreach ($work as [$kind, $row]) {
            try {
                $id = $service->prepare($kind, $row['account_id'], $date, $reference);
                $status = (string) DB::table('acc_journal_entries')->where('id', $id)->value('status');
                $rows[] = [$kind, $row['number'], $row['currency'] . ' ' . $row['amount'], "#{$id}", $status];
            } catch (ValidationException $e) {
                $failed++;
                $rows[] = [$kind, $row['number'], $row['currency'] . ' ' . $row['amount'], '—', implode(' ', collect($e->errors())->flatten()->all())];
            } catch (HttpException $e) {
                $failed++;
                $rows[] = [$kind, $row['number'], $row['currency'] . ' ' . $row['amount'], '—', $e->getMessage() ?: 'refused (' . $e->getStatusCode() . ')'];
            }
        }
        $this->table(['Kind', 'Account', 'Amount', 'Journal', 'Status / reason'], $rows);
        $this->line('Drafts only: submit each journal for review in Accounting > Journals; a different user approves and posts it.');
        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
