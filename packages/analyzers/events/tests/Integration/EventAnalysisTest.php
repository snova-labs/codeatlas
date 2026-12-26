<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Events\EventAnalyzer;
use CodeAtlas\Contracts\Enums\EdgeType;
use CodeAtlas\Contracts\Enums\NodeType;
use CodeAtlas\Contracts\Graph\Edge;
use CodeAtlas\Contracts\Graph\Node;
use CodeAtlas\Contracts\ValueObjects\AnalysisResult;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

function eventAnalysis(): AnalysisResult
{
    static $result = null;

    if ($result === null) {
        $context = Scanner::default()->scan(__DIR__ . '/../Fixtures/app-events');
        $result = (new EventAnalyzer(new PhpParser()))->analyze($context);
    }

    return $result;
}

function eventNode(string $fqcn): ?Node
{
    foreach (eventAnalysis()->nodes as $node) {
        if ($node->id() === 'event::' . $fqcn) {
            return $node;
        }
    }

    return null;
}

function listenerNode(string $fqcn): ?Node
{
    foreach (eventAnalysis()->nodes as $node) {
        if ($node->id() === 'listener::' . $fqcn) {
            return $node;
        }
    }

    return null;
}

/**
 * @return list<Edge>
 */
function edgesOfType(EdgeType $type): array
{
    return array_values(array_filter(
        eventAnalysis()->edges,
        static fn(Edge $e): bool => $e->type() === $type,
    ));
}

describe('EventAnalyzer — result shape', function (): void {
    it('names itself as the events analyzer', function (): void {
        expect(eventAnalysis()->analyzer)->toBe('events');
    });

    it('declares the node types it produces', function (): void {
        expect((new EventAnalyzer(new PhpParser()))->supportedNodeTypes())
            ->toBe([NodeType::Event, NodeType::Listener]);
    });

    it('parses the fixture app without errors', function (): void {
        expect(eventAnalysis()->errors)->toBe([]);
    });

    it('counts each file once, however many passes read it', function (): void {
        // Events and listeners are read for their own shape and again
        // for the dispatch sites inside them.
        expect(eventAnalysis()->metadata['files_analyzed'])->toBe(14);
        expect(eventAnalysis()->metadata['files_skipped'])->toBe(0);
    });

    it('reports what it found', function (): void {
        $metadata = eventAnalysis()->metadata;

        expect($metadata['events'])->toBe(5);
        expect($metadata['listeners'])->toBe(5);
        expect($metadata['dispatch_sites'])->toBe(7);
        expect($metadata['broadcast_events'])->toBe(1);
    });
});

describe('EventAnalyzer — event nodes', function (): void {
    it('emits a real node for every event class', function (): void {
        foreach (['OrderPlaced', 'OrderShipped', 'InvoiceIssued', 'StockDepleted', 'CacheCleared'] as $name) {
            expect(eventNode('App\\Events\\' . $name))->not->toBeNull();
        }
    });

    it('gives an event the ID other analyzers already dispatch to', function (): void {
        // The whole point of the sprint: event:: stops being a
        // placeholder the UI synthesizes from an edge.
        $node = eventNode('App\\Events\\OrderPlaced');

        expect($node?->type())->toBe(NodeType::Event);
        expect($node?->metadata()['referenced_only'])->toBeFalse();
        expect($node?->file())->not->toBeNull();
    });

    it('carries the payload in metadata', function (): void {
        $properties = eventNode('App\\Events\\OrderPlaced')?->metadata()['properties'];

        expect($properties)->toBe([
            ['name' => 'order', 'type' => 'App\\Models\\Order'],
            ['name' => 'reference', 'type' => 'string'],
        ]);
    });

    it('tags a broadcast event', function (): void {
        expect(eventNode('App\\Events\\OrderShipped')?->tags())->toContain('broadcast');
        expect(eventNode('App\\Events\\OrderShipped')?->metadata()['implements_should_broadcast'])->toBeTrue();
    });

    it('tags an event nothing listens to', function (): void {
        expect(eventNode('App\\Events\\InvoiceIssued')?->tags())->toContain('no-listeners');
        expect(eventNode('App\\Events\\OrderPlaced')?->tags())->not->toContain('no-listeners');
    });

    it('tags an event nothing dispatches', function (): void {
        // Either it fires from somewhere static analysis cannot follow,
        // or it is dead. Both are worth seeing.
        expect(eventNode('App\\Events\\StockDepleted')?->tags())->toContain('never-dispatched');
        expect(eventNode('App\\Events\\OrderPlaced')?->tags())->not->toContain('never-dispatched');
    });

    it('lists where an event is dispatched from', function (): void {
        // Three routes to the same event, found three different ways:
        // an event() helper, a model's $dispatchesEvents declaration,
        // and an injected dispatcher.
        expect(eventNode('App\\Events\\OrderPlaced')?->metadata()['dispatched_by'])->toBe([
            'App\\Services\\OrderService::place',
            'App\\Models\\Order::created',
            'App\\Jobs\\SettleOrder::handle',
        ]);
    });

    it('counts a model declaration as a dispatch, not as a dead event', function (): void {
        // Without reading $dispatchesEvents the analyzer would tag this
        // never-dispatched while the graph beside it showed the model
        // dispatching it.
        expect(eventNode('App\\Events\\OrderPlaced')?->tags())->not->toContain('never-dispatched');
    });

    it('leaves the model analyzer to own the model dispatch edge', function (): void {
        // Both packages read the same declaration; only one emits the
        // edge, or Edge::make would build the same ID twice.
        $sources = [];

        foreach (edgesOfType(EdgeType::Dispatches) as $edge) {
            $sources[] = $edge->source();
        }

        expect($sources)->not->toContain('model::App\\Models\\Order');
    });
});

