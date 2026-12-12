<?php
namespace App\Providers;

use App\Support\TenantPermissionGate;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Explicitly registered (bootstrap/providers.php). Policies and abilities resolve through
 * PermissionResolver; there is no blanket bypass for tenant abilities.
 */
class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        \App\Models\Clients\ClientProfile::class => \App\Policies\ClientPolicy::class,
        \App\Models\Access\BranchOffice::class => \App\Policies\BranchPolicy::class,
        \App\Models\Loans\LoanApplication::class => \App\Policies\LoanApplicationPolicy::class,
        \App\Models\Loans\LoanAccount::class => \App\Policies\LoanAccountPolicy::class,
        \App\Models\Loans\LoanProduct::class => \App\Policies\LoanProductPolicy::class,
        \App\Models\Loans\LoanRepayment::class => \App\Policies\LoanRepaymentPolicy::class,
        \App\Models\Savings\SavingsAccount::class => \App\Policies\SavingsAccountPolicy::class,
        \App\Models\Savings\SavingsProduct::class => \App\Policies\SavingsProductPolicy::class,
        \App\Models\Accounting\AccJournalEntry::class => \App\Policies\JournalPolicy::class,
        \App\Models\Payments\PayTransaction::class => \App\Policies\PaymentPolicy::class,
        \App\Models\Tenancy\TenantInstitution::class => \App\Policies\TenantPolicy::class,
    ];

    public function boot(): void
    {
        $this->registerPolicies();

        // String abilities: platform.* codes belong to active platform administrators (decision D-5:
        // every platform administrator is a platform super-user, as EnsurePlatformAdmin enforces);
        // catalogue codes resolve in the current institution; anything else falls through to policies.
        Gate::before(function ($user, string $ability, array $arguments = []) {
            if ($arguments !== []) {
                return null;
            }
            if (str_starts_with($ability, 'platform.')) {
                return method_exists($user, 'isPlatformAdmin') && $user->isPlatformAdmin()
                    && ($user->status ?? 'active') === 'active';
            }
            return app(TenantPermissionGate::class)($user, $ability);
        });

        // Named limiter used by routes/api.php (throttle:api).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute((int) config('microfinance_access.api_rate_per_minute', 60))
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        // V1-D10: the two-factor code step has its own counter, so entering a code does not use up the sign-in
        // route's 5-per-minute allowance (numeric throttles share one key per IP). The controller also locks one
        // pending sign-in after 5 wrong codes.
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(10)->by('two-factor|'.$request->ip()));
    }
}
