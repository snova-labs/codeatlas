<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Controllers\ControllerAnalyzer;
use CodeAtlas\Analyzers\Middleware\MiddlewareAnalyzer;
use CodeAtlas\Analyzers\Repositories\RepositoryAnalyzer;
use CodeAtlas\Analyzers\Routes\RouteAnalyzer;
use CodeAtlas\Analyzers\Services\ServiceAnalyzer;
use CodeAtlas\Contracts\Enums\EdgeType;
use CodeAtlas\Contracts\Enums\NodeType;
use CodeAtlas\Contracts\Graph\Graph;
use CodeAtlas\Contracts\ValueObjects\AnalysisResult;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

function repositoryFixture(): string
{
    return __DIR__ . '/../Fixtures/app-repositories';
}

function analyzeRepositories(): AnalysisResult
{
    return (new RepositoryAnalyzer(new PhpParser()))->analyze(Scanner::default()->scan(repositoryFixture()));
}

/**
 * @return array<string, list<CodeAtlas\Contracts\Graph\EdgeInterface>>
 */
function repositoryEdgesByType(): array
{
    $byType = [];

    foreach (analyzeRepositories()->edges as $edge) {
        $byType[$edge->type()->value][] = $edge;
    }

    return $byType;
}

function repositoryNode(string $fqcn): CodeAtlas\Contracts\Graph\NodeInterface
{
    foreach (analyzeRepositories()->nodes as $node) {
        if ($node->id() === 'repository::' . $fqcn) {
            return $node;
        }
    }

    throw new RuntimeException("No node for {$fqcn}");
}

describe('RepositoryAnalyzer — nodes', function (): void {
    it('produces a repository node per class with a schema-conformant ID', function (): void {
        $result = analyzeRepositories();
        $ids = array_map(fn($n): string => $n->id(), $result->nodes);

        expect($result->errors)->toBe([]);
        expect($ids)->toContain(
            'repository::App\\Repositories\\OrderRepository',
            'repository::App\\Repositories\\StatsRepository',
        );
    });

    it('counts repositories without counting the interface and trait nodes it emits', function (): void {
        $result = analyzeRepositories();

        $repositories = array_filter(
            $result->nodes,
            fn($n): bool => str_starts_with($n->id(), 'repository::'),
        );

        expect($result->metadata['repositories'])->toBe(count($repositories));
    });

    it('reports how many models it could infer, not how many it hoped to', function (): void {
        // Four of the seven fixtures expose a model; three genuinely do not.
        expect(analyzeRepositories()->metadata['models_inferred'])->toBe(4);
    });

    it('counts the query methods it found', function (): void {
        expect(analyzeRepositories()->metadata['query_methods'])->toBe(5);
    });

    it('reads the bindings from the service provider', function (): void {
        expect(analyzeRepositories()->metadata['bindings'])->toBe(1);
    });

    it('tags a repository by what is actually known about it', function (): void {
        expect(repositoryNode('App\\Repositories\\OrderRepository')->toArray()['tags'])
            ->toContain('bound', 'has-model');
    });

    it('tags an inferred model so a consumer can present it tentatively', function (): void {
        expect(repositoryNode('App\\Repositories\\AuditRepository')->toArray()['tags'])
            ->toContain('model-inferred');
    });

    it('does not tag a declared model as inferred', function (): void {
        expect(repositoryNode('App\\Repositories\\OrderRepository')->toArray()['tags'])
            ->not->toContain('model-inferred');
    });

    it('carries the model and its provenance into node metadata', function (): void {
        $metadata = repositoryNode('App\\Repositories\\OrderRepository')->toArray()['metadata'];

        expect($metadata['model'])->toBe('App\\Models\\Order');
        expect($metadata['model_source'])->toBe('constructor');
    });
});

describe('RepositoryAnalyzer — edges', function (): void {
    it('emits a DependsOn edge to the inferred model', function (): void {
        $targets = array_map(fn($e): string => $e->target(), repositoryEdgesByType()['depends_on']);

        expect($targets)->toContain(
            'model::App\\Models\\Order',
            'model::App\\Models\\Customer',
            'model::App\\Models\\Invoice',
            'model::App\\Models\\Audit',
        );
    });

    it('carries model_source in the edge metadata, not just the node', function (): void {
        foreach (repositoryEdgesByType()['depends_on'] as $edge) {
            if ($edge->target() === 'model::App\\Models\\Audit') {
                expect($edge->toArray()['metadata'])->toBe([
                    'model_source' => 'return_type',
                    'declared' => false,
                ]);
            }
        }
    });

    it('labels an inferred model edge differently from a declared one', function (): void {
        $labels = [];

        foreach (repositoryEdgesByType()['depends_on'] as $edge) {
            $labels[$edge->target()] = $edge->toArray()['label'];
        }

        expect($labels['model::App\\Models\\Order'])->toBe('model');
        expect($labels['model::App\\Models\\Audit'])->toBe('model (inferred)');
    });

    it('emits no model edge for a repository whose model cannot be inferred', function (): void {
        foreach (repositoryEdgesByType()['depends_on'] as $edge) {
            expect($edge->source())->not->toBe('repository::App\\Repositories\\StatsRepository');
        }
    });

    it('emits DependsOn edges to other repositories by namespace convention', function (): void {
        $targets = array_map(fn($e): string => $e->target(), repositoryEdgesByType()['depends_on']);

        expect($targets)->toContain('repository::App\\Repositories\\AuditRepository');
    });

    it('does not duplicate the model as an ordinary dependency edge', function (): void {
        // Order is both the inferred model and a constructor dependency;
        // it gets the provenance-carrying edge, not two edges.
        $edges = array_filter(
            repositoryEdgesByType()['depends_on'],
            fn($e): bool => $e->source() === 'repository::App\\Repositories\\OrderRepository'
                && $e->target() === 'model::App\\Models\\Order',
        );

        expect($edges)->toHaveCount(1);
    });

    it('emits Calls edges to the models it queries statically', function (): void {
        $targets = array_map(fn($e): string => $e->target(), repositoryEdgesByType()['calls']);

        expect($targets)->toContain('model::App\\Models\\Invoice', 'model::App\\Models\\Order');
    });

    it('targets interface:: and trait:: for hierarchy edges', function (): void {
        $byType = repositoryEdgesByType();

        expect($byType['implements'][0]->target())->toStartWith('interface::');
        expect($byType['uses_trait'][0]->target())->toStartWith('trait::');
        expect($byType['extends'][0]->target())
            ->toBe('repository::App\\Repositories\\AbstractRepository');
    });

    it('emits a real node for every interface and trait it references', function (): void {
        $result = analyzeRepositories();
        $ids = array_map(fn($n): string => $n->id(), $result->nodes);

        foreach ($result->edges as $edge) {
            if ($edge->type() === EdgeType::Implements || $edge->type() === EdgeType::UsesTrait) {
                expect($ids)->toContain($edge->target());
            }
        }
    });

    it('gives every edge a unique ID, so none collapses in the merged graph', function (): void {
        $ids = array_map(fn($e): string => $e->id(), analyzeRepositories()->edges);

        expect($ids)->toHaveCount(count(array_unique($ids)));
    });
});