describe('EventAnalyzer — listener nodes', function (): void {
    it('emits a node per listener class', function (): void {
        foreach (['SendOrderConfirmation', 'RecordOrderMetrics', 'NotifyWarehouse', 'TrackShipment', 'LogRawPayload'] as $name) {
            expect(listenerNode('App\\Listeners\\' . $name))->not->toBeNull();
        }
    });

    it('tags a queued listener and records its queue', function (): void {
        $node = listenerNode('App\\Listeners\\SendOrderConfirmation');

        expect($node?->tags())->toContain('queued');
        expect($node?->metadata()['queue'])->toBe('emails');
        expect($node?->metadata()['connection'])->toBe('redis');
    });

    it('tags a pairing that was inferred rather than declared', function (): void {
        expect(listenerNode('App\\Listeners\\SendOrderConfirmation')?->tags())->toContain('listener-inferred');
        expect(listenerNode('App\\Listeners\\RecordOrderMetrics')?->tags())->not->toContain('listener-inferred');
    });

    it('lets the provider wire a listener that type-hints nothing', function (): void {
        // TrackShipment's handle() has no type at all; only the $listen
        // array can say what it handles.
        $node = listenerNode('App\\Listeners\\TrackShipment');

        expect($node?->metadata()['handles'])->toBe('App\\Events\\OrderShipped');
        expect($node?->metadata()['source'])->toBe('declared');
        expect($node?->tags())->not->toContain('unwired');
    });

    it('lets an Event::listen call wire a listener taking a builtin', function (): void {
        $node = listenerNode('App\\Listeners\\LogRawPayload');

        expect($node?->metadata()['handles'])->toBe('App\\Events\\OrderShipped');
        expect($node?->metadata()['source'])->toBe('runtime');
    });
});

describe('EventAnalyzer — edges', function (): void {
    it('points listens_to from listener to event, as the schema fixes it', function (): void {
        $edges = edgesOfType(EdgeType::ListensTo);

        expect($edges)->not->toBeEmpty();
        foreach ($edges as $edge) {
            expect($edge->source())->toStartWith('listener::');
            expect($edge->target())->toStartWith('event::');
        }
    });

    it('emits one listens_to edge per wired listener', function (): void {
        // Five listeners, all wired by one route or another.
        expect(edgesOfType(EdgeType::ListensTo))->toHaveCount(5);
    });

    it('points dispatches from the dispatching class to the event', function (): void {
        $targets = [];

        foreach (edgesOfType(EdgeType::Dispatches) as $edge) {
            $targets[$edge->source()][] = $edge->target();
        }

        expect($targets['service::App\\Services\\OrderService'] ?? [])
            ->toContain('event::App\\Events\\OrderPlaced')
            ->toContain('event::App\\Events\\OrderShipped')
            ->toContain('event::App\\Events\\InvoiceIssued');
        expect($targets['job::App\\Jobs\\SettleOrder'] ?? [])
            ->toBe(['event::App\\Events\\OrderPlaced']);
    });

    it('emits one dispatches edge per class, not per call site', function (): void {
        // OrderService dispatches OrderShipped from two methods. Edge
        // identity is source + target + type, so two edges would collapse
        // into one and silently lose a label.
        $shipped = array_values(array_filter(
            edgesOfType(EdgeType::Dispatches),
            static fn(Edge $e): bool => $e->target() === 'event::App\\Events\\OrderShipped',
        ));

        expect($shipped)->toHaveCount(1);
        expect($shipped[0]->metadata()['methods'])->toBe(['ship', 'reship']);
        expect($shipped[0]->label())->toBe('dispatches');
    });

    it('labels a single-method dispatcher with that method', function (): void {
        $placed = array_values(array_filter(
            edgesOfType(EdgeType::Dispatches),
            static fn(Edge $e): bool => $e->source() === 'job::App\\Jobs\\SettleOrder',
        ));

        expect($placed[0]->label())->toBe('handle()');
    });

    it('emits no edge for a listener nothing wired', function (): void {
        $sources = array_map(
            static fn(Edge $e): string => $e->source(),
            edgesOfType(EdgeType::ListensTo),
        );

        expect(eventAnalysis()->metadata['listeners_unwired'])->toBe(0);
        expect($sources)->toHaveCount(count(array_unique($sources)));
    });
});

describe('EventAnalyzer — graph hygiene', function (): void {
    it('emits each node ID exactly once', function (): void {
        // JsonExporter writes an analyzer's nodes straight through, so a
        // duplicate emitted here reaches the JSON contract.
        $ids = array_map(static fn(Node $n): string => $n->id(), eventAnalysis()->nodes);

        expect($ids)->toHaveCount(count(array_unique($ids)));
    });

    it('emits each edge ID exactly once', function (): void {
        $ids = array_map(static fn(Edge $e): string => $e->id(), eventAnalysis()->edges);

        expect($ids)->toHaveCount(count(array_unique($ids)));
    });

    it('lands every listens_to edge on a node it emitted', function (): void {
        $ids = array_map(static fn(Node $n): string => $n->id(), eventAnalysis()->nodes);

        foreach (edgesOfType(EdgeType::ListensTo) as $edge) {
            expect($ids)->toContain($edge->source());
            expect($ids)->toContain($edge->target());
        }
    });

    it('invents no node for a class another analyzer owns', function (): void {
        // The dispatches edges point at service:: and job:: IDs; those
        // nodes belong to their own analyzers, not to this one.
        foreach (eventAnalysis()->nodes as $node) {
            expect($node->id())->toMatch('/^(event|listener)::/');
        }
    });
});
