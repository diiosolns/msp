<?php

declare(strict_types=1);

namespace App\Support\Ui;

/**
 * Versioned URLs for the static interface assets under public/assets (no build step on the host).
 * The file's modification time is appended, so a deployed change is fetched at once and an unchanged
 * file stays cacheable.
 */
final class Asset
{
    public static function url(string $path): string
    {
        $file = public_path($path);
        $version = is_file($file) ? (string) filemtime($file) : '0';
        return asset($path) . '?v=' . $version;
    }

    /** Strings used by public/assets/msp/msp.js, translatable through the normal __() lookup. */
    public static function scriptStrings(): string
    {
        return (string) json_encode([
            'working' => __('Working…'),
            'already' => __('Already submitted. Waiting for the server.'),
            'slow' => __('Still waiting for the server. Do not submit again: the first request may still complete. If this page does not update, open the record or its register and check its status before trying another action.'),
            'check' => __('Check status'),
            'reference' => __('Reference'),
            'scroll' => __('table, scroll horizontally for more columns'),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
    }
}
