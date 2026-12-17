<?php

namespace App\Services\Tenancy;

use App\Support\FormOptions;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Allocates business reference numbers (client numbers, journal numbers, ...) from the
 * institution's configured Number sequences (tenant_number_sequences).
 *
 * Lookup for an entity and year, inside one transaction with the row locked:
 *   1. the sequence configured for that exact year;
 *   2. otherwise a sequence configured with year 0, which applies to every year;
 *   3. otherwise one is created automatically for that year, so numbering never stops:
 *      - if the entity has a sequence for an earlier year, its prefix and padding are copied.
 *        When that prefix contains the earlier year (e.g. "CL-2025-") the year is swapped
 *        in and numbering restarts at 1; otherwise numbering continues where it left off,
 *        so references stay unique;
 *      - if the entity has never been configured, the default prefix (e.g. "CL-") with
 *        6-digit padding, starting at 1, is used.
 *
 * Numbers already used by a record (for example typed by hand or imported) are skipped, so
 * a generated reference never collides with an existing one.
 */
final class ReferenceNumberGenerator
{
    /** Default prefixes used when an institution has not configured a sequence. */
    public const DEFAULT_PREFIXES = [
        'client' => 'CL-',
        'client_group' => 'CG-',
        'loan_application' => 'LA-',
        'loan' => 'LN-',
        'savings_account' => 'SA-',
        'journal_entry' => 'JE-',
        'expense' => 'EX-',
        'payment' => 'PAY-',
        'savings_transaction' => 'ST-',
        'loan_repayment' => 'RCP-',
        'loan_disbursement' => 'DIS-',
        'payment_refund' => 'REF-',
        'savings_product' => 'SP-',
        'loan_product' => 'LP-',
        'branch' => 'BR-',
        'cashbox' => 'CB-',
        'vendor' => 'VN-',
        'expense_category' => 'EC-',
        'payment_method' => 'PM-',
    ];

    /** Set-up records (products, branches, ...): their default sequence is year 0, one running sequence for all years. */
    public const YEARLESS = ['savings_product', 'loan_product', 'branch', 'cashbox', 'vendor', 'expense_category', 'payment_method'];

    public const DEFAULT_PADDING = 6;

    /** Where each entity's reference is stored, so numbers already in use can be skipped. */
    private const TARGETS = [
        'client' => ['client_profiles', 'client_number'],
        'client_group' => ['client_groups', 'group_code'],
        'loan_application' => ['loan_applications', 'application_number'],
        'loan' => ['loan_accounts', 'loan_number'],
        'savings_account' => ['savings_accounts', 'account_number'],
        'journal_entry' => ['acc_journal_entries', 'journal_number'],
        'expense' => ['acc_expenses', 'expense_number'],
        'payment' => ['pay_transactions', 'transaction_number'],
        'savings_transaction' => ['savings_transactions', 'transaction_number'],
        'loan_repayment' => ['loan_repayments', 'receipt_number'],
        'loan_disbursement' => ['loan_disbursements', 'disbursement_number'],
        'payment_refund' => ['pay_refunds', 'refund_reference'],
        'savings_product' => ['savings_products', 'code'],
        'loan_product' => ['loan_products', 'code'],
        'branch' => ['branch_offices', 'code'],
        'cashbox' => ['acc_cashboxes', 'code'],
        'vendor' => ['acc_vendors', 'vendor_code'],
        'expense_category' => ['acc_expense_categories', 'code'],
        'payment_method' => ['pay_methods', 'code'],
    ];

    private const MAX_SKIPS = 10000;

    /** Reserve the next reference for $entity. Call inside the transaction that saves the record. */
    public function next(int $tenantId, string $entity, ?CarbonInterface $date = null): string
    {
        $this->assertEntity($entity);
        $year = $this->year($tenantId, $date);

        return DB::transaction(function () use ($tenantId, $entity, $year) {
            $sequence = $this->lockedSequence($tenantId, $entity, $year);
            $number = (int) $sequence->next_number;
            $skips = 0;
            do {
                if ($number < 1 || $number >= PHP_INT_MAX) {
                    throw ValidationException::withMessages(['sequence' => 'The number sequence for ' . $this->label($entity) . ' is exhausted.']);
                }
                $reference = self::format($sequence->prefix, $number, (int) $sequence->padding);
                $number++;
                if (++$skips > self::MAX_SKIPS) {
                    throw ValidationException::withMessages(['sequence' => 'Could not find an unused ' . $this->label($entity) . ' number. Review the number sequence.']);
                }
            } while ($this->inUse($tenantId, $entity, $reference));

            DB::table('tenant_number_sequences')->where('id', $sequence->id)
                ->update(['next_number' => $number, 'updated_at' => now()]);

            return $reference;
        }, 3);
    }

    /**
     * The reference the next record would most likely get, without reserving it.
     * For form hints only: another user may take it first.
     */
    public function preview(int $tenantId, string $entity, ?CarbonInterface $date = null): string
    {
        $this->assertEntity($entity);
        $year = $this->year($tenantId, $date);
        $sequence = $this->find($tenantId, $entity, $year);
        if ($sequence) {
            return self::format($sequence->prefix, (int) $sequence->next_number, (int) $sequence->padding);
        }
        $template = $this->template($tenantId, $entity, $year);

        return self::format($template['prefix'], (int) $template['next_number'], (int) $template['padding']);
    }

