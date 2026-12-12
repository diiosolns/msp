<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Http\Controllers\Loans\LoanRepaymentEntryController;
use App\Models\System\SysUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Release defects pinned in Phase 1 (docs/V1_WORKFLOW_MATRIX.md §7) and fixed in Phase 3.
 * Each test now asserts the corrected behaviour and keeps the defect id for traceability.
 */
final class ReleaseDefectBaselineTest extends TestCase
{
    /** V1-D01 fixed: AuthServiceProvider is registered; policies and the platform Gate are live. */
    public function test_fixed_V1_D01_policies_are_registered(): void
    {
        $providers = require base_path('bootstrap/providers.php');
        $this->assertContains(\App\Providers\AuthServiceProvider::class, $providers);
        $this->assertNotNull(Gate::getPolicyFor(\App\Models\Clients\ClientProfile::class));
        $active = new SysUser(['is_platform_admin' => true, 'status' => 'active']);
        $inactive = new SysUser(['is_platform_admin' => true, 'status' => 'suspended']);
        $tenantUser = new SysUser(['is_platform_admin' => false, 'status' => 'active']);
        // Decision D-5: the flag alone grants no platform code; roles are proven in PlatformPermissionTest.
        $this->assertFalse(Gate::forUser($active)->allows('platform.dashboard.view'));
        $this->assertFalse(Gate::forUser($inactive)->allows('platform.dashboard.view'));
        $this->assertFalse(Gate::forUser($tenantUser)->allows('platform.dashboard.view'));
    }

    /** V1-D02 fixed: the repayment reversal route has a handler. */
    public function test_fixed_V1_D02_repayment_reverse_action_exists(): void
    {
        $route = Route::getRoutes()->match(\Illuminate\Http\Request::create('/loans/repayments/1/reverse', 'POST'));
        $this->assertSame(LoanRepaymentEntryController::class . '@reverse', $route->getActionName());
        $this->assertTrue(method_exists(LoanRepaymentEntryController::class, 'reverse'));
    }

    /** V1-D04 fixed: one approval-decision registration, reachable by its documented name. */
    public function test_fixed_V1_D04_single_approval_decision_route(): void
    {
        $route = Route::getRoutes()->match(\Illuminate\Http\Request::create('/loans/applications/1/approval', 'POST'));
        $this->assertSame(\App\Http\Controllers\Loans\LoanApprovalRegisterController::class . '@decide', $route->getActionName());
        $this->assertSame('loans.approvals.decide', $route->getName());
    }

    /** V1-D06 fixed: forgot/reset password use the password broker; pages render. */
    public function test_fixed_V1_D06_password_reset_is_wired(): void
    {
        $this->assertSame(\App\Http\Controllers\Auth\PasswordResetController::class . '@email', Route::getRoutes()->getByName('password.email')->getActionName());
        $this->assertSame(\App\Http\Controllers\Auth\PasswordResetController::class . '@update', Route::getRoutes()->getByName('password.update')->getActionName());
        $this->assertTrue(Route::has('verification.send'));
        $this->get('/forgot-password')->assertOk()->assertSee(route('password.email'), false);
        $this->get('/reset-password/token-value?email=a%40b.test')->assertOk()->assertSee('token-value', false);
    }

    /** V1-D07 fixed: the named "api" rate limiter exists. */
    public function test_fixed_V1_D07_api_rate_limiter_defined(): void
    {
        $this->assertNotNull(RateLimiter::limiter('api'));
    }

    /** V1-D08 fixed: the default DatabaseSeeder only installs reference data. */
    public function test_fixed_V1_D08_default_seeder_is_reference_data_only(): void
    {
        $source = (string) file_get_contents(database_path('seeders/DatabaseSeeder.php'));
        $this->assertStringContainsString('MicrofinanceBootstrapSeeder', $source);
        $this->assertStringContainsString("MF_SEED_DEVELOPMENT_DATA", $source);
        $this->assertStringContainsString("environment(['local', 'testing'])", $source);
    }
}
