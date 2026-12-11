<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Database\DataFingerprint;
use Illuminate\Console\Command;

/** Writes a read-only data fingerprint, or compares two (before/after upgrade or restore). */
final class V1Fingerprint extends Command
{
    protected $signature = 'v1:fingerprint {--output= : Write the fingerprint JSON here}
        {--compare=* : Two fingerprint files to compare: --compare=before.json --compare=after.json}
        {--allow=* : Allowed column definition change, e.g. "report_exports.tenant_id=bigint(20) unsigned NULL"}';
    protected $description = 'Fingerprint row counts, ids, row content, decimal totals and column types (or compare two)';

    public function handle(DataFingerprint $fp): int
    {
        $files = $this->option('compare');
        if ($files) {
            if (count($files) !== 2) {
                $this->error('Give exactly two files to compare.');
                return self::FAILURE;
            }
            [$b, $a] = array_map(fn ($f) => json_decode((string) file_get_contents($f), true, 512, JSON_THROW_ON_ERROR), $files);
            $allowed = [];
            foreach ($this->option('allow') as $rule) {
                [$k, $v] = explode('=', $rule, 2);
                $allowed[$k] = $v;
            }
            $diff = DataFingerprint::compare($b, $a, $allowed);
            foreach ($diff as $d) {
                $this->warn($d);
            }
            $rows = array_sum(array_column($b, 'rows'));
            $this->line(count($b) . " tables, {$rows} rows compared; " . count($diff) . ' differences.');
            return $diff === [] ? self::SUCCESS : self::FAILURE;
        }
        $path = $this->option('output') ?: storage_path('app/private/v1-upgrade/fingerprint-' . now()->format('Ymd-His') . '.json');
        @mkdir(dirname($path), 0770, true);
        file_put_contents($path, json_encode($fp->take(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        $this->info("Fingerprint: {$path}");
        return self::SUCCESS;
    }
}
