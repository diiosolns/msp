<?php
namespace Tests\Feature;
use Tests\TestCase;
class TenantIsolationTest extends TestCase {
    public function test_cross_tenant_access_must_be_forbidden(): void {
        $this->markTestIncomplete('Create two tenants/users/records from the development seeder and assert HTTP 403 for cross-tenant access.');
    }
}
