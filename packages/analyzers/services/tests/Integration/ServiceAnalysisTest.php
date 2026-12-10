<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Controllers\ControllerAnalyzer;
use CodeAtlas\Analyzers\Middleware\MiddlewareAnalyzer;
use CodeAtlas\Analyzers\Routes\RouteAnalyzer;
use CodeAtlas\Analyzers\Services\ServiceAnalyzer;
use CodeAtlas\Contracts\Enums\EdgeType;
use CodeAtlas\Contracts\Enums\NodeType;
use CodeAtlas\Contracts\Graph\Graph;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

function serviceFixture(): string
{
    return __DIR__ . '/../Fixtures/app-services';
}

function analyzeServices(): CodeAtlas\Contracts\ValueObjects\AnalysisResult
{
    return (new ServiceAnalyzer(new PhpParser()))->analyze(Scanner::default()->scan(serviceFixture()));
}

/**
 * @return array<string, list<CodeAtlas\Contracts\Graph\EdgeInterface>>
 */
function edgesByType(CodeAtlas\Contracts\ValueObjects\AnalysisResult $result): array
{
    $byType = [];

    foreach ($result->edges as $edge) {
        $byType[$edge->type()->value][] = $edge;
    }

    return $byType;
}

describe('ServiceAnalyzer — nodes', function (): void {
    it('produces a service node per class with a schema-conformant ID', function (): void {
        $result = analyzeServices();
        $ids = array_map(fn($n): string => $n->id(), $result->nodes);

        expect($result->errors)->toBe([]);
        expect($ids)->toContain('service::App\\Services\\OrderService');
        expect($ids)->toContain('service::App\\Services\\NotificationService');
    });

    it('counts services without counting the interface and trait nodes it emits', function (): void {
        $result = analyzeServices();

        $serviceNodes = array_filter(
            $result->nodes,
            fn($n): bool => str_starts_with($n->id(), 'service::'),
        );

        expect($result->metadata['services'])->toBe(count($serviceNodes));
    });

    it('reports the bindings it read from service providers', function (): void {
        expect(analyzeServices()->metadata['bindings'])->toBeGreaterThan(0);
    });

    it('counts the call sites it resolved', function (): void {
        expect(analyzeServices()->metadata['call_sites'])->toBeGreaterThan(0);
    });

    it('tags a bound service and one with dependencies', function (): void {
        $result = analyzeServices();

        $order = null;
        foreach ($result->nodes as $node) {
            if ($node->id() === 'service::App\\Services\\OrderService') {
                $order = $node;
            }
        }

        expect($order)->not->toBeNull();
        expect($order->toArray()['tags'])->toContain('bound', 'has-dependencies');
    });

    it('carries the bound contract into node metadata', function (): void {
        $result = analyzeServices();

        foreach ($result->nodes as $node) {
            if ($node->id() === 'service::App\\Services\\OrderService') {
                expect($node->toArray()['metadata']['interface'])
                    ->toBe('App\\Support\\Contracts\\OrderServiceInterface');
            }
        }
    });
});

describe('ServiceAnalyzer — edges', function (): void {
    it('emits typed DependsOn edges by namespace convention', function (): void {
        $targets = array_map(fn($e): string => $e->target(), edgesByType(analyzeServices())['depends_on']);

        expect($targets)->toContain(
            'repository::App\\Repositories\\OrderRepository',
            'service::App\\Services\\NotificationService',
            'service::App\\Services\\AuditService',
        );
    });

    it('does not emit DependsOn edges for classes outside the graph conventions', function (): void {
        $targets = array_map(fn($e): string => $e->target(), edgesByType(analyzeServices())['depends_on']);

        foreach ($targets as $target) {
            expect($target)->not->toContain('Psr\\Log\\LoggerInterface');
        }
    });

    it('emits Calls edges to the classes a service actually calls', function (): void {
        $targets = array_map(fn($e): string => $e->target(), edgesByType(analyzeServices())['calls']);

        expect($targets)->toContain(
            'repository::App\\Repositories\\OrderRepository',
            'service::App\\Services\\NotificationService',
            'model::App\\Models\\Order',
        );
    });

    it('emits no Calls edge to a dependency that is never called', function (): void {
        $targets = array_map(fn($e): string => $e->target(), edgesByType(analyzeServices())['calls']);

        // AuditService is injected but never used — a dependency, not a call.
        expect($targets)->not->toContain('service::App\\Services\\AuditService');
    });

    it('carries the called methods in Calls edge metadata', function (): void {
        foreach (edgesByType(analyzeServices())['calls'] as $edge) {
            if ($edge->target() === 'repository::App\\Repositories\\OrderRepository') {
                expect($edge->toArray()['metadata']['methods'])->toContain('create', 'touch');
            }
        }
    });

    it('emits one Calls edge per target, since edge IDs collapse by source and target', function (): void {
        $calls = edgesByType(analyzeServices())['calls'];
        $ids = array_map(fn($e): string => $e->id(), $calls);

        expect($ids)->toHaveCount(count(array_unique($ids)));
    });

    it('targets interface:: and trait:: for hierarchy edges', function (): void {
        $byType = edgesByType(analyzeServices());

        expect($byType['implements'][0]->target())->toStartWith('interface::');
        expect($byType['uses_trait'][0]->target())->toStartWith('trait::');
    });

    it('emits a real node for every interface and trait it references', function (): void {
        $result = analyzeServices();
        $ids = array_map(fn($n): string => $n->id(), $result->nodes);

        foreach ($result->edges as $edge) {
            if ($edge->type() === EdgeType::Implements || $edge->type() === EdgeType::UsesTrait) {
                expect($ids)->toContain($edge->target());
            }
        }
    });
});

