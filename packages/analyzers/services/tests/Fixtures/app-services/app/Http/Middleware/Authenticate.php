<?php

declare(strict_types=1);

namespace App\Http\Middleware;

class Authenticate
{
    public function handle($request, $next, string $guard = 'web')
    {
        return $next($request);
    }
}
