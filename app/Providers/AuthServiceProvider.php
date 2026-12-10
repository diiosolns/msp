<?php
namespace App\Providers;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use App\Models\System\SysUser;
class AuthServiceProvider extends ServiceProvider {
    protected $policies=[
        \App\Models\Clients\ClientProfile::class=>\App\Policies\ClientPolicy::class,
        \App\Models\Access\BranchOffice::class=>\App\Policies\BranchPolicy::class,
        \App\Models\Loans\LoanApplication::class=>\App\Policies\LoanApplicationPolicy::class,
        \App\Models\Loans\LoanAccount::class=>\App\Policies\LoanAccountPolicy::class,
        \App\Models\Loans\LoanProduct::class=>\App\Policies\LoanProductPolicy::class,
        \App\Models\Loans\LoanRepayment::class=>\App\Policies\LoanRepaymentPolicy::class,
        \App\Models\Savings\SavingsAccount::class=>\App\Policies\SavingsAccountPolicy::class,
        \App\Models\Savings\SavingsProduct::class=>\App\Policies\SavingsProductPolicy::class,
        \App\Models\Accounting\AccJournalEntry::class=>\App\Policies\JournalPolicy::class,
        \App\Models\Payments\PayTransaction::class=>\App\Policies\PaymentPolicy::class,
        \App\Models\Tenancy\TenantInstitution::class=>\App\Policies\TenantPolicy::class,
    ];
    public function boot(): void {
        Gate::before(fn(SysUser $user)=>$user->isPlatformAdmin()?true:null);
    }
}
