<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Models\Extraction\ObserverExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

/**
 * @return array<string, list<string>>
 */
function observersIn(string $code): array
{
    $path = tempnam(sys_get_temp_dir(), 'atlas-observer-') . '.php';
    file_put_contents($path, $code);

    try {
        $parsed = (new PhpParser())->parse($path);
        assert($parsed instanceof ParsedFile);

        return (new ObserverExtractor($parsed))->extract();
    } finally {
        @unlink($path);
    }
}

describe('ObserverExtractor', function (): void {
    it('reads observers registered in a provider', function (): void {
        $observers = (new ObserverExtractor(
            (function (): ParsedFile {
                $parsed = (new PhpParser())->parse(
                    __DIR__ . '/../Fixtures/app-models/app/Providers/AppServiceProvider.php',
                );
                assert($parsed instanceof ParsedFile);

                return $parsed;
            })(),
        ))->extract();

        expect($observers)->toBe([
            'App\\Models\\Customer' => ['App\\Observers\\CustomerObserver'],
        ]);
    });

    it('resolves both class names through the file use statements', function (): void {
        $observers = observersIn(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Models\Order;
            use App\Observers\OrderObserver;
            class P { public function boot(): void { Order::observe(OrderObserver::class); } }
            PHP);

        expect($observers)->toBe(['App\\Models\\Order' => ['App\\Observers\\OrderObserver']]);
    });

    it('collects several observers for one model', function (): void {
        $observers = observersIn(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Models\Order;
            class P {
                public function boot(): void {
                    Order::observe(\App\Observers\OrderObserver::class);
                    Order::observe(\App\Observers\AuditObserver::class);
                }
            }
            PHP);

        expect($observers['App\\Models\\Order'])->toBe([
            'App\\Observers\\OrderObserver',
            'App\\Observers\\AuditObserver',
        ]);
    });

    /**
     * `observe()` accepts an array as well as a single observer, and
     * both forms appear in real providers.
     */
    it('reads an array of observers passed in one call', function (): void {
        $observers = observersIn(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Models\Order;
            use App\Observers\AuditObserver;
            use App\Observers\OrderObserver;
            class P { public function boot(): void { Order::observe([OrderObserver::class, AuditObserver::class]); } }
            PHP);

        expect($observers['App\\Models\\Order'])->toBe([
            'App\\Observers\\OrderObserver',
            'App\\Observers\\AuditObserver',
        ]);
    });

    it('does not repeat an observer registered twice', function (): void {
        $observers = observersIn(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Models\Order;
            use App\Observers\OrderObserver;
            class P {
                public function boot(): void {
                    Order::observe(OrderObserver::class);
                    Order::observe(OrderObserver::class);
                }
            }
            PHP);

        expect($observers['App\\Models\\Order'])->toBe(['App\\Observers\\OrderObserver']);
    });

    it('ignores static calls that are not observe()', function (): void {
        $observers = observersIn(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Models\Order;
            use App\Observers\OrderObserver;
            class P { public function boot(): void { Order::query(); Cache::forget(OrderObserver::class); } }
            PHP);

        expect($observers)->toBe([]);
    });

    it('skips an argument it cannot resolve to a class', function (): void {
        $observers = observersIn(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Models\Order;
            class P { public function boot(): void { Order::observe($this->observer); } }
            PHP);

        expect($observers)->toBe([]);
    });

    it('finds nothing in a provider that registers no observer', function (): void {
        $observers = observersIn(<<<'PHP'
            <?php
            namespace App\Providers;
            class P { public function register(): void {} }
            PHP);

        expect($observers)->toBe([]);
    });
});
