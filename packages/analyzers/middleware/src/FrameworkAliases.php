<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Middleware;

/**
 * Laravel's own middleware aliases, which an application gets without
 * registering anything.
 *
 * An app that writes `->middleware('can:view,order')` or `'auth'` has
 * named a real class, but one that lives in the framework and appears in
 * no file CodeAtlas scans. Without this table the reference resolves to
 * nothing: the route analyzer emits an edge to `middleware::can`, and no
 * node is ever produced for it.
 *
 * The list is Laravel's `Middleware::defaultAliases()`, in
 * `Illuminate\Foundation\Configuration`. `subscribed` is deliberately
 * absent: Laravel adds it only when Laravel Spark is installed, which is
 * a runtime check, and naming the class here would assert a dependency
 * the source does not show. An app that uses it will have registered it,
 * and the ordinary alias path already covers that.
 *
 * Laravel 10 and earlier list these in the application's own
 * `app/Http/Kernel.php`, so they arrive through registration there and
 * never reach this table.
 */
final class FrameworkAliases
{
    /**
     * Aliases whose class does not depend on configuration.
     *
     * @var array<string, string>
     */
    private const FIXED = [
        'auth' => 'Illuminate\Auth\Middleware\Authenticate',
        'auth.basic' => 'Illuminate\Auth\Middleware\AuthenticateWithBasicAuth',
        'auth.session' => 'Illuminate\Session\Middleware\AuthenticateSession',
        'cache.headers' => 'Illuminate\Http\Middleware\SetCacheHeaders',
        'can' => 'Illuminate\Auth\Middleware\Authorize',
        'guest' => 'Illuminate\Auth\Middleware\RedirectIfAuthenticated',
        'password.confirm' => 'Illuminate\Auth\Middleware\RequirePassword',
        'precognitive' => 'Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests',
        'signed' => 'Illuminate\Routing\Middleware\ValidateSignature',
        'verified' => 'Illuminate\Auth\Middleware\EnsureEmailIsVerified',
    ];

    private const THROTTLE = 'Illuminate\Routing\Middleware\ThrottleRequests';

    private const THROTTLE_REDIS = 'Illuminate\Routing\Middleware\ThrottleRequestsWithRedis';

    /**
     * The full table.
     *
     * `throttle` resolves to a different class when the application calls
     * `$middleware->throttleWithRedis()`, so which one is in force is a
     * fact about the app, not about the framework.
     *
     * @return array<string, string>
     */
    public static function all(bool $throttleWithRedis = false): array
    {
        return [
            ...self::FIXED,
            'throttle' => $throttleWithRedis ? self::THROTTLE_REDIS : self::THROTTLE,
        ];
    }

    public static function has(string $alias): bool
    {
        return $alias === 'throttle' || array_key_exists($alias, self::FIXED);
    }

    public static function classFor(string $alias, bool $throttleWithRedis = false): ?string
    {
        return self::all($throttleWithRedis)[$alias] ?? null;
    }
}
