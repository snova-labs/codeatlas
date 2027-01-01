<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Middleware\Extraction\RouteMiddlewareExtractor;
use CodeAtlas\Core\Parser\PhpParser;

/**
 * @param non-empty-string $php
 *
 * @return list<string>
 */
function referencedIn(string $php): array
{
    $path = tempnam(sys_get_temp_dir(), 'mwroute') . '.php';
    file_put_contents($path, "<?php\n" . $php);

    try {
        return (new RouteMiddlewareExtractor((new PhpParser())->parse($path)))->extract();
    } finally {
        @unlink($path);
    }
}

describe('RouteMiddlewareExtractor', function (): void {
    it('reads a single string argument', function (): void {
        expect(referencedIn("Route::get('/a', fn () => 1)->middleware('auth');"))->toBe(['auth']);
    });

    it('reads every entry of an array argument', function (): void {
        expect(referencedIn("Route::get('/a', fn () => 1)->middleware(['auth', 'verified']);"))
            ->toBe(['auth', 'verified']);
    });

    it('keeps only the name from a parameterised reference', function (): void {
        expect(referencedIn("Route::get('/a', fn () => 1)->middleware('can:view,order');"))->toBe(['can']);
        expect(referencedIn("Route::get('/a', fn () => 1)->middleware('throttle:60,1');"))->toBe(['throttle']);
    });

    it('reads withoutMiddleware as a reference too', function (): void {
        // Naming middleware in order to remove it still names it: the app
        // knows it exists, so the graph should be able to show it.
        expect(referencedIn("Route::post('/a', fn () => 1)->withoutMiddleware('verified');"))->toBe(['verified']);
    });

    it('ignores a fully qualified class, which discovery already covers', function (): void {
        expect(referencedIn("Route::get('/a', fn () => 1)->middleware([\\App\\Http\\Middleware\\Admin::class]);"))
            ->toBe([]);
        expect(referencedIn("Route::get('/a', fn () => 1)->middleware('App\\\\Http\\\\Middleware\\\\Admin');"))
            ->toBe([]);
    });

    it('reads a group and the routes inside it', function (): void {
        expect(referencedIn(<<<'PHP'
            Route::middleware('auth')->group(function () {
                Route::get('/a', fn () => 1)->middleware('verified');
            });
            PHP))->toBe(['auth', 'verified']);
    });

    it('names each middleware once however often it appears', function (): void {
        expect(referencedIn(<<<'PHP'
            Route::get('/a', fn () => 1)->middleware('auth');
            Route::get('/b', fn () => 1)->middleware(['auth', 'can:view,b']);
            Route::get('/c', fn () => 1)->middleware('auth:sanctum');
            PHP))->toBe(['auth', 'can']);
    });

    it('ignores other chained calls', function (): void {
        expect(referencedIn("Route::get('/a', fn () => 1)->name('a.show')->where('id', '[0-9]+');"))->toBe([]);
    });

    it('finds nothing in a file with no routes', function (): void {
        expect(referencedIn('$x = 1;'))->toBe([]);
    });

    it('skips an empty name', function (): void {
        expect(referencedIn("Route::get('/a', fn () => 1)->middleware(['', ':foo']);"))->toBe([]);
    });

    it('ignores a non-string argument it cannot read without running code', function (): void {
        expect(referencedIn("Route::get('/a', fn () => 1)->middleware(\$middleware);"))->toBe([]);
        expect(referencedIn("Route::get('/a', fn () => 1)->middleware(config('app.mw'));"))->toBe([]);
    });
});
