<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Phase 1: the machine-readable route matrix is complete and current.
 * Regenerate with: php tools/v1/route_inventory.php
 */
final class RouteInventoryTest extends TestCase
{
    private static ?array $fresh = null;

    private function fresh(): array
    {
        if (self::$fresh === null) {
            $tmp = tempnam(sys_get_temp_dir(), 'inv') . '.json';
            $result = Process::path(base_path())->timeout(300)->run([PHP_BINARY, 'tools/v1/route_inventory.php', $tmp]);
            $this->assertTrue($result->successful(), $result->errorOutput());
            self::$fresh = json_decode((string) file_get_contents($tmp), true, 512, JSON_THROW_ON_ERROR);
            @unlink($tmp);
        }
        return self::$fresh;
    }

    public function test_every_runtime_route_is_in_the_inventory_as_active(): void
    {
        $active = [];
        foreach ($this->fresh()['routes'] as $r) {
            if ($r['runtime_active']) {
                foreach ($r['methods'] as $m) {
                    $active[$m . ' ' . $r['uri']] = true;
                }
            }
        }
        foreach (Route::getRoutes()->getRoutes() as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $m) {
                $this->assertArrayHasKey($m . ' ' . $route->uri(), $active, "Runtime route {$m} {$route->uri()} missing from inventory");
            }
        }
    }

    public function test_inventory_records_registrations_that_disappear_at_runtime(): void
    {
        $counts = $this->fresh()['counts'];
        $this->assertGreaterThan($counts['runtime_routes'], $counts['source_registrations']);
        $this->assertSame(
            $counts['shadowed_registrations'],
            count(array_filter($this->fresh()['routes'], fn ($r) => !$r['runtime_active']))
        );
    }

    public function test_committed_matrix_matches_the_current_routes(): void
    {
        $committed = json_decode((string) file_get_contents(base_path('docs/v1/route_role_matrix.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($this->fresh()['counts'], $committed['counts'], 'docs/v1/route_role_matrix.json is stale: rerun tools/v1/route_inventory.php');
        $key = fn (array $r) => $r['seq'] . ' ' . implode('|', $r['methods']) . ' ' . $r['uri'] . ' ' . $r['action'];
        $this->assertSame(array_map($key, $this->fresh()['routes']), array_map($key, $committed['routes']));
    }
}
