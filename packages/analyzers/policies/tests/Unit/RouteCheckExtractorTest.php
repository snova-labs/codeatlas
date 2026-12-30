<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Policies\Enums\CheckStyle;
use CodeAtlas\Analyzers\Policies\Extraction\RouteCheckExtractor;
use CodeAtlas\Core\Parser\PhpParser;

function routeChecks(string $code, array $models = []): array
{
    $parsed = (new PhpParser())->parseString($code);

    return (new RouteCheckExtractor($parsed, $models))->extract('web.php');
}

describe('RouteCheckExtractor', function (): void {
    it('reads a can: middleware string and binds the parameter to a model', function (): void {
        $checks = routeChecks(
            <<<'PHP'
            <?php
            Route::delete('/comments/{comment}', [C::class, 'destroy'])->middleware('can:delete,comment');
            PHP,
            ['Comment' => 'App\Models\Comment'],
        );

        expect($checks)->toHaveCount(1);
        expect($checks[0]->ability)->toBe('delete');
        expect($checks[0]->style)->toBe(CheckStyle::Middleware);
        expect($checks[0]->subject)->toBe('App\Models\Comment');
        expect($checks[0]->class)->toBe('web.php');
        expect($checks[0]->method)->toBeNull();
    });

    it('reads the fluent ->can() form', function (): void {
        $checks = routeChecks(
            <<<'PHP'
            <?php
            Route::get('/tags', [C::class, 'index'])->can('viewAny', 'tag');
            PHP,
            ['Tag' => 'App\Models\Tag'],
        );

        expect($checks)->toHaveCount(1);
        expect($checks[0]->ability)->toBe('viewAny');
        expect($checks[0]->subject)->toBe('App\Models\Tag');
    });

    it('finds a can: entry inside a middleware array', function (): void {
        $checks = routeChecks(
            <<<'PHP'
            <?php
            Route::get('/orders/{order}', [C::class, 'show'])->middleware(['auth', 'can:view,order', 'throttle']);
            PHP,
            ['Order' => 'App\Models\Order'],
        );

        expect($checks)->toHaveCount(1);
        expect($checks[0]->ability)->toBe('view');
        expect($checks[0]->subject)->toBe('App\Models\Order');
    });

    it('reads a fully qualified class in place of a route parameter', function (): void {
        $checks = routeChecks(<<<'PHP'
            <?php
            Route::get('/orders/create', [C::class, 'create'])->middleware('can:create,App\Models\Order');
            PHP);

        expect($checks[0]->subject)->toBe('App\Models\Order');
    });

    it('leaves the subject null when the parameter names no known model', function (): void {
        $checks = routeChecks(
            <<<'PHP'
            <?php
            Route::get('/widgets/{widget}', [C::class, 'show'])->middleware('can:view,widget');
            PHP,
            ['Order' => 'App\Models\Order'],
        );

        expect($checks)->toHaveCount(1);
        expect($checks[0]->ability)->toBe('view');
        expect($checks[0]->subject)->toBeNull();
    });

    it('records an ability given without a subject', function (): void {
        $checks = routeChecks(<<<'PHP'
            <?php
            Route::get('/admin', [C::class, 'index'])->middleware('can:access-admin-panel');
            PHP);

        expect($checks)->toHaveCount(1);
        expect($checks[0]->ability)->toBe('access-admin-panel');
        expect($checks[0]->subject)->toBeNull();
    });

    it('ignores middleware that is not an authorization check', function (): void {
        $checks = routeChecks(<<<'PHP'
            <?php
            Route::get('/orders', [C::class, 'index'])->middleware(['auth', 'verified', 'throttle:60,1']);
            PHP);

        expect($checks)->toBe([]);
    });

    it('finds nothing in a route file that authorizes nothing', function (): void {
        $checks = routeChecks(<<<'PHP'
            <?php
            Route::get('/', fn () => view('welcome'));
            Route::post('/contact', [C::class, 'store']);
            PHP);

        expect($checks)->toBe([]);
    });
});
