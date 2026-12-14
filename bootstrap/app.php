<?php

use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))

    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )

    ->withMiddleware(function (Middleware $middleware): void {

        /*
        |--------------------------------------------------------------------------
        | Custom Middleware Aliases
        |--------------------------------------------------------------------------
        */
        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'tenant.records' => \App\Http\Middleware\EnsureTenantRecord::class,
            'platform.admin' => EnsurePlatformAdmin::class,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Middleware Execution Priority
        |--------------------------------------------------------------------------
        |
        | Ensure the active tenant is resolved before Laravel performs
        | implicit route model binding for tenant-owned models.
        |
        */
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            ResolveTenant::class
        );
        // V1-D96: record ids are checked against the resolved institution before any controller validation.
        $middleware->appendToPriorityList(ResolveTenant::class, \App\Http\Middleware\EnsureTenantRecord::class);

        // A signed-in user who opens a guest page (/login, /register) goes to their own dashboard: platform
        // administrators to the platform dashboard, everyone else to their institution's. The default sent
        // platform administrators to the institution dashboard, which refused them with a 403.
        $middleware->redirectUsersTo(fn (Request $request): string => (bool) ($request->user()?->is_platform_admin)
            ? route('platform.dashboard')
            : route('tenant.dashboard'));

    })

    ->withExceptions(function (Exceptions $exceptions): void {

        /*
        |--------------------------------------------------------------------------
        | JSON Exception Responses
        |--------------------------------------------------------------------------
        |
        | Return JSON responses for API requests and requests
        | explicitly expecting JSON.
        |
        */
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) =>
                $request->is('api/*') || $request->expectsJson()
        );

    })

    ->create();
