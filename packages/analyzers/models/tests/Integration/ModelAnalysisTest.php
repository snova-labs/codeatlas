<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Models\ModelAnalyzer;
use CodeAtlas\Contracts\Enums\EdgeType;
use CodeAtlas\Contracts\Enums\NodeType;
use CodeAtlas\Contracts\Graph\EdgeInterface;
use CodeAtlas\Contracts\Graph\NodeInterface;
use CodeAtlas\Contracts\ValueObjects\AnalysisResult;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

function modelFixture(): string
{
    return __DIR__ . '/../Fixtures/app-models';
}

function analyzeModels(): AnalysisResult
{
    return (new ModelAnalyzer(new PhpParser()))->analyze(Scanner::default()->scan(modelFixture()));
}

/**
 * @return array<string, NodeInterface>
 */
function modelNodesById(): array
{
    $nodes = [];

    foreach (analyzeModels()->nodes as $node) {
        $nodes[$node->id()] = $node;
    }

    return $nodes;
}

/**
 * @return list<EdgeInterface>
 */
function modelEdgesOfType(EdgeType $type): array
{
    return array_values(array_filter(
        analyzeModels()->edges,
        static fn(EdgeInterface $edge): bool => $edge->type() === $type,
    ));
}

describe('ModelAnalyzer — contract', function (): void {
    it('reports its name and the node types it emits', function (): void {
        $analyzer = new ModelAnalyzer(new PhpParser());

        expect($analyzer->name())->toBe('models');
        expect($analyzer->supportedNodeTypes())->toContain(NodeType::Model);
    });

    it('analyzes the fixture without errors', function (): void {
        $result = analyzeModels();

        expect($result->errors)->toBe([]);
        expect($result->analyzer)->toBe('models');
    });

    it('counts what it found', function (): void {
        $metadata = analyzeModels()->metadata;

        expect($metadata['models'])->toBe(9);
        expect($metadata['relationships'])->toBe(13);
        expect($metadata['files_skipped'])->toBe(0);
    });

    /**
     * Seven of the nine fixture models leave $table undeclared. The
     * count is what tells a consumer how much of the schema mapping is
     * derived rather than read.
     */
    it('counts derived table names separately', function (): void {
        expect(analyzeModels()->metadata['tables_inferred'])->toBe(7);
    });
});

describe('ModelAnalyzer — nodes', function (): void {
    it('emits one node per model, at the ID the other analyzers target', function (): void {
        $nodes = modelNodesById();

        foreach (['Order', 'Customer', 'OrderItem', 'Person', 'Category', 'Tag', 'Comment', 'Invoice'] as $model) {
            expect($nodes)->toHaveKey('model::App\\Models\\' . $model);
        }
    });

    it('carries the schema fields in node metadata', function (): void {
        $metadata = modelNodesById()['model::App\\Models\\Order']->metadata();

        expect($metadata['table'])->toBe('orders');
        expect($metadata['table_source'])->toBe('declared');
        expect($metadata['scopes'])->toBe(['open', 'recent']);
        expect($metadata['casts'])->toHaveKey('placed_at');
        expect($metadata['relationships'])->toHaveCount(5);
    });

    it('tags a model whose table was derived', function (): void {
        $nodes = modelNodesById();

        expect($nodes['model::App\\Models\\Customer']->tags())->toContain('table-inferred');
        expect($nodes['model::App\\Models\\Order']->tags())->not->toContain('table-inferred');
    });

    it('tags a model that has turned mass-assignment protection off', function (): void {
        $nodes = modelNodesById();

        expect($nodes['model::App\\Models\\Customer']->tags())->toContain('mass-assignable');
        expect($nodes['model::App\\Models\\Order']->tags())->not->toContain('mass-assignable');
    });

    it('records where each model is declared', function (): void {
        $file = modelNodesById()['model::App\\Models\\Order']->file();

        expect($file)->not->toBeNull();
        expect($file?->path)->toContain('Order.php');
    });

    it('emits referenced nodes for traits and factories', function (): void {
        $nodes = modelNodesById();

        expect($nodes)->toHaveKey('trait::App\\Support\\Concerns\\Sluggable');
        expect($nodes)->toHaveKey('trait::Illuminate\\Database\\Eloquent\\SoftDeletes');
        expect($nodes)->toHaveKey('factory::Database\\Factories\\OrderFactory');
        expect($nodes['factory::Database\\Factories\\OrderFactory']->tags())->toContain('referenced');
    });
});

