<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Middleware\FrameworkAliases;
use Illuminate\Foundation\Configuration\Middleware;

describe('the table itself', function (): void {
    it('matches the aliases Laravel actually ships', function (): void {
        // The point of the table is to agree with Laravel. Asserting it
        // against a copied list would only prove the copy was copied, so
        // this reads the framework's own defaultAliases() and fails when
        // Laravel adds, removes or repoints an alias.
        $method = new ReflectionMethod(Middleware::class, 'defaultAliases');
        $laravel = $method->invoke(new Middleware());

        expect($laravel)->toBeArray();

        // `subscribed` is added only when Laravel Spark is installed, which
        // the source of an app does not show, so it is deliberately absent.
        unset($laravel['subscribed']);

        $ours = FrameworkAliases::all();

        // Compared by key, not by position: the table is a lookup map, and
        // insisting on Laravel's declaration order would fail on a harmless
        // reshuffle — a false alarm teaches people to ignore the real one.
        ksort($laravel);
        ksort($ours);

        expect($ours)->toBe($laravel);
    });

    it('points throttle at the Redis class when the app asked for it', function (): void {
        expect(FrameworkAliases::classFor('throttle'))
            ->toBe('Illuminate\Routing\Middleware\ThrottleRequests')
            ->and(FrameworkAliases::classFor('throttle', throttleWithRedis: true))
            ->toBe('Illuminate\Routing\Middleware\ThrottleRequestsWithRedis');
    });

    it('agrees with Laravel on the Redis variant too', function (): void {
        $middleware = new Middleware();
        $middleware->throttleWithRedis();

        $laravel = (new ReflectionMethod(Middleware::class, 'defaultAliases'))->invoke($middleware);

        expect(FrameworkAliases::all(throttleWithRedis: true)['throttle'])->toBe($laravel['throttle']);
    });

    it('names every class with no leading separator', function (): void {
        foreach (FrameworkAliases::all() as $alias => $fqcn) {
            expect($fqcn)->not->toStartWith('\\', "alias {$alias}");
        }
    });
});

describe('lookups', function (): void {
    it('recognises a framework alias', function (string $alias): void {
        expect(FrameworkAliases::has($alias))->toBeTrue();
    })->with(['auth', 'auth.basic', 'auth.session', 'cache.headers', 'can', 'guest', 'password.confirm', 'precognitive', 'signed', 'throttle', 'verified']);

    it('does not recognise an app or unknown alias', function (string $alias): void {
        expect(FrameworkAliases::has($alias))->toBeFalse()
            ->and(FrameworkAliases::classFor($alias))->toBeNull();
    })->with(['admin', 'tenant', 'subscribed', '', 'AUTH', 'Illuminate\Auth\Middleware\Authenticate']);
});
