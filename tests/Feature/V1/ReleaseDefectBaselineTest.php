<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Http\Controllers\Loans\LoanRepaymentEntryController;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Phase 1: confirmed release defects that need no database. Each test pins
 * current behaviour and names the defect in docs/V1_WORKFLOW_MATRIX.md §7;
 * the fixing phase inverts it.
 */
final class ReleaseDefectBaselineTest extends TestCase
{
    /** V1-D01: AuthServiceProvider is never registered, so policies and Gate::before are inert. */
    public function test_defect_V1_D01_policies_are_not_registered(): void
    {
        $providers = require base_path('bootstrap/providers.php');
        $this->assertNotContains(\App\Providers\AuthServiceProvider::class, $providers);
        $this->assertNull(Gate::getPolicyFor(\App\Models\Clients\ClientProfile::class));
        $admin = new User(['is_platform_admin' => true]);
        $this->assertFalse(Gate::forUser($admin)->allows('platform.dashboard.view'));
    }

    /** V1-D02: repayment reversal route points to a method that does not exist. */
    public function test_defect_V1_D02_repayment_reverse_action_is_missing(): void
    {
        $route = Route::getRoutes()->match(\Illuminate\Http\Request::create('/loans/repayments/1/reverse', 'POST'));
        $this->assertSame(LoanRepaymentEntryController::class . '@reverse', $route->getActionName());
        $this->assertFalse(method_exists(LoanRepaymentEntryController::class, 'reverse'));
    }

    /** V1-D04: the active POST /loans/applications/{application}/approval handler is the later duplicate. */
    public function test_defect_V1_D04_duplicate_approval_route_last_registration_wins(): void
    {
        $route = Route::getRoutes()->match(\Illuminate\Http\Request::create('/loans/applications/1/approval', 'POST'));
        $this->assertSame(\App\Http\Controllers\Loans\LoanApprovalController::class . '@store', $route->getActionName());
        $this->assertFalse(Route::has('loans.approvals.decide'), 'Name of the shadowed registration is lost; views referencing it fail to render');
    }

    /** V1-D06: the password reset form posts to the login handler and its page references a missing route. */
    public function test_defect_V1_D06_password_reset_is_not_wired(): void
    {
        $route = Route::getRoutes()->getByName('password.email');
        $this->assertSame(\App\Http\Controllers\Auth\LoginController::class . '@store', $route->getActionName());
        $this->assertFalse(Route::has('verification.send'));
        $this->get('/forgot-password')->assertStatus(500);
    }

    /** V1-D07: routes/api.php uses throttle:api but no "api" rate limiter is defined. */
    public function test_defect_V1_D07_api_rate_limiter_missing(): void
    {
        $this->assertNull(\Illuminate\Support\Facades\RateLimiter::limiter('api'));
    }

    /** V1-D08: the default DatabaseSeeder loads development sample data. */
    public function test_defect_V1_D08_default_seeder_is_development_data(): void
    {
        $this->assertStringContainsString('ComprehensiveDevelopmentSeeder', (string) file_get_contents(database_path('seeders/DatabaseSeeder.php')));
    }
}
