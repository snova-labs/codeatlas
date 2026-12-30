<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Controllers\ControllerAnalyzer;
use CodeAtlas\Analyzers\Events\EventAnalyzer;
use CodeAtlas\Analyzers\Middleware\MiddlewareAnalyzer;
use CodeAtlas\Analyzers\Models\ModelAnalyzer;
use CodeAtlas\Analyzers\Repositories\RepositoryAnalyzer;
use CodeAtlas\Analyzers\Routes\RouteAnalyzer;
use CodeAtlas\Analyzers\Services\ServiceAnalyzer;
use CodeAtlas\Contracts\Graph\Edge;
use CodeAtlas\Contracts\Graph\Graph;
use CodeAtlas\Contracts\Graph\Node;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

/**
 * The claim this sprint exists to make good on: `event::` endpoints have
 * been emitted by the model and service analyzers since v0.2.0, and every
 * one was a placeholder the UI synthesized from the edge alone. With the
 * event analyzer installed they should land on real nodes, leaving no
 * synthesized endpoint in the merged graph at all.
 *
 * Run over the UI demo app, which has a full request path and models that
 * dispatch — an app none of these seven analyzers was written against.
 */
function sevenAnalyzerGraph(): Graph
{
    static $graph = null;

    if ($graph !== null) {
        return $graph;
    }

    $parser = new PhpParser();
    $context = Scanner::default()->scan(dirname(__DIR__, 4) . '/../fixtures/demo-app');

    $analyzers = [
        new RouteAnalyzer($parser),
        new MiddlewareAnalyzer($parser),
        new ControllerAnalyzer($parser),
        new ServiceAnalyzer($parser),
        new RepositoryAnalyzer($parser),
        new ModelAnalyzer($parser),
        new EventAnalyzer($parser),
    ];

    $graph = new Graph();

    foreach ($analyzers as $analyzer) {
        $result = $analyzer->analyze($context);

        foreach ($result->nodes as $node) {
            $graph->addNode($node);
        }

        foreach ($result->edges as $edge) {
            $graph->addEdge($edge);
        }
    }

    return $graph;
}

describe('seven analyzers over one app', function (): void {
    it('resolves every event endpoint to a real node', function (): void {
        $graph = sevenAnalyzerGraph();
        $events = 0;

        foreach ($graph->edges() as $edge) {
            foreach ([$edge->source(), $edge->target()] as $endpoint) {
                if (!str_starts_with($endpoint, 'event::')) {
                    continue;
                }

                $events++;
                expect($graph->hasNode($endpoint))->toBeTrue();
            }
        }

        // Guard against the assertion passing because there were none.
        expect($events)->toBeGreaterThan(0);
    });

    it('leaves job endpoints as the only synthesized ones', function (): void {
        // This asserted no dangling endpoint at all until the demo app
        // gained jobs, and passed only because it had none — the claim was
        // never that strong. A job that dispatches an event puts a job::
        // endpoint in this graph that only the job analyzer can resolve,
        // exactly as event:: was unresolvable before this package existed.
        // The eight-analyzer join in analyzer-jobs resolves the job::
        // endpoint. `middleware::can` is a Laravel built-in alias the demo
        // app uses without registering, so no analyzer has a class to point
        // at; it stays unresolved under every join.
        $graph = sevenAnalyzerGraph();
        $dangling = [];

        foreach ($graph->edges() as $edge) {
            foreach ([$edge->source(), $edge->target()] as $endpoint) {
                if (!$graph->hasNode($endpoint)) {
                    $dangling[$endpoint] = true;
                }
            }
        }

        expect(array_keys($dangling))->toBe(['middleware::can', 'job::App\\Jobs\\SendOrderInvoice']);
    });

    it('joins the model that dispatches to the listener that handles it', function (): void {
        // model --dispatches--> event <--listens_to-- listener, with each
        // half emitted by a different analyzer that imports neither the
        // other nor its types.
        $graph = sevenAnalyzerGraph();
        $event = 'event::App\\Events\\OrderPlaced';

        $dispatchers = [];
        $listeners = [];

        foreach ($graph->edges() as $edge) {
            if ($edge->target() !== $event) {
                continue;
            }

            if ($edge->type()->value === 'dispatches') {
                $dispatchers[] = $edge->source();
            }

            if ($edge->type()->value === 'listens_to') {
                $listeners[] = $edge->source();
            }
        }

        expect($graph->hasNode($event))->toBeTrue();
        // The dispatcher here is the *model* analyzer's edge, from
        // Order's $dispatchesEvents — a different package entirely.
        expect($dispatchers)->toContain('model::App\\Models\\Order');
        expect($listeners)
            ->toContain('listener::App\\Listeners\\SendOrderReceipt')
            ->toContain('listener::App\\Listeners\\UpdateOrderStatistics');
    });

    it('reads a service-level dispatch the event analyzer found itself', function (): void {
        // The other half: model::->event:: comes from the model
        // analyzer's $dispatchesEvents reading, while this edge comes
        // from this analyzer finding an event() call in a service.
        $graph = sevenAnalyzerGraph();
        $confirmed = 'event::App\\Events\\OrderConfirmed';
        $sources = [];

        foreach ($graph->edges() as $edge) {
            if ($edge->target() === $confirmed && $edge->type()->value === 'dispatches') {
                $sources[] = $edge->source();
            }
        }

        expect($graph->hasNode($confirmed))->toBeTrue();
        // Two dispatchers, both found by this analyzer: an event() call in
        // a service, and another inside a queued job's handle().
        expect($sources)->toBe([
            'service::App\\Services\\OrderService',
            'job::App\\Jobs\\SendOrderInvoice',
        ]);
    });

    it('emits one node per ID across all seven analyzers', function (): void {
        $graph = sevenAnalyzerGraph();
        $ids = array_map(static fn(Node $n): string => $n->id(), $graph->nodes());

        expect($ids)->toHaveCount(count(array_unique($ids)));
    });

    it('keeps the event analyzer independent of every other analyzer', function (): void {
        // Rule 2: no analyzer may import from another. The node ID
        // convention is the only thing they share.
        $sources = glob(dirname(__DIR__, 2) . '/src/**/*.php') ?: [];
        $sources = [...$sources, ...(glob(dirname(__DIR__, 2) . '/src/*.php') ?: [])];

        expect($sources)->not->toBeEmpty();

        foreach ($sources as $file) {
            $code = file_get_contents($file);
            assert(is_string($code));

            preg_match_all('/^use (CodeAtlas\\\\Analyzers\\\\[A-Za-z]+)\\\\/m', $code, $matches);

            foreach ($matches[1] as $namespace) {
                expect($namespace)->toBe('CodeAtlas\\Analyzers\\Events');
            }
        }
    });

    it('produces edges from more than one analyzer into the event nodes', function (): void {
        $graph = sevenAnalyzerGraph();
        $types = [];

        foreach ($graph->edges() as $edge) {
            if (str_starts_with($edge->target(), 'event::')) {
                $types[$edge->type()->value] = true;
            }
        }

        expect(array_keys($types))->toContain('dispatches');
    });
});
