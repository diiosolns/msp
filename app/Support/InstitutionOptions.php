<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Phase 9E: the fixed choices offered by the institution forms (platform register/edit and self-registration).
 * Stored values stay the short keys / ISO codes the rest of V1 already reads (institution_type 'microfinance',
 * country 'TZ', currency 'TZS', IANA timezone).
 */
final class InstitutionOptions
{
    public const DEFAULT_COUNTRY = 'TZ';
    public const DEFAULT_CURRENCY = 'TZS';
    public const DEFAULT_TIMEZONE = 'Africa/Dar_es_Salaam';

    /** @return array<string,string> */
    public static function types(): array
    {
        return [
            'microfinance' => 'Microfinance Institution',
            'sacco' => 'SACCO',
            'lending' => 'Lending Company',
            'other' => 'Other Financial Institution',
        ];
    }

    /** @return array<string,string> ISO 3166-1 alpha-2 => name */
    public static function countries(): array
    {
        return [
            'TZ' => 'Tanzania', 'KE' => 'Kenya', 'UG' => 'Uganda', 'RW' => 'Rwanda', 'BI' => 'Burundi',
            'CD' => 'DR Congo', 'SS' => 'South Sudan', 'ET' => 'Ethiopia', 'MW' => 'Malawi', 'MZ' => 'Mozambique',
            'ZM' => 'Zambia', 'ZW' => 'Zimbabwe', 'ZA' => 'South Africa', 'NG' => 'Nigeria', 'GH' => 'Ghana',
            'US' => 'United States', 'GB' => 'United Kingdom',
        ];
    }

    /** @return array<string,string> ISO 4217 => name */
    public static function currencies(): array
    {
        return [
            'TZS' => 'Tanzanian Shilling', 'KES' => 'Kenyan Shilling', 'UGX' => 'Ugandan Shilling',
            'RWF' => 'Rwandan Franc', 'BIF' => 'Burundian Franc', 'CDF' => 'Congolese Franc',
            'SSP' => 'South Sudanese Pound', 'ETB' => 'Ethiopian Birr', 'MWK' => 'Malawian Kwacha',
            'MZN' => 'Mozambican Metical', 'ZMW' => 'Zambian Kwacha', 'ZAR' => 'South African Rand',
            'NGN' => 'Nigerian Naira', 'GHS' => 'Ghanaian Cedi', 'USD' => 'US Dollar', 'GBP' => 'Pound Sterling', 'EUR' => 'Euro',
        ];
    }

    /** @return array<string,string> IANA identifier => label */
    public static function timezones(): array
    {
        $zones = ['Africa/Dar_es_Salaam', 'Africa/Nairobi', 'Africa/Kampala', 'Africa/Kigali', 'Africa/Bujumbura',
            'Africa/Lubumbashi', 'Africa/Kinshasa', 'Africa/Juba', 'Africa/Addis_Ababa', 'Africa/Blantyre', 'Africa/Maputo',
            'Africa/Lusaka', 'Africa/Harare', 'Africa/Johannesburg', 'Africa/Lagos', 'Africa/Accra', 'UTC', 'Europe/London',
            'America/New_York'];
        $out = [];
        foreach ($zones as $zone) {
            $offset = (new \DateTimeZone($zone))->getOffset(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $sign = $offset < 0 ? '-' : '+';
            $out[$zone] = sprintf('%s (UTC%s%02d:%02d)', str_replace('_', ' ', $zone), $sign, intdiv(abs($offset), 3600), intdiv(abs($offset) % 3600, 60));
        }
        return $out;
    }

    /** Human label for a stored type; free-text types saved before Phase 9E are shown as they are. */
    public static function typeLabel(?string $type): string
    {
        return self::types()[(string) $type] ?? (string) $type;
    }

    /**
     * Options for a select, keeping a stored value that is not in the list (records created before Phase 9E)
     * so editing such an institution does not silently change it.
     *
     * @param array<string,string> $options
     * @return array<string,string>
     */
    public static function withCurrent(array $options, ?string $current): array
    {
        if ($current !== null && $current !== '' && !array_key_exists($current, $options)) {
            $options = [$current => $current . ' (current)'] + $options;
        }
        return $options;
    }
}
