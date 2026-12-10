<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class SidebarPermissionMapTest extends TestCase
{
    public function test_every_sidebar_leaf_route_has_a_permission_mapping(): void
    {
        $blade = file_get_contents(resource_path('views/partials/sidebar.blade.php'));
        preg_match_all("/['\"]route['\"]\s*=>\s*['\"]([^'\"]+)['\"]/", $blade, $matches);
        $routes = array_unique($matches[1]);
        $mapping = config('sidebar_permissions', []);
        $this->assertNotEmpty($routes);
        foreach ($routes as $route) {
            $this->assertArrayHasKey($route, $mapping, "Missing sidebar mapping: {$route}");
        }
    }

    public function test_effective_resolver_exposes_branch_aware_navigation_method(): void
    {
        $this->assertTrue(method_exists(\App\Services\Platform\TenantEffectivePermissionService::class, 'navigationAbilities'));
    }
}
