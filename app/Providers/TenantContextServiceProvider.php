<?php
namespace App\Providers;
use App\Support\TenantContext;
use Illuminate\Support\ServiceProvider;
class TenantContextServiceProvider extends ServiceProvider {
    public function register(): void { $this->app->scoped(TenantContext::class, fn () => new TenantContext()); }
}
