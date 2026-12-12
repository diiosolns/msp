<?php

namespace App\Providers;

use App\Support\TenantContext;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
        $this->app->scoped(
            TenantContext::class,
            fn ($app) => new TenantContext()
        );
        // One resolver (and its per-user snapshot) per request; ResolveTenant also resets it.
        $this->app->scoped(\App\Services\Access\PermissionResolver::class);
        $this->app->scoped(\App\Services\Access\PlatformPermissionResolver::class);
        $this->app->scoped(\App\Services\Scheduling\SystemIdentity::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