describe('ModelAnalyzer — relationship edges', function (): void {
    it('connects models that relate to one another', function (): void {
        $pairs = array_map(
            static fn(EdgeInterface $e): string => $e->source() . ' -> ' . $e->target(),
            modelEdgesOfType(EdgeType::HasRelationship),
        );

        expect($pairs)->toContain('model::App\\Models\\Order -> model::App\\Models\\Customer');
        expect($pairs)->toContain('model::App\\Models\\Customer -> model::App\\Models\\Order');
    });

    /**
     * Edge identity is source + target + type, so two relationships to
     * one target must share an edge or one of them vanishes.
     */
    it('merges several relationships to one target into a single labelled edge', function (): void {
        $matching = array_values(array_filter(
            modelEdgesOfType(EdgeType::HasRelationship),
            static fn(EdgeInterface $e): bool => $e->source() === 'model::App\\Models\\Order'
                && $e->target() === 'model::App\\Models\\OrderItem',
        ));

        expect($matching)->toHaveCount(1);
        expect($matching[0]->label())->toBe('2 relationships');
        expect($matching[0]->metadata()['relationships'])->toHaveCount(2);
    });

    it('labels a lone relationship with its type and name', function (): void {
        $matching = array_values(array_filter(
            modelEdgesOfType(EdgeType::HasRelationship),
            static fn(EdgeInterface $e): bool => $e->source() === 'model::App\\Models\\Order'
                && $e->target() === 'model::App\\Models\\Customer',
        ));

        expect($matching[0]->label())->toBe('belongsTo customer');
    });

    it('lets a model relate to itself', function (): void {
        $self = array_values(array_filter(
            modelEdgesOfType(EdgeType::HasRelationship),
            static fn(EdgeInterface $e): bool => $e->source() === $e->target(),
        ));

        expect($self)->toHaveCount(1);
        expect($self[0]->source())->toBe('model::App\\Models\\Category');
    });

    it('draws no edge for a relationship with no known target', function (): void {
        $fromComment = array_values(array_filter(
            modelEdgesOfType(EdgeType::HasRelationship),
            static fn(EdgeInterface $e): bool => $e->source() === 'model::App\\Models\\Comment',
        ));

        expect($fromComment)->toBe([]);
    });
});

describe('ModelAnalyzer — other edges', function (): void {
    it('connects a model to the events it dispatches', function (): void {
        $edges = modelEdgesOfType(EdgeType::Dispatches);

        expect($edges)->toHaveCount(1);
        expect($edges[0]->target())->toBe('event::App\\Events\\OrderPlaced');
        expect($edges[0]->label())->toBe('created');
    });

    it('connects a model to its traits', function (): void {
        $targets = array_map(
            static fn(EdgeInterface $e): string => $e->target(),
            modelEdgesOfType(EdgeType::UsesTrait),
        );

        expect($targets)->toContain('trait::App\\Support\\Concerns\\Sluggable');
    });

    /**
     * Every model extends Illuminate\Database\Eloquent\Model. An edge
     * saying so adds nothing the node type does not, and would invent a
     * model:: node for a framework class.
     */
    it('draws no edge to the Eloquent base class', function (): void {
        $targets = array_map(
            static fn(EdgeInterface $e): string => $e->target(),
            modelEdgesOfType(EdgeType::Extends),
        );

        expect($targets)->not->toContain('model::Illuminate\\Database\\Eloquent\\Model');
    });

    it('connects a model to its factory', function (): void {
        $factory = array_values(array_filter(
            modelEdgesOfType(EdgeType::DependsOn),
            static fn(EdgeInterface $e): bool => $e->label() === 'factory',
        ));

        expect($factory)->toHaveCount(2);
    });
});

describe('ModelAnalyzer — observers across files', function (): void {
    /**
     * Registered with Customer::observe(...) in a provider, so a
     * model-only pass could not see it.
     */
    it('attaches an observer registered in a service provider', function (): void {
        $metadata = modelNodesById()['model::App\\Models\\Customer']->metadata();

        expect($metadata['observers'])->toBe(['App\\Observers\\CustomerObserver']);
    });

    it('attaches an observer declared by attribute', function (): void {
        $metadata = modelNodesById()['model::App\\Models\\Order']->metadata();

        expect($metadata['observers'])->toBe(['App\\Observers\\OrderObserver']);
    });

    it('counts the models with observers', function (): void {
        expect(analyzeModels()->metadata['observers'])->toBe(1);
    });
});

describe('ModelAnalyzer — dangling endpoints', function (): void {
    /**
     * Every edge should land on a node this analyzer emitted, except
     * event:: endpoints, which await the event analyzer the way model::
     * endpoints awaited this one.
     */
    it('leaves no endpoint dangling but the ones another analyzer owns', function (): void {
        $ids = array_keys(modelNodesById());
        $unresolved = [];

        foreach (analyzeModels()->edges as $edge) {
            if (!in_array($edge->target(), $ids, true)) {
                $unresolved[] = $edge->target();
            }
        }

        foreach (array_unique($unresolved) as $target) {
            expect($target)->toStartWith('event::');
        }

        expect($unresolved)->not->toBe([]);
    });
});

describe('ModelAnalyzer — result shape', function (): void {
    /**
     * The pipeline's Graph is ID-keyed and would absorb a duplicate, but
     * the JSON exporter writes each analyzer's nodes straight into the
     * contract — so a node emitted twice inside one result reaches the
     * UI as a repeated ID. Several models share a trait, which is how
     * this happens in practice.
     */
    it('emits each node ID once', function (): void {
        $ids = array_map(
            static fn(NodeInterface $node): string => $node->id(),
            analyzeModels()->nodes,
        );

        expect($ids)->toBe(array_values(array_unique($ids)));
    });

    it('emits each edge ID once', function (): void {
        $ids = array_map(
            static fn(EdgeInterface $edge): string => $edge->id(),
            analyzeModels()->edges,
        );

        expect($ids)->toBe(array_values(array_unique($ids)));
    });

    it('still emits the shared trait node once, not none', function (): void {
        expect(modelNodesById())
            ->toHaveKey('trait::Illuminate\\Database\\Eloquent\\Factories\\HasFactory');
    });
});
