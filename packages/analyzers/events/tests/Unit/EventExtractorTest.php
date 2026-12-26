<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Events\DTOs\EventData;
use CodeAtlas\Analyzers\Events\Extraction\EventExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

function eventsApp(): string
{
    return __DIR__ . '/../Fixtures/app-events';
}

function extractEvent(string $file): EventData
{
    $parsed = (new PhpParser())->parse(eventsApp() . '/app/Events/' . $file);
    assert($parsed instanceof ParsedFile);

    $data = (new EventExtractor($parsed))->extract();
    assert($data instanceof EventData);

    return $data;
}

describe('EventExtractor — identity', function (): void {
    it('extracts identity and line', function (): void {
        $event = extractEvent('OrderPlaced.php');

        expect($event->fqcn)->toBe('App\\Events\\OrderPlaced');
        expect($event->name)->toBe('OrderPlaced');
        expect($event->namespace)->toBe('App\\Events');
        expect($event->abstract)->toBeFalse();
        expect($event->line)->toBeGreaterThan(0);
    });

    it('builds the node ID the other analyzers already target', function (): void {
        // Models and services have emitted dispatches edges to this exact
        // ID since v0.2.0; a mismatch would leave the graph disconnected.
        expect(extractEvent('OrderPlaced.php')->id())->toBe('event::App\\Events\\OrderPlaced');
    });

    it('records the traits an event uses', function (): void {
        expect(extractEvent('OrderPlaced.php')->traits)
            ->toContain('Illuminate\\Foundation\\Events\\Dispatchable')
            ->toContain('Illuminate\\Queue\\SerializesModels');
    });
});

describe('EventExtractor — payload', function (): void {
    it('reads promoted constructor parameters', function (): void {
        $properties = extractEvent('OrderPlaced.php')->properties;

        expect($properties)->toBe([
            ['name' => 'order', 'type' => 'App\\Models\\Order'],
            ['name' => 'reference', 'type' => 'string'],
        ]);
    });

    it('reads public declared properties, as pre-8.0 events are written', function (): void {
        // Reading only promoted parameters would report this event as
        // carrying nothing at all.
        $properties = extractEvent('OrderShipped.php')->properties;
        $names = array_column($properties, 'name');

        expect($names)->toContain('order');
        expect($names)->toContain('carrier');
    });

    it('resolves a declared property type to its FQCN', function (): void {
        $properties = extractEvent('OrderShipped.php')->properties;
        $order = current(array_filter($properties, static fn(array $p): bool => $p['name'] === 'order'));

        expect($order)->not->toBeFalse();
        expect($order['type'])->toBe('App\\Models\\Order');
    });

    it('excludes static and non-public properties', function (): void {
        // A static property belongs to the class, not to the dispatched
        // instance; a protected one is not payload a listener can read.
        $names = array_column(extractEvent('OrderShipped.php')->properties, 'name');

        expect($names)->not->toContain('counter');
        expect($names)->not->toContain('internal');
    });

    it('reports no payload for a marker event that carries none', function (): void {
        // No constructor and no properties: the empty list is the answer,
        // not a failure to read one.
        expect(extractEvent('CacheCleared.php')->properties)->toBe([]);
    });
});

describe('EventExtractor — broadcasting', function (): void {
    it('detects ShouldBroadcast', function (): void {
        expect(extractEvent('OrderShipped.php')->broadcast)->toBeTrue();
    });

    it('does not mark a plain event as broadcast', function (): void {
        expect(extractEvent('OrderPlaced.php')->broadcast)->toBeFalse();
        expect(extractEvent('InvoiceIssued.php')->broadcast)->toBeFalse();
    });
});
