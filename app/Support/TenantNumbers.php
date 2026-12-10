<?php
namespace App\Support;
use Illuminate\Support\Str;

final class TenantNumbers
{
    // ULID-backed identifiers avoid collisions when sequence configuration is absent.
    // For regulated sequential document numbers, replace with an atomic locked sequence service.
    public static function make(string $prefix): string
    {
        return strtoupper(substr($prefix, 0, 12)).'-'.now()->format('ymd').'-'.Str::upper((string) Str::ulid());
    }
}
