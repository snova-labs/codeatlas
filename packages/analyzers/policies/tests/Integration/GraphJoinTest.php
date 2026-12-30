<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Controllers\ControllerAnalyzer;
use CodeAtlas\Analyzers\Events\EventAnalyzer;
use CodeAtlas\Analyzers\Jobs\JobAnalyzer;
use CodeAtlas\Analyzers\Middleware\MiddlewareAnalyzer;
use CodeAtlas\Analyzers\Models\ModelAnalyzer;
use CodeAtlas\Analyzers\Policies\PolicyAnalyzer;
use CodeAtlas\Analyzers\Repositories\RepositoryAnalyzer;
use CodeAtlas\Analyzers\Routes\RouteAnalyzer;
use CodeAtlas\Analyzers\Services\ServiceAnalyzer;
use CodeAtlas\Contracts\Graph\Graph;
use CodeAtlas\Contracts\Graph\Node;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

/**
 * Nine analyzers over one app, none importing another.
 *
 * Run over the UI demo app, which none of the nine was written against.
 */
function nineAnalyzerGraph(): Graph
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
        new PolicyAnalyzer($parser),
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

describe('nine analyzers over one app', function (): void {
    it('resolves every policy and gate endpoint to a real node', function (): void {
        $graph = nineAnalyzerGraph();
        $seen = 0;

        foreach ($graph->edges() as $edge) {
            foreach ([$edge->source(), $edge->target()] as $endpoint) {
                if (!str_starts_with($endpoint, 'policy::') && !str_starts_with($endpoint, 'gate::')) {
                    continue;
                }

                $seen++;
                expect($graph->hasNode($endpoint))->toBeTrue();
            }
        }

        // Guard against the assertion passing because there were none.
        expect($seen)->toBeGreaterThan(0);
    });

    it('leaves no dangling endpoint of any kind', function (): void {
        $graph = nineAnalyzerGraph();
        $dangling = [];

        foreach ($graph->edges() as $edge) {
            foreach ([$edge->source(), $edge->target()] as $endpoint) {
                if (!$graph->hasNode($endpoint)) {
                    $dangling[$endpoint] = true;
                }
            }
        }

        expect(array_keys($dangling))->toBe([]);
    });

    it('runs route to controller to policy to model, across four analyzers', function (): void {
        // No analyzer here owns more than its own link: the route analyzer
        // emits route→controller, the policy analyzer controller→policy and
        // policy→model. Only the node ID convention joins them.
        $graph = nineAnalyzerGraph();

        $controller = 'controller::App\\Http\\Controllers\\OrderController';
        $policy = 'policy::App\\Policies\\OrderPolicy';
        $model = 'model::App\\Models\\Order';

        $into = [];
        $outOf = [];

        foreach ($graph->edges() as $edge) {
            if ($edge->target() === $controller) {
                $into[] = $edge->source();
            }

            if ($edge->source() === $policy) {
                $outOf[] = $edge->target();
            }
        }

        expect($graph->hasNode($policy))->toBeTrue();
        expect($graph->hasNode($model))->toBeTrue();
        expect($into)->toContain('route::get::/orders');
        expect($outOf)->toContain($model);

        $toPolicy = array_filter(
            $graph->edges(),
            static fn($e): bool => $e->source() === $controller && $e->target() === $policy,
        );

        expect($toPolicy)->not->toBeEmpty();
    });

    it("matches the route analyzer's node IDs for a can: check", function (): void {
        // This analyzer builds `route::{verb}::{uri}` itself, because rule 2
        // forbids importing the route package. Nothing but this assertion
        // holds the two to the same convention: get it wrong and the edge
        // points at a node that does not exist.
        $graph = nineAnalyzerGraph();
        $fromRoutes = [];

        foreach ($graph->edges() as $edge) {
            if (str_starts_with($edge->source(), 'route::') && str_starts_with($edge->target(), 'policy::')) {
                $fromRoutes[] = $edge->source();
            }
        }

        expect($fromRoutes)->not->toBeEmpty();

        foreach ($fromRoutes as $source) {
            expect($graph->hasNode($source))->toBeTrue();
        }
    });

    it('finds a policy that only route middleware authorizes', function (): void {
        // The invoice policy is named by no class body in the demo app.
        $graph = nineAnalyzerGraph();
        $policy = $graph->findNode('policy::App\\Policies\\InvoicePolicy');

        expect($policy)->not->toBeNull();
        expect($policy?->tags())->not->toContain('never-checked');
        expect($policy?->metadata()['checked_by'])->toContain('web.php');
    });

    it('emits one node per ID across all nine analyzers', function (): void {
        $graph = nineAnalyzerGraph();
        $ids = array_map(static fn(Node $n): string => $n->id(), $graph->nodes());

        expect($ids)->toHaveCount(count(array_unique($ids)));
    });

    it('keeps the policy analyzer independent of every other analyzer', function (): void {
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
                expect($namespace)->toBe('CodeAtlas\\Analyzers\\Policies');
            }
        }
    });
});
