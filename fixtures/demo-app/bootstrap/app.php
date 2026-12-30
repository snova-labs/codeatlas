<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__ . '/../routes/web.php')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'auth' => App\Http\Middleware\Authenticate::class,
            // Laravel's own authorization middleware, declared so the alias
            // resolves to a class. The framework provides it either way; an
            // app that leaves it undeclared references a middleware that is
            // in no file CodeAtlas scans.
            'can' => Illuminate\Auth\Middleware\Authorize::class,
        ]);
    })
    ->create();
