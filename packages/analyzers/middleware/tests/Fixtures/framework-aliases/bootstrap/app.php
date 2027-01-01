<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__ . '/../routes/web.php')
    ->withMiddleware(function (Middleware $middleware) {
        // The app declares one alias of its own. Everything else its
        // routes use comes from Laravel, declared nowhere in this app.
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
        ]);

        // A framework alias referenced through a group rather than a route.
        $middleware->appendToGroup('api', ['throttle:60,1']);
    })
    ->create();
