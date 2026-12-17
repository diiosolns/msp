<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The fixed choices offered by form selects, so people pick a value the system recognises instead of typing a code.
 * Each list maps the stored value to a human label. Forms render these lists and controllers validate against the
 * same keys (see {@see self::rule()}), so a value outside the list is refused on the server too.
 *
 * Values saved before a list existed stay valid on edit: {@see self::withCurrent()} adds a stored value that is not
 * in the list as "(old value: …)" so saving the form never changes it silently.
 *
 * Integration providers, relationships and group roles are configurable: config/form_options.php holds the
 * defaults and a Platform > System Settings entry (options.<list>) replaces them.
 */
final class FormOptions
{
    /** Option value of the "Other" entry that reveals a free-text box named "<field>_other". */
    public const OTHER = '__other__';

    /**
     * GL mapping source events: every event the posting engine (DomainJournalService and its callers) resolves.
     *
     * @return array<string,array<string,string>> group => [event => label]
     */
    public static function glSourceEventGroups(): array
    {
        return [
            'Loans' => [
                'loan.disbursement' => 'Loan disbursed (principal paid out)',
                'loan.disbursement.fees' => 'Upfront fees withheld at disbursement',
                'loan.repayment' => 'Loan repayment: principal',
                'loan.repayment.interest' => 'Loan repayment: interest',
                'loan.repayment.fees' => 'Loan repayment: fees',
                'loan.repayment.penalty' => 'Loan repayment: penalty',
                'loan.write_off' => 'Loan written off',
                'loan.recovery' => 'Recovery on a written-off loan',
            ],
            'Savings' => [
                'savings.deposit' => 'Savings deposit',
                'savings.withdrawal' => 'Savings withdrawal (payout)',
                'savings.withdrawal.fee' => 'Savings withdrawal fee',
                'savings.interest' => 'Savings interest credited',
            ],
            'Payments and banking' => [
                'payment.refund' => 'Customer refund paid',
                'payment.provider_fee' => 'Mobile money or card provider fees',
                'bank.fee' => 'Bank charges (from bank reconciliation)',
                'bank.interest' => 'Bank interest received (from bank reconciliation)',
            ],
            'Expenses' => [
                'expense.payment' => 'Expense paid',
            ],
            'Opening balances' => [
                'legacy.opening.loan' => 'Opening balance: loans brought from the old system',
                'legacy.opening.savings' => 'Opening balance: savings brought from the old system',
            ],
        ];
    }

    /** @return array<string,string> event => label */
    public static function glSourceEvents(): array
    {
        return array_merge(...array_values(self::glSourceEventGroups()));
    }

    /** Usual debit and credit for each event, shown under the Source event select (config/settlement.php). */
    public static function glSourceEventHints(): array
    {
        return [
            'loan.disbursement' => 'Usually: debit Loan portfolio, credit Payment channel.',
            'loan.disbursement.fees' => 'Usually: debit Loan portfolio, credit Fee income.',
            'loan.repayment' => 'Usually: debit Payment channel, credit Loan portfolio.',
            'loan.repayment.interest' => 'Usually: debit Payment channel, credit Interest income.',
            'loan.repayment.fees' => 'Usually: debit Payment channel, credit Fee income.',
            'loan.repayment.penalty' => 'Usually: debit Payment channel, credit Penalty income.',
            'loan.write_off' => 'Usually: debit Loan-loss expense or allowance, credit Loan portfolio.',
            'loan.recovery' => 'Usually: debit Payment channel, credit Recoveries income.',
            'savings.deposit' => 'Usually: debit Payment channel, credit Savings deposits.',
            'savings.withdrawal' => 'Usually: debit Savings deposits, credit Payment channel.',
            'savings.withdrawal.fee' => 'Usually: debit Savings deposits, credit Fee income.',
            'savings.interest' => 'Usually: debit Interest expense, credit Savings deposits.',
            'payment.refund' => 'Usually: debit the income or liability refunded, credit Payment channel.',
            'payment.provider_fee' => 'Usually: debit Provider fee expense, credit Provider clearing account.',
            'bank.fee' => 'Usually: debit Bank charges expense, credit Bank account.',
            'bank.interest' => 'Usually: debit Bank account, credit Interest income.',
            'expense.payment' => 'Usually: debit Expense category account, credit Payment channel.',
            'legacy.opening.loan' => 'Usually: debit Loan portfolio, credit Opening balance equity.',
            'legacy.opening.savings' => 'Usually: debit Opening balance equity, credit Savings deposits.',
        ];
    }

