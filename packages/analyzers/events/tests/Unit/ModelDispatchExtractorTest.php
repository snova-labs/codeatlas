<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Events\DTOs\DispatchSite;
use CodeAtlas\Analyzers\Events\Enums\DispatchStyle;
use CodeAtlas\Analyzers\Events\Extraction\ModelDispatchExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

/**
 * @return list<DispatchSite>
 */
function modelDispatches(string $code): array
{
    $path = tempnam(sys_get_temp_dir(), 'atlas') . '.php';
    file_put_contents($path, $code);

    try {
        $parsed = (new PhpParser())->parse($path);
        assert($parsed instanceof ParsedFile);

        return (new ModelDispatchExtractor($parsed))->extract();
    } finally {
        @unlink($path);
    }
}

describe('ModelDispatchExtractor', function (): void {
    it('reads the events a model declares it dispatches', function (): void {
        $sites = modelDispatches(<<<'PHP'
            <?php
            namespace App\Models;
            use App\Events\OrderPlaced;
            use Illuminate\Database\Eloquent\Model;
            class Order extends Model {
                protected $dispatchesEvents = ['created' => OrderPlaced::class];
            }
            PHP);

        expect($sites)->toHaveCount(1);
        expect($sites[0]->event)->toBe('App\\Events\\OrderPlaced');
        expect($sites[0]->class)->toBe('App\\Models\\Order');
    });

    it('does not resolve an already-resolved class name a second time', function (): void {
        // The regression: PropertyReader resolves `::class` against the
        // file's imports, so resolving again prepended the model's own
        // namespace and invented App\Models\App\Events\OrderPlaced — a
        // node ID nothing else in the graph could ever match.
        $sites = modelDispatches(<<<'PHP'
            <?php
            namespace App\Models;
            use App\Events\OrderPlaced;
            class Order {
                protected $dispatchesEvents = ['created' => OrderPlaced::class];
            }
            PHP);

        expect($sites[0]->event)->toBe('App\\Events\\OrderPlaced');
        expect($sites[0]->event)->not->toStartWith('App\\Models\\App');
    });

    it('names the Eloquent hook as the method, since no method exists', function (): void {
        $sites = modelDispatches(<<<'PHP'
            <?php
            namespace App\Models;
            use App\Events\OrderPlaced;
            use App\Events\OrderGone;
            class Order {
                protected $dispatchesEvents = [
                    'created' => OrderPlaced::class,
                    'deleted' => OrderGone::class,
                ];
            }
            PHP);

        expect(array_map(static fn(DispatchSite $s): string => $s->origin(), $sites))
            ->toBe(['App\\Models\\Order::created', 'App\\Models\\Order::deleted']);
    });

    it('marks these as declarations rather than call sites', function (): void {
        // The distinction the analyzer uses to decide not to emit an
        // edge the model analyzer already owns.
        $sites = modelDispatches(<<<'PHP'
            <?php
            namespace App\Models;
            use App\Events\OrderPlaced;
            class Order { protected $dispatchesEvents = ['created' => OrderPlaced::class]; }
            PHP);

        expect($sites[0]->style)->toBe(DispatchStyle::ModelDeclaration);
        expect($sites[0]->style->isCallSite())->toBeFalse();
    });

    it('finds nothing on a model that declares no events', function (): void {
        expect(modelDispatches(<<<'PHP'
            <?php
            namespace App\Models;
            class Order { protected $table = 'orders'; }
            PHP))->toBe([]);
    });

    it('finds nothing in an empty declaration', function (): void {
        expect(modelDispatches(<<<'PHP'
            <?php
            namespace App\Models;
            class Order { protected $dispatchesEvents = []; }
            PHP))->toBe([]);
    });
});
