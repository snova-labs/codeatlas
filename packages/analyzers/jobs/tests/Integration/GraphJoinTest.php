<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Controllers\ControllerAnalyzer;
use CodeAtlas\Analyzers\Events\EventAnalyzer;
use CodeAtlas\Analyzers\Jobs\JobAnalyzer;
use CodeAtlas\Analyzers\Middleware\MiddlewareAnalyzer;
use CodeAtlas\Analyzers\Models\ModelAnalyzer;
use CodeAtlas\Analyzers\Repositories\RepositoryAnalyzer;
use CodeAtlas\Analyzers\Routes\RouteAnalyzer;
use CodeAtlas\Analyzers\Services\ServiceAnalyzer;
use CodeAtlas\Contracts\Graph\Graph;
use CodeAtlas\Contracts\Graph\Node;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

/**
 * Eight analyzers over one app, none importing another.
 *
 * `job::` endpoints have been emitted by the event analyzer since v0.4.0,
 * where a job dispatches an event. With this analyzer installed they land
 * on real nodes, and the merged graph should still contain no endpoint
 * that no analyzer produced.
 *
 * Run over the UI demo app, which none of these eight was written against.
 */
function eightAnalyzerGraph(): Graph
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
        new JobAnalyzer($parser),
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

describe('eight analyzers over one app', function (): void {
    it('resolves every job endpoint to a real node', function (): void {
        $graph = eightAnalyzerGraph();
        $jobs = 0;

        foreach ($graph->edges() as $edge) {
            foreach ([$edge->source(), $edge->target()] as $endpoint) {
                if (!str_starts_with($endpoint, 'job::')) {
                    continue;
                }

                $jobs++;
                expect($graph->hasNode($endpoint))->toBeTrue();
            }
        }

        // Guard against the assertion passing because there were none.
        expect($jobs)->toBeGreaterThan(0);
    });

    it('leaves only a framework middleware alias unresolved', function (): void {
        // `can` is a Laravel built-in alias: the demo app authorizes a route
        // with it without registering it, so the middleware analyzer has no
        // class to point at. That is a true statement about the app, and the
        // only endpoint here that no analyzer produces.
        $graph = eightAnalyzerGraph();
        $dangling = [];

        foreach ($graph->edges() as $edge) {
            foreach ([$edge->source(), $edge->target()] as $endpoint) {
                if (!$graph->hasNode($endpoint)) {
                    $dangling[$endpoint] = true;
                }
            }
        }

        expect(array_keys($dangling))->toBe(['middleware::can']);
    });

    it('runs service to job to event, across three analyzers', function (): void {
        // The service analyzer owns no part of this: the job analyzer
        // emits service→job from a Bus::chain, and the event analyzer
        // emits job→event from an event() call inside the job. Only the
        // node ID convention connects them.
        $graph = eightAnalyzerGraph();
        $job = 'job::App\\Jobs\\SendOrderInvoice';

        $intoJob = [];
        $outOfJob = [];

        foreach ($graph->edges() as $edge) {
            if ($edge->target() === $job) {
                $intoJob[] = $edge->source();
            }

            if ($edge->source() === $job) {
                $outOfJob[] = $edge->target();
            }
        }

        expect($graph->hasNode($job))->toBeTrue();
        expect($intoJob)->toContain('service::App\\Services\\OrderService');
        expect($outOfJob)->toContain('event::App\\Events\\OrderConfirmed');
    });

    it('keeps the chain order in the merged graph', function (): void {
        $graph = eightAnalyzerGraph();
        $chained = [];

        foreach ($graph->edges() as $edge) {
            if (($edge->metadata()['chained'] ?? false) === true) {
                $chained[$edge->source()] = $edge->target();
            }
        }

        expect($chained['job::App\\Jobs\\SendOrderInvoice'] ?? null)
            ->toBe('job::App\\Jobs\\ReconcilePayment');
    });

    it('emits one node per ID across all eight analyzers', function (): void {
        $graph = eightAnalyzerGraph();
        $ids = array_map(static fn(Node $n): string => $n->id(), $graph->nodes());

        expect($ids)->toHaveCount(count(array_unique($ids)));
    });

    it('keeps the job analyzer independent of every other analyzer', function (): void {
        // Rule 2: no analyzer may import from another. The node ID
        // convention is the only thing they share.
        $sources = [
            ...(glob(dirname(__DIR__, 2) . '/src/*.php') ?: []),
            ...(glob(dirname(__DIR__, 2) . '/src/**/*.php') ?: []),
        ];

        expect($sources)->not->toBeEmpty();

        foreach ($sources as $file) {
            $code = file_get_contents($file);
            assert(is_string($code));

            preg_match_all('/^use (CodeAtlas\\\\Analyzers\\\\[A-Za-z]+)\\\\/m', $code, $matches);

            foreach ($matches[1] as $namespace) {
                expect($namespace)->toBe('CodeAtlas\\Analyzers\\Jobs');
            }
        }
    });
});
