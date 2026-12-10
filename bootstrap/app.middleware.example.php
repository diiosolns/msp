<?php
// Merge these aliases into bootstrap/app.php -> withMiddleware(...)
$middleware->alias([
    'tenant' => \App\Http\Middleware\ResolveTenant::class,
    'platform.admin' => \App\Http\Middleware\EnsurePlatformAdmin::class,
]);
