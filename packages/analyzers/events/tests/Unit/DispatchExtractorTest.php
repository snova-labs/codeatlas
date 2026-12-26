<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Events\DTOs\DispatchSite;
use CodeAtlas\Analyzers\Events\Enums\DispatchStyle;
use CodeAtlas\Analyzers\Events\Extraction\DispatchExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

/**
 * @return list<DispatchSite>
 */
function dispatchSites(string $code): array
{
    $path = tempnam(sys_get_temp_dir(), 'atlas') . '.php';
    file_put_contents($path, $code);

    try {
        $parsed = (new PhpParser())->parse($path);
        assert($parsed instanceof ParsedFile);

        return (new DispatchExtractor($parsed))->extract();
    } finally {
        @unlink($path);
    }
}

function wrapped(string $body): string
{
    return <<<PHP
        <?php
        namespace App\Services;
        use App\Events\OrderPlaced;
        use Illuminate\Support\Facades\Event;
        class OrderService {
            public function place(): void { {$body} }
        }
        PHP;
}

describe('DispatchExtractor — the four dispatch forms', function (): void {
    it('reads the event() helper', function (): void {
        $sites = dispatchSites(wrapped('event(new OrderPlaced($order));'));

        expect($sites)->toHaveCount(1);
        expect($sites[0]->event)->toBe('App\\Events\\OrderPlaced');
        expect($sites[0]->style)->toBe(DispatchStyle::Helper);
    });

    it('reads the static form, where the event dispatches itself', function (): void {
        $sites = dispatchSites(wrapped('OrderPlaced::dispatch($order);'));

        expect($sites)->toHaveCount(1);
        expect($sites[0]->event)->toBe('App\\Events\\OrderPlaced');
        expect($sites[0]->style)->toBe(DispatchStyle::Static_);
    });

    it('reads the Event facade', function (): void {
        $sites = dispatchSites(wrapped('Event::dispatch(new OrderPlaced($order));'));

        expect($sites)->toHaveCount(1);
        expect($sites[0]->event)->toBe('App\\Events\\OrderPlaced');
        expect($sites[0]->style)->toBe(DispatchStyle::Facade);
    });

    it('reads an injected dispatcher', function (): void {
        $sites = dispatchSites(wrapped('$this->events->dispatch(new OrderPlaced($order));'));

        expect($sites)->toHaveCount(1);
        expect($sites[0]->event)->toBe('App\\Events\\OrderPlaced');
        expect($sites[0]->style)->toBe(DispatchStyle::Instance);
    });

    it('does not read the facade as an event dispatching itself', function (): void {
        // Event::dispatch() must not produce an event called
        // Illuminate\Support\Facades\Event.
        $sites = dispatchSites(wrapped('Event::dispatch(new OrderPlaced($order));'));

        expect($sites[0]->event)->not->toContain('Facades');
    });
});

describe('DispatchExtractor — what it refuses to guess', function (): void {
    it('skips a dispatch whose event is a variable', function (): void {
        // Naming the class would mean tracking the assignment, which is
        // an inference this analyzer does not make.
        expect(dispatchSites(wrapped('$this->events->dispatch($event);')))->toBe([]);
    });

    it('skips the helper called with a variable', function (): void {
        expect(dispatchSites(wrapped('event($somethingElse);')))->toBe([]);
    });

    it('ignores a method named dispatch that is not a dispatcher', function (): void {
        expect(dispatchSites(wrapped('$this->courier->dispatch($parcel);')))->toBe([]);
    });

    it('ignores an unrelated function call', function (): void {
        expect(dispatchSites(wrapped('report(new OrderPlaced($order));')))->toBe([]);
    });
});

describe('DispatchExtractor — attribution', function (): void {
    it('attributes a site to the class and method it sits in', function (): void {
        $sites = dispatchSites(wrapped('event(new OrderPlaced($order));'));

        expect($sites[0]->class)->toBe('App\\Services\\OrderService');
        expect($sites[0]->method)->toBe('place');
        expect($sites[0]->origin())->toBe('App\\Services\\OrderService::place');
        expect($sites[0]->line)->toBeGreaterThan(0);
    });

    it('finds the event past a leading argument', function (): void {
        // dispatchIf() puts the condition first, so reading only the
        // first argument would miss the event entirely.
        $sites = dispatchSites(wrapped('OrderPlaced::dispatchIf($ready, $order);'));

        expect($sites)->toHaveCount(1);
        expect($sites[0]->event)->toBe('App\\Events\\OrderPlaced');
    });

    it('records every site in a method, not just the first', function (): void {
        $sites = dispatchSites(wrapped('event(new OrderPlaced($a)); event(new \App\Events\Other($b));'));

        expect($sites)->toHaveCount(2);
        expect(array_map(static fn(DispatchSite $s): string => $s->event, $sites))
            ->toBe(['App\\Events\\OrderPlaced', 'App\\Events\\Other']);
    });

    it('finds nothing in a class that dispatches nothing', function (): void {
        expect(dispatchSites(wrapped('return 1;')))->toBe([]);
    });
});