    /** Whether the institution has set up a sequence for $entity (any year). */
    public function configured(int $tenantId, string $entity): bool
    {
        $this->assertEntity($entity);

        return DB::table('tenant_number_sequences')->where('tenant_id', $tenantId)->where('entity_type', $entity)->exists();
    }

    /** The number to prefill a create form with: only when a sequence is set up for $entity, otherwise null. */
    public static function suggestion(string $entity): ?string
    {
        $tenantId = app(\App\Support\TenantContext::class)->id();
        if (! $tenantId) {
            return null;
        }
        $generator = app(self::class);

        return $generator->configured((int) $tenantId, $entity) ? $generator->preview((int) $tenantId, $entity) : null;
    }

    /** Default format shown when no sequence is set up, e.g. "SP-000001". */
    public static function defaultExample(string $entity): string
    {
        return self::format(self::DEFAULT_PREFIXES[$entity] ?? '', 1, self::DEFAULT_PADDING);
    }

    /**
     * A prefilled number that was submitted unchanged is a request for the next number, so it is cleared here and
     * allocated (fresh, under lock) when the record is saved: another user may have taken the previewed one.
     */
    public static function acceptSuggestion(\Illuminate\Http\Request $request, string $field): void
    {
        $suggested = (string) $request->input($field . '_suggested', '');
        if ($suggested !== '' && trim((string) $request->input($field, '')) === $suggested) {
            $request->merge([$field => null]);
        }
        $request->request->remove($field . '_suggested');
    }

    public static function format(?string $prefix, int $number, int $padding): string
    {
        return (string) $prefix . str_pad((string) $number, max(0, $padding), '0', STR_PAD_LEFT);
    }

    private function lockedSequence(int $tenantId, string $entity, int $year): object
    {
        $sequence = $this->find($tenantId, $entity, $year, true);
        if ($sequence) {
            return $sequence;
        }
        // The unique (tenant, entity, year) index makes concurrent first allocations safe:
        // the loser's insert is ignored and both then lock the same row.
        $year = in_array($entity, self::YEARLESS, true) ? 0 : $year;
        DB::table('tenant_number_sequences')->insertOrIgnore($this->template($tenantId, $entity, $year) + [
            'tenant_id' => $tenantId, 'entity_type' => $entity, 'year' => $year,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('tenant_number_sequences')->where('tenant_id', $tenantId)
            ->where('entity_type', $entity)->where('year', $year)->lockForUpdate()->first();
    }

    private function find(int $tenantId, string $entity, int $year, bool $lock = false): ?object
    {
        foreach ([$year, 0] as $candidate) {
            $query = DB::table('tenant_number_sequences')->where('tenant_id', $tenantId)
                ->where('entity_type', $entity)->where('year', $candidate);
            if ($lock) {
                $query->lockForUpdate();
            }
            if ($row = $query->first()) {
                return $row;
            }
        }

        return null;
    }

    /** Settings for an automatically created sequence (see the class comment). */
    private function template(int $tenantId, string $entity, int $year): array
    {
        if ($year === 0 || in_array($entity, self::YEARLESS, true)) {
            return ['prefix' => self::DEFAULT_PREFIXES[$entity], 'next_number' => 1, 'padding' => self::DEFAULT_PADDING];
        }
        $previous = DB::table('tenant_number_sequences')->where('tenant_id', $tenantId)
            ->where('entity_type', $entity)->where('year', '>', 0)->where('year', '<', $year)
            ->orderByDesc('year')->first();
        if (! $previous) {
            return ['prefix' => self::DEFAULT_PREFIXES[$entity], 'next_number' => 1, 'padding' => self::DEFAULT_PADDING];
        }
        $prefix = (string) $previous->prefix;
        $oldYear = (string) $previous->year;
        if ($prefix !== '' && str_contains($prefix, $oldYear)) {
            return ['prefix' => str_replace($oldYear, (string) $year, $prefix), 'next_number' => 1, 'padding' => (int) $previous->padding];
        }

        return ['prefix' => $previous->prefix, 'next_number' => (int) $previous->next_number, 'padding' => (int) $previous->padding];
    }

    private function inUse(int $tenantId, string $entity, string $reference): bool
    {
        [$table, $column] = self::TARGETS[$entity];

        return DB::table($table)->where('tenant_id', $tenantId)->where($column, $reference)->exists();
    }

    private function year(int $tenantId, ?CarbonInterface $date): int
    {
        if ($date) {
            return (int) $date->year;
        }
        $timezone = DB::table('tenant_institutions')->where('id', $tenantId)->value('timezone');
        try {
            return (int) Carbon::now($timezone ?: config('app.timezone'))->year;
        } catch (\Throwable) {
            return (int) Carbon::now()->year;
        }
    }

    private function assertEntity(string $entity): void
    {
        if (! isset(self::TARGETS[$entity])) {
            throw new \InvalidArgumentException("Unknown number sequence entity [{$entity}].");
        }
    }

    private function label(string $entity): string
    {
        return strtolower(FormOptions::numberSequenceEntities()[$entity] ?? $entity);
    }
}