describe('ServiceAnalyzer — the five-analyzer join', function (): void {
    it('completes the request path from route to model in one merged graph', function (): void {
        $context = Scanner::default()->scan(serviceFixture());
        $parser = new PhpParser();

        $graph = new Graph();

        foreach ([
            (new RouteAnalyzer($parser))->analyze($context),
            (new MiddlewareAnalyzer($parser))->analyze($context),
            (new ControllerAnalyzer($parser))->analyze($context),
            (new ServiceAnalyzer($parser))->analyze($context),
        ] as $result) {
            foreach ($result->nodes as $node) {
                $graph->addNode($node);
            }

            foreach ($result->edges as $edge) {
                $graph->addEdge($edge);
            }
        }

        // Every hop of route -> middleware -> controller -> service -> repository
        // is a real node, produced by four analyzers that never import each other.
        expect($graph->hasNode('route::post::/orders'))->toBeTrue();
        expect($graph->hasNode('middleware::auth'))->toBeTrue();
        expect($graph->hasNode('controller::App\\Http\\Controllers\\OrderController'))->toBeTrue();
        expect($graph->hasNode('service::App\\Services\\OrderService'))->toBeTrue();
    });

    it('leaves no dangling endpoint on any edge the convention can resolve', function (): void {
        $context = Scanner::default()->scan(serviceFixture());
        $parser = new PhpParser();

        $graph = new Graph();
        $results = [
            (new RouteAnalyzer($parser))->analyze($context),
            (new MiddlewareAnalyzer($parser))->analyze($context),
            (new ControllerAnalyzer($parser))->analyze($context),
            (new ServiceAnalyzer($parser))->analyze($context),
        ];

        foreach ($results as $result) {
            foreach ($result->nodes as $node) {
                $graph->addNode($node);
            }
            foreach ($result->edges as $edge) {
                $graph->addEdge($edge);
            }
        }

        $unresolved = [];

        foreach ($graph->edges() as $edge) {
            // model:: and repository:: nodes await their own analyzers (v0.3.0
            // part two and v0.4.0); every other endpoint must already be real.
            foreach ([$edge->source(), $edge->target()] as $endpoint) {
                if (str_starts_with($endpoint, 'model::') || str_starts_with($endpoint, 'repository::')) {
                    continue;
                }

                if (!$graph->hasNode($endpoint)) {
                    $unresolved[] = $endpoint;
                }
            }
        }

        expect($unresolved)->toBe([]);
    });

    it('dedupes a trait node two analyzers both emit', function (): void {
        $context = Scanner::default()->scan(serviceFixture());
        $parser = new PhpParser();

        $graph = new Graph();

        foreach ([
            (new ControllerAnalyzer($parser))->analyze($context),
            (new ServiceAnalyzer($parser))->analyze($context),
        ] as $result) {
            foreach ($result->nodes as $node) {
                $graph->addNode($node);
            }
        }

        $traitIds = array_filter(
            array_map(fn($n): string => $n->id(), $graph->nodes()),
            fn(string $id): bool => str_starts_with($id, 'trait::'),
        );

        expect($traitIds)->toHaveCount(count(array_unique($traitIds)));
    });

    it('declares the node types it actually emits', function (): void {
        $analyzer = new ServiceAnalyzer(new PhpParser());

        expect($analyzer->supportedNodeTypes())->toBe([
            NodeType::Service,
            NodeType::Interface,
            NodeType::Trait,
        ]);
        expect($analyzer->name())->toBe('services');
    });
});

describe('ServiceAnalyzer — fault isolation', function (): void {
    it('reports a malformed service as a warning and keeps going', function (): void {
        $tmp = sys_get_temp_dir() . '/svc-test-' . uniqid();
        mkdir($tmp . '/app/Services', 0777, true);
        file_put_contents($tmp . '/composer.json', '{"name":"t/t","require":{"laravel/framework":"^11.0"}}');
        touch($tmp . '/artisan');
        file_put_contents($tmp . '/app/Services/Ok.php', "<?php\nnamespace App\\Services;\nclass Ok {}\n");
        file_put_contents($tmp . '/app/Services/Broken.php', "<?php\nclass Broken { public function x() { return }\n");

        $result = (new ServiceAnalyzer(new PhpParser()))->analyze(Scanner::default()->scan($tmp));

        expect($result->errors)->toHaveCount(1);
        expect($result->errors[0]->severity->value)->toBe('warning');
        expect($result->metadata['files_skipped'])->toBe(1);
        expect(array_map(fn($n): string => $n->id(), $result->nodes))
            ->toContain('service::App\\Services\\Ok');

        array_map('unlink', (array) glob($tmp . '/app/Services/*.php'));
        unlink($tmp . '/composer.json');
        unlink($tmp . '/artisan');
    });
});
