<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Controllers\ControllerAnalyzer;
use CodeAtlas\Analyzers\Middleware\MiddlewareAnalyzer;
use CodeAtlas\Analyzers\Models\ModelAnalyzer;
use CodeAtlas\Analyzers\Repositories\RepositoryAnalyzer;
use CodeAtlas\Analyzers\Routes\RouteAnalyzer;
use CodeAtlas\Analyzers\Services\ServiceAnalyzer;
use CodeAtlas\Contracts\Graph\Graph;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

/**
 * The claim this sprint exists to make good on: model:: endpoints have
 * been emitted by the controller, service and repository analyzers
 * since v0.2.0, and every one was a placeholder the UI synthesized from
 * the edge alone. They should now land on real nodes.
 *
 * Run over the repository analyzer's fixture app, which has models and
 * a full request path, so the join is tested against an app none of
 * these analyzers was written for.
 */
function joinedGraph(): Graph
{
    $context = Scanner::default()->scan(
        dirname(__DIR__, 3) . '/repositories/tests/Fixtures/app-repositories',
    );

    $parser = new PhpParser();
    $graph = new Graph();

    foreach ([
        new RouteAnalyzer($parser),
        new MiddlewareAnalyzer($parser),
        new ControllerAnalyzer($parser),
        new ServiceAnalyzer($parser),
        new RepositoryAnalyzer($parser),
        new ModelAnalyzer($parser),
    ] as $analyzer) {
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

describe('Six analyzers over one application', function (): void {
    it('merges into one graph', function (): void {
        $graph = joinedGraph();

        expect($graph->nodeCount())->toBeGreaterThan(0);
        expect($graph->edgeCount())->toBeGreaterThan(0);
    });

    /**
     * The headline: no analyzer imports another, and nothing
     * coordinates them. They agree only on the {type}::{qualifier}
     * convention — and that is enough for the edges to meet.
     */
    it('resolves the model endpoints the other analyzers emit', function (): void {
        $graph = joinedGraph();
        $modelTargets = [];

        foreach ($graph->edges() as $edge) {
            if (str_starts_with($edge->target(), 'model::')) {
                $modelTargets[] = $edge->target();
            }
        }

        expect($modelTargets)->not->toBe([]);

        foreach (array_unique($modelTargets) as $target) {
            expect($graph->hasNode($target))->toBeTrue();
        }
    });

    it('leaves no edge endpoint without a node, in either direction', function (): void {
        $graph = joinedGraph();
        $unresolved = [];

        foreach ($graph->edges() as $edge) {
            foreach ([$edge->source(), $edge->target()] as $endpoint) {
                if (!$graph->hasNode($endpoint)) {
                    $unresolved[] = $endpoint;
                }
            }
        }

        expect(array_values(array_unique($unresolved)))->toBe([]);
    });

    it('still reaches a model from a route, through the whole chain', function (): void {
        $graph = joinedGraph();

        $outgoing = [];

        foreach ($graph->edges() as $edge) {
            $outgoing[$edge->source()][] = $edge->target();
        }

        // Breadth-first from every route node.
        $seen = [];
        $queue = array_values(array_filter(
            array_map(static fn($node): string => $node->id(), $graph->nodes()),
            static fn(string $id): bool => str_starts_with($id, 'route::'),
        ));

        expect($queue)->not->toBe([]);

        while ($queue !== []) {
            $id = array_shift($queue);

            if (isset($seen[$id])) {
                continue;
            }

            $seen[$id] = true;

            foreach ($outgoing[$id] ?? [] as $next) {
                $queue[] = $next;
            }
        }

        $reachedModels = array_filter(
            array_keys($seen),
            static fn(string $id): bool => str_starts_with($id, 'model::'),
        );

        expect($reachedModels)->not->toBe([]);
    });

    it('does not duplicate a model node that two analyzers both reference', function (): void {
        $graph = joinedGraph();

        $ids = array_map(static fn($node): string => $node->id(), $graph->nodes());

        expect(count($ids))->toBe(count(array_unique($ids)));
    });

    /**
     * A model node merged from the real analyzer must keep its own
     * metadata, not be overwritten by a bare referenced-only node that
     * another analyzer emitted for the same ID.
     */
    it('keeps the analyzed metadata of a model other analyzers also name', function (): void {
        $graph = joinedGraph();

        $node = $graph->findNode('model::App\\Models\\Order');

        expect($node)->not->toBeNull();
        expect($node?->metadata())->toHaveKey('table');
        expect($node?->metadata()['table'])->toBe('orders');
    });
});

describe('Analyzer independence', function (): void {
    it('keeps the model analyzer free of imports from other analyzers', function (): void {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src'),
        );

        foreach ($files as $file) {
            if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $source = file_get_contents($file->getPathname());
            assert(is_string($source));

            preg_match_all('/^use (CodeAtlas\\\\Analyzers\\\\[^;]+);/m', $source, $matches);

            foreach ($matches[1] as $import) {
                expect($import)->toStartWith('CodeAtlas\\Analyzers\\Models\\');
            }
        }
    });
});
