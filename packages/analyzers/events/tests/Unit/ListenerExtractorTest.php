<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Events\DTOs\ListenerData;
use CodeAtlas\Analyzers\Events\Enums\ListenerSource;
use CodeAtlas\Analyzers\Events\Extraction\ListenerExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

function listenerApp(): string
{
    return __DIR__ . '/../Fixtures/app-events';
}

function extractListener(string $file): ListenerData
{
    $parsed = (new PhpParser())->parse(listenerApp() . '/app/Listeners/' . $file);
    assert($parsed instanceof ParsedFile);

    $data = (new ListenerExtractor($parsed))->extract();
    assert($data instanceof ListenerData);

    return $data;
}

describe('ListenerExtractor — the event handled', function (): void {
    it('reads the event from the handle() type-hint', function (): void {
        $listener = extractListener('SendOrderConfirmation.php');

        expect($listener->handles)->toBe('App\\Events\\OrderPlaced');
    });

    it('marks a type-hinted pairing as inferred, not declared', function (): void {
        // Auto-discovery can be switched off, so the pairing is real in
        // the code and may be absent at runtime.
        $listener = extractListener('SendOrderConfirmation.php');

        expect($listener->source)->toBe(ListenerSource::TypeHint);
        expect($listener->source?->isDeclared())->toBeFalse();
    });

    it('names no event when handle() takes a builtin type', function (): void {
        $listener = extractListener('LogRawPayload.php');

        expect($listener->handles)->toBeNull();
        expect($listener->source)->toBeNull();
    });

    it('names no event when handle() has no type at all', function (): void {
        $listener = extractListener('TrackShipment.php');

        expect($listener->handles)->toBeNull();
    });

    it('reads handle() rather than any other method taking an event', function (): void {
        // failed() also takes OrderPlaced; reading the first typed
        // parameter of any method would make the pairing order-dependent.
        $listener = extractListener('SendOrderConfirmation.php');

        expect($listener->methods)->toContain('handle')->toContain('failed');
        expect($listener->handles)->toBe('App\\Events\\OrderPlaced');
    });
});

describe('ListenerExtractor — queueing', function (): void {
    it('detects ShouldQueue with its queue and connection', function (): void {
        $listener = extractListener('SendOrderConfirmation.php');

        expect($listener->queued)->toBeTrue();
        expect($listener->queue)->toBe('emails');
        expect($listener->connection)->toBe('redis');
    });

    it('reports a synchronous listener as not queued', function (): void {
        $listener = extractListener('RecordOrderMetrics.php');

        expect($listener->queued)->toBeFalse();
        expect($listener->queue)->toBeNull();
        expect($listener->connection)->toBeNull();
    });

    it('detects ShouldQueue without an explicit queue', function (): void {
        $listener = extractListener('NotifyWarehouse.php');

        expect($listener->queued)->toBeTrue();
        expect($listener->queue)->toBeNull();
    });
});

describe('ListenerData — overriding an inferred pairing', function (): void {
    it('lets a declared mapping replace a type-hinted one', function (): void {
        $listener = extractListener('SendOrderConfirmation.php')
            ->withEvent('App\\Events\\OrderShipped', ListenerSource::Declared);

        expect($listener->handles)->toBe('App\\Events\\OrderShipped');
        expect($listener->source)->toBe(ListenerSource::Declared);
    });

    it('does not let a weaker source overwrite a stronger one', function (): void {
        // A later type-hint reading must not downgrade what a provider
        // stated outright.
        $listener = extractListener('SendOrderConfirmation.php')
            ->withEvent('App\\Events\\OrderShipped', ListenerSource::Declared)
            ->withEvent('App\\Events\\OrderPlaced', ListenerSource::TypeHint);

        expect($listener->handles)->toBe('App\\Events\\OrderShipped');
        expect($listener->source)->toBe(ListenerSource::Declared);
    });

    it('keeps everything else about the listener intact', function (): void {
        $listener = extractListener('SendOrderConfirmation.php')
            ->withEvent('App\\Events\\OrderShipped', ListenerSource::Declared);

        expect($listener->queued)->toBeTrue();
        expect($listener->queue)->toBe('emails');
        expect($listener->fqcn)->toBe('App\\Listeners\\SendOrderConfirmation');
    });
});