describe('RepositoryAnalyzer — the five-analyzer join', function (): void {
    it('closes the request path from route to repository', function (): void {
        $context = Scanner::default()->scan(repositoryFixture());
        $parser = new PhpParser();
        $graph = new Graph();

        foreach ([
            (new RouteAnalyzer($parser))->analyze($context),
            (new MiddlewareAnalyzer($parser))->analyze($context),
            (new ControllerAnalyzer($parser))->analyze($context),
            (new ServiceAnalyzer($parser))->analyze($context),
            (new RepositoryAnalyzer($parser))->analyze($context),
        ] as $result) {
            foreach ($result->nodes as $node) {
                $graph->addNode($node);
            }

            foreach ($result->edges as $edge) {
                $graph->addEdge($edge);
            }
        }

        // Five analyzers, none importing another, agreeing only on the
        // node ID convention.
        expect($graph->hasNode('route::get::/orders'))->toBeTrue();
        expect($graph->hasNode('middleware::auth'))->toBeTrue();
        expect($graph->hasNode('controller::App\\Http\\Controllers\\OrderController'))->toBeTrue();
        expect($graph->hasNode('service::App\\Services\\OrderService'))->toBeTrue();
        expect($graph->hasNode('repository::App\\Repositories\\OrderRepository'))->toBeTrue();
    });

    it('leaves model:: as the only unresolved endpoint, awaiting its own analyzer', function (): void {
        $context = Scanner::default()->scan(repositoryFixture());
        $parser = new PhpParser();
        $graph = new Graph();

        foreach ([
            (new RouteAnalyzer($parser))->analyze($context),
            (new MiddlewareAnalyzer($parser))->analyze($context),
            (new ControllerAnalyzer($parser))->analyze($context),
            (new ServiceAnalyzer($parser))->analyze($context),
            (new RepositoryAnalyzer($parser))->analyze($context),
        ] as $result) {
            foreach ($result->nodes as $node) {
                $graph->addNode($node);
            }

            foreach ($result->edges as $edge) {
                $graph->addEdge($edge);
            }
        }

        $unresolved = [];

        foreach ($graph->edges() as $edge) {
            foreach ([$edge->source(), $edge->target()] as $endpoint) {
                if (!$graph->hasNode($endpoint)) {
                    $unresolved[$endpoint] = true;
                }
            }
        }

        // repository:: endpoints resolved for the first time in this PR.
        // Every remaining gap is a model, which v0.4.0 fills.
        foreach (array_keys($unresolved) as $endpoint) {
            expect($endpoint)->toStartWith('model::');
        }

        expect($unresolved)->not->toBe([]);
    });

    it('declares the node types it actually emits', function (): void {
        $analyzer = new RepositoryAnalyzer(new PhpParser());

        expect($analyzer->supportedNodeTypes())->toBe([
            NodeType::Repository,
            NodeType::Interface,
            NodeType::Trait,
        ]);
        expect($analyzer->name())->toBe('repositories');
    });
});

describe('RepositoryAnalyzer — fault isolation', function (): void {
    it('reports a malformed repository as a warning and keeps going', function (): void {
        $tmp = sys_get_temp_dir() . '/repo-test-' . uniqid();
        mkdir($tmp . '/app/Repositories', 0777, true);
        file_put_contents($tmp . '/composer.json', '{"name":"t/t","require":{"laravel/framework":"^11.0"}}');
        touch($tmp . '/artisan');
        file_put_contents($tmp . '/app/Repositories/Ok.php', "<?php\nnamespace App\\Repositories;\nclass Ok {}\n");
        file_put_contents($tmp . '/app/Repositories/Broken.php', "<?php\nclass Broken { public function x() { return }\n");

        $result = (new RepositoryAnalyzer(new PhpParser()))->analyze(Scanner::default()->scan($tmp));

        expect($result->errors)->toHaveCount(1);
        expect($result->errors[0]->severity->value)->toBe('warning');
        expect($result->metadata['files_skipped'])->toBe(1);
        expect(array_map(fn($n): string => $n->id(), $result->nodes))
            ->toContain('repository::App\\Repositories\\Ok');

        array_map('unlink', (array) glob($tmp . '/app/Repositories/*.php'));
        unlink($tmp . '/composer.json');
        unlink($tmp . '/artisan');
    });
});