    /** Product types the posting engine sends with a journal. Blank = a general rule for all products. */
    public static function glProductTypes(): array
    {
        return ['loan' => 'Loan products', 'savings' => 'Savings products'];
    }

    /** Where a GL mapping side takes its account from (configuration JSON {"debit":"channel"} etc.). */
    public static function glAccountSources(string $side): array
    {
        $options = [
            'mapped' => "The {$side} account chosen above",
            'channel' => "The payment channel's account (cashbox, bank account or provider clearing account)",
        ];
        if ($side === 'debit') {
            $options['expense_category'] = "The expense category's GL account";
        }
        return $options;
    }

    public static function savingsProductTypes(): array
    {
        return [
            'voluntary' => 'Voluntary Savings',
            'mandatory' => 'Mandatory Savings',
            'fixed_deposit' => 'Fixed Deposit',
            'recurring' => 'Recurring Savings',
            'goal_based' => 'Goal-Based Savings',
            'group' => 'Group Savings',
        ];
    }

    /** Canonical values of {@see \App\Services\Savings\SavingsTerms}. */
    public static function savingsInterestCalculations(): array
    {
        return ['daily_balance' => 'Daily closing balance (annual rate ÷ 365)', 'none' => 'No interest'];
    }

    public static function savingsPostingFrequencies(): array
    {
        return ['monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'semi_annually' => 'Every 6 months', 'annually' => 'Yearly'];
    }

    /** One document-type list for KYC requirements, client documents and loan application documents. */
    public static function documentTypes(): array
    {
        return [
            'national_id' => 'National ID (NIDA)',
            'passport' => 'Passport',
            'driving_licence' => 'Driving licence',
            'voter_id' => 'Voter ID',
            'birth_certificate' => 'Birth certificate',
            'business_registration' => 'Business registration certificate',
            'tin_certificate' => 'TIN certificate',
            'proof_of_address' => 'Proof of address (utility bill or local government letter)',
            'payslip' => 'Payslip',
            'bank_statement' => 'Bank statement',
            'business_licence' => 'Business licence',
            'title_deed' => 'Title deed or land certificate',
            'vehicle_registration' => 'Vehicle registration card',
            'other' => 'Other',
        ];
    }

    /**
     * Client and loan document choices: the institution's configured KYC types first (stored exactly as configured,
     * so KYC matching is unchanged), then the rest of the shared list.
     *
     * @param list<string> $configured
     * @return array<string,array<string,string>>
     */
    public static function clientDocumentTypes(array $configured): array
    {
        $required = [];
        $keys = [];
        foreach ($configured as $type) {
            $required[(string) $type] = self::documentTypeLabel($type);
            $keys[] = \App\Services\Clients\KycRequirements::normalise($type);
        }
        $others = array_filter(self::documentTypes(), fn ($label, $key) => !in_array($key, $keys, true), ARRAY_FILTER_USE_BOTH);
        return array_filter(['Required by your institution' => $required, 'Other document types' => $others]);
    }

    /** Flat values accepted for a client or loan document type. */
    public static function clientDocumentTypeValues(int $tenantId): array
    {
        $groups = self::clientDocumentTypes(\App\Services\Clients\KycRequirements::configuredTypes($tenantId));
        return array_merge(...array_values($groups ?: [[]]));
    }

    /** Human label for a stored document type, matching loosely ("National ID" = "national_id"). */
    public static function documentTypeLabel(?string $type): string
    {
        $key = \App\Services\Clients\KycRequirements::normalise($type);
        return self::documentTypes()[$key] ?? (string) $type;
    }

    /** Stored as the label itself, as before (the collateral list filter matches exact text). */
    public static function collateralTypes(): array
    {
        $types = ['Land', 'Building', 'Vehicle', 'Machinery', 'Equipment', 'Inventory', 'Fixed Deposit', 'Other'];
        return array_combine($types, $types);
    }

    /** Transaction types the approval-limit resolver actually checks (LoanApprovalService::TRANSACTION_TYPE). */
    public static function approvalTransactionTypes(): array
    {
        return ['loan_approval' => 'Loan approval'];
    }

    public static function integrationTypes(): array
    {
        return [
            'mobile_money' => 'Mobile money',
            'card' => 'Card payments',
            'bank' => 'Bank',
            'sms' => 'SMS gateway',
            'email' => 'Email',
            'identity' => 'Identity verification',
            'credit_bureau' => 'Credit bureau',
            'custom' => 'Custom API',
        ];
    }

    /** Configurable. Stored keys are code-like (letters, digits, . _ -); a list of plain labels gets slug keys. */
    public static function integrationProviders(): array
    {
        $out = [];
        foreach (self::configurable('integration_providers') as $key => $label) {
            $key = preg_match('/^[a-zA-Z0-9._-]+$/', (string) $key) ? (string) $key : \Illuminate\Support\Str::slug((string) $key, '_');
            if ($key !== '') {
                $out[$key] = $label;
            }
        }
        return $out;
    }

    /** Languages the application ships (LocaleController). */
    public static function locales(): array
    {
        return ['en' => 'English', 'sw' => 'Swahili'];
    }

    public static function numberSequenceEntities(): array
    {
        return [
            'client' => 'Client',
            'client_group' => 'Client group',
            'loan_application' => 'Loan application',
            'loan' => 'Loan',
            'savings_account' => 'Savings account',
            'journal_entry' => 'Journal entry',
            'expense' => 'Expense',
            'payment' => 'Payment',
            'savings_transaction' => 'Savings transaction',
            'loan_repayment' => 'Loan repayment receipt',
            'loan_disbursement' => 'Loan disbursement',
            'payment_refund' => 'Payment refund',
            'savings_product' => 'Savings product',
            'loan_product' => 'Loan product',
            'branch' => 'Branch',
            'cashbox' => 'Cashbox',
            'vendor' => 'Vendor',
            'expense_category' => 'Expense category',
            'payment_method' => 'Payment method',
        ];
    }

    /** Business events an outgoing webhook can subscribe to (the audit actions the system records). */
    public static function webhookEvents(): array
    {
        return [
            'clientprofile.created' => 'Client registered',
            'clientprofile.updated' => 'Client updated',
            'loan.application.submitted' => 'Loan application submitted',
            'loan.disbursement.completed' => 'Loan disbursed',
            'loan.repayment.posted' => 'Loan repayment posted',
            'loan.repayment.reversed' => 'Loan repayment reversed',
            'loan.reschedule.effective' => 'Loan rescheduled',
            'loan.account.closed' => 'Loan closed',
            'savings.account.opened' => 'Savings account opened',
            'savings.transaction.posted' => 'Savings transaction posted',
            'savings.transaction.reversed' => 'Savings transaction reversed',
            'savings.account.closed' => 'Savings account closed',
            'settlement.completed' => 'Payment settlement completed',
        ];
    }

    public static function apiAbilities(): array
    {
        return [
            'clients:read' => 'Clients: read',
            'clients:write' => 'Clients: write',
            'loans:read' => 'Loans: read',
            'loans:write' => 'Loans: write',
            'savings:read' => 'Savings: read',
            'savings:write' => 'Savings: write',
            'payments:read' => 'Payments: read',
        ];
    }

    public static function relationships(): array
    {
        return self::configurable('relationships');
    }

    public static function groupRoles(): array
    {
        return self::configurable('group_roles');
    }

    /** Standard nationalities (demonyms), stored as shown. */
    public static function nationalities(): array
    {
        $list = ['Tanzanian', 'Kenyan', 'Ugandan', 'Rwandan', 'Burundian', 'Congolese (DRC)', 'South Sudanese', 'Ethiopian',
            'Malawian', 'Mozambican', 'Zambian', 'Zimbabwean', 'Somali', 'Comorian', 'Afghan', 'Albanian', 'Algerian',
            'American', 'Andorran', 'Angolan', 'Antiguan and Barbudan', 'Argentine', 'Armenian', 'Australian', 'Austrian',
            'Azerbaijani', 'Bahamian', 'Bahraini', 'Bangladeshi', 'Barbadian', 'Belarusian', 'Belgian', 'Belizean',
            'Beninese', 'Bhutanese', 'Bolivian', 'Bosnian and Herzegovinian', 'Botswanan', 'Brazilian', 'British',
            'Bruneian', 'Bulgarian', 'Burkinabe', 'Cambodian', 'Cameroonian', 'Canadian', 'Cape Verdean',
            'Central African', 'Chadian', 'Chilean', 'Chinese', 'Colombian', 'Congolese (Republic)', 'Costa Rican',
            'Croatian', 'Cuban', 'Cypriot', 'Czech', 'Danish', 'Djiboutian', 'Dominican', 'Dutch', 'East Timorese',
            'Ecuadorian', 'Egyptian', 'Emirati', 'Equatorial Guinean', 'Eritrean', 'Estonian', 'Eswatini', 'Fijian',
            'Filipino', 'Finnish', 'French', 'Gabonese', 'Gambian', 'Georgian', 'German', 'Ghanaian', 'Greek',
            'Grenadian', 'Guatemalan', 'Guinean', 'Guinea-Bissauan', 'Guyanese', 'Haitian', 'Honduran', 'Hungarian',
            'Icelandic', 'Indian', 'Indonesian', 'Iranian', 'Iraqi', 'Irish', 'Israeli', 'Italian', 'Ivorian',
            'Jamaican', 'Japanese', 'Jordanian', 'Kazakh', 'Kiribati', 'Kuwaiti', 'Kyrgyz', 'Lao', 'Latvian', 'Lebanese',
            'Liberian', 'Libyan', 'Liechtensteiner', 'Lithuanian', 'Luxembourgish', 'Malagasy', 'Malaysian', 'Maldivian',
            'Malian', 'Maltese', 'Marshallese', 'Mauritanian', 'Mauritian', 'Mexican', 'Micronesian', 'Moldovan',
            'Monegasque', 'Mongolian', 'Montenegrin', 'Moroccan', 'Myanmar', 'Namibian', 'Nauruan', 'Nepalese',
            'New Zealander', 'Nicaraguan', 'Nigerien', 'Nigerian', 'North Korean', 'North Macedonian', 'Norwegian',
            'Omani', 'Pakistani', 'Palauan', 'Palestinian', 'Panamanian', 'Papua New Guinean', 'Paraguayan', 'Peruvian',
            'Polish', 'Portuguese', 'Qatari', 'Romanian', 'Russian', 'Saint Lucian', 'Salvadoran', 'Samoan',
            'San Marinese', 'Sao Tomean', 'Saudi', 'Senegalese', 'Serbian', 'Seychellois', 'Sierra Leonean',
            'Singaporean', 'Slovak', 'Slovenian', 'Solomon Islander', 'South African', 'South Korean', 'Spanish',
            'Sri Lankan', 'Sudanese', 'Surinamese', 'Swedish', 'Swiss', 'Syrian', 'Taiwanese', 'Tajik', 'Thai',
            'Togolese', 'Tongan', 'Trinidadian and Tobagonian', 'Tunisian', 'Turkish', 'Turkmen', 'Tuvaluan',
            'Ukrainian', 'Uruguayan', 'Uzbek', 'Vanuatuan', 'Venezuelan', 'Vietnamese', 'Yemeni'];
        return array_combine($list, $list);
    }

    /** The 31 administrative regions of Tanzania, stored as shown. */
    public static function tanzaniaRegions(): array
    {
        $list = ['Arusha', 'Dar es Salaam', 'Dodoma', 'Geita', 'Iringa', 'Kagera', 'Katavi', 'Kigoma', 'Kilimanjaro',
            'Lindi', 'Manyara', 'Mara', 'Mbeya', 'Morogoro', 'Mtwara', 'Mwanza', 'Njombe', 'Pemba North', 'Pemba South',
            'Pwani', 'Rukwa', 'Ruvuma', 'Shinyanga', 'Simiyu', 'Singida', 'Songwe', 'Tabora', 'Tanga',
            'Unguja North', 'Unguja South', 'Mjini Magharibi'];
        return array_combine($list, $list);
    }

    /** Movement types recorded on cash and bank movements (SettlementService). */
    public static function movementTypes(): array
    {
        return ['receipt' => 'Receipt (money in)', 'payment' => 'Payment (money out)'];
    }

    /**
     * Active platform currencies as code => "CODE — Name". Falls back to every platform currency, then to the
     * built-in list, so a form never dead-ends on empty reference data.
     */
    public static function currencies(): array
    {
        $rows = collect();
        if (Schema::hasTable('sys_currencies')) {
            $rows = DB::table('sys_currencies')->where('active', true)->orderBy('code')->get(['code', 'name']);
            if ($rows->isEmpty()) {
                $rows = DB::table('sys_currencies')->orderBy('code')->get(['code', 'name']);
            }
        }
        $list = $rows->isNotEmpty()
            ? $rows->mapWithKeys(fn ($r) => [strtoupper((string) $r->code) => (string) $r->name])->all()
            : InstitutionOptions::currencies();
        $out = [];
        foreach ($list as $code => $name) {
            $out[$code] = $code . ' — ' . $name;
        }
        return $out;
    }

    /**
     * Currency select options plus the institution's base currency and the record's stored currency, so a value
     * the institution already uses never disappears from the list.
     */
    public static function currencyOptions(mixed $current = null, ?int $tenantId = null): array
    {
        $options = self::currencies();
        $extra = [];
        if ($tenantId) {
            $extra[] = DB::table('tenant_institutions')->where('id', $tenantId)->value('currency_code');
        }
        $extra[] = $current;
        foreach ($extra as $code) {
            $code = strtoupper(trim((string) $code));
            if ($code !== '' && !array_key_exists($code, $options)) {
                $options[$code] = $code;
            }
        }
        return $options;
    }

    /** Server rule for a currency select: one of {@see self::currencyOptions()} (case-insensitive). */
    public static function currencyRule(mixed $current = null, ?int $tenantId = null): \Closure
    {
        $allowed = array_map('strval', array_keys(self::currencyOptions($current, $tenantId)));
        return function (string $attribute, mixed $value, \Closure $fail) use ($allowed): void {
            if (!in_array(strtoupper(trim((string) $value)), $allowed, true)) {
                $fail('Choose a currency from the list.');
            }
        };
    }

    /**
     * Active institution users who hold $permission in the given scope, as id => "Name (email)".
     * Pass $branchId = null with $institutionWide = true for records that are not tied to a branch.
     */
    public static function usersWithPermission(int $tenantId, string $permission, ?int $branchId = null, bool $institutionWide = false, mixed $current = null): array
    {
        $resolver = app(\App\Services\Access\PermissionResolver::class);
        $users = DB::table('tenant_users as tu')->join('sys_users as u', 'u.id', '=', 'tu.user_id')
            ->where('tu.tenant_id', $tenantId)->where('tu.status', 'active')->where('u.status', 'active')
            ->orderBy('u.name')->get(['u.id', 'u.name', 'u.email']);
        $out = [];
        foreach ($users as $user) {
            $ok = $institutionWide
                ? $resolver->allowsInstitutionWide($tenantId, (int) $user->id, $permission)
                : $resolver->allows($tenantId, (int) $user->id, $permission, $branchId);
            if ($ok) {
                $out[(string) $user->id] = $user->name.($user->email ? ' ('.$user->email.')' : '');
            }
        }
        if ($current !== null && $current !== '' && !isset($out[(string) $current])) {
            $name = DB::table('sys_users')->where('id', $current)->value('name');
            $out[(string) $current] = ($name ?: 'User #'.$current).' (no longer eligible)';
        }
        return $out;
    }

    /** Providers present in $table for the institution, labelled with the configured provider names when known. */
    public static function presentProviders(string $table, int $tenantId, string $column = 'provider'): array
    {
        $labels = self::integrationProviders();
        return DB::table($table)->where('tenant_id', $tenantId)->whereNotNull($column)->where($column, '!=', '')
            ->distinct()->orderBy($column)->limit(200)->pluck($column)
            ->mapWithKeys(fn ($v) => [(string) $v => $labels[(string) $v] ?? $labels[strtolower((string) $v)] ?? (string) $v])->all();
    }

    /** Loans in the given branches as id => "LN-0001 · Client name", for filter pickers. */
    public static function loanOptions(int $tenantId, array $branchIds, int $limit = 1000): array
    {
        return DB::table('loan_accounts as l')->leftJoin('client_profiles as c', 'c.id', '=', 'l.client_id')
            ->where('l.tenant_id', $tenantId)->whereIn('l.branch_id', $branchIds)
            ->orderByDesc('l.id')->limit($limit)
            ->get(['l.id', 'l.loan_number', 'c.first_name', 'c.last_name', 'c.business_name'])
            ->mapWithKeys(function ($r) {
                $client = trim(($r->first_name ?? '').' '.($r->last_name ?? '')) ?: (string) ($r->business_name ?? '');
                return [(string) $r->id => ($r->loan_number ?: 'Loan #'.$r->id).($client !== '' ? ' · '.$client : '')];
            })->all();
    }

    public static function timezones(): array
    {
        return InstitutionOptions::timezones();
    }

    /**
     * Adds a stored value missing from the list as "(old value: …)", so editing a record never changes it silently.
     *
     * @param array<string,string> $options
     * @return array<string,string>
     */
    public static function withCurrent(array $options, mixed $current): array
    {
        $current = $current === null ? '' : (string) $current;
        if ($current !== '' && $current !== self::OTHER && !array_key_exists($current, $options)) {
            $options[$current] = "(old value: {$current})";
        }
        return $options;
    }

    /** Validation rule: one of the list's values, or the record's current stored value. */
    public static function rule(array $options, mixed $current = null): \Illuminate\Validation\Rules\In
    {
        return \Illuminate\Validation\Rule::in(array_map('strval', array_keys(self::withCurrent($options, $current))));
    }

    /** Rewrites a submitted value to the list's own spelling when it matches a value or label ignoring case and punctuation. */
    public static function canonical(Request $request, string $field, array $options): void
    {
        $value = $request->input($field);
        if (!is_string($value) || $value === '' || array_key_exists($value, $options)) {
            return;
        }
        $needle = mb_strtolower(trim($value));
        $loose = \App\Services\Clients\KycRequirements::normalise($value);
        foreach ($options as $key => $label) {
            if (mb_strtolower((string) $key) === $needle || mb_strtolower((string) $label) === $needle
                || ($loose !== '' && \App\Services\Clients\KycRequirements::normalise((string) $key) === $loose)) {
                $request->merge([$field => (string) $key]);
                return;
            }
        }
    }

    /**
     * When a select offering "Other" was submitted with that choice, replaces it with the typed "<field>_other"
     * text (trimmed) so the usual validation and storage see the real value. Nested names use dot notation.
     */
    public static function resolveOther(Request $request, string ...$fields): void
    {
        $data = $request->all();
        $changed = false;
        foreach ($fields as $field) {
            if (data_get($data, $field) === self::OTHER) {
                data_set($data, $field, trim((string) data_get($data, $field . '_other', '')) ?: null);
                $changed = true;
            }
        }
        if ($changed) {
            $request->merge($data);
        }
    }

    /** {@see self::resolveOther()} for one field of every row of an array input, e.g. next_of_kin.*.relationship. */
    public static function resolveOtherRows(Request $request, string $array, string $field): void
    {
        $rows = $request->input($array);
        if (!is_array($rows)) {
            return;
        }
        $fields = [];
        foreach (array_keys($rows) as $index) {
            $fields[] = "{$array}.{$index}.{$field}";
        }
        self::resolveOther($request, ...$fields);
    }

    /**
     * Configurable list: the platform setting options.<name> when set and valid, otherwise config defaults.
     *
     * @return array<string,string>
     */
    public static function configurable(string $name): array
    {
        $default = self::normaliseList((array) config("form_options.{$name}", []));
        try {
            if (!Schema::hasTable('sys_settings')) {
                return $default;
            }
            $row = DB::table('sys_settings')->where('key', "options.{$name}")->where('is_secret', false)->value('value');
        } catch (\Throwable) {
            return $default;
        }
        $decoded = is_string($row) ? json_decode($row, true) : null;
        $custom = is_array($decoded) ? self::normaliseList($decoded) : [];
        return $custom !== [] ? $custom : $default;
    }

    /** A list of labels becomes label => label; an object keeps value => label. Blank entries are dropped. */
    private static function normaliseList(array $list): array
    {
        $out = [];
        foreach ($list as $key => $label) {
            if (!is_scalar($label) || trim((string) $label) === '') {
                continue;
            }
            $label = trim((string) $label);
            $value = is_int($key) ? $label : trim((string) $key);
            if ($value !== '' && $value !== self::OTHER) {
                $out[$value] = $label;
            }
        }
        return $out;
    }
}
