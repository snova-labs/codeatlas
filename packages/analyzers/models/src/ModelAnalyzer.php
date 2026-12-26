<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Models;

use CodeAtlas\Analyzers\Models\DTOs\ModelData;
use CodeAtlas\Analyzers\Models\DTOs\RelationshipData;
use CodeAtlas\Analyzers\Models\Extraction\ModelExtractor;
use CodeAtlas\Analyzers\Models\Extraction\ObserverExtractor;
use CodeAtlas\Contracts\AnalyzerInterface;
use CodeAtlas\Contracts\Enums\EdgeType;
use CodeAtlas\Contracts\Enums\FileType;
use CodeAtlas\Contracts\Enums\NodeType;
use CodeAtlas\Contracts\Enums\Severity;
use CodeAtlas\Contracts\Exceptions\ParserException;
use CodeAtlas\Contracts\Graph\Edge;
use CodeAtlas\Contracts\Graph\Node;
use CodeAtlas\Contracts\ParserInterface;
use CodeAtlas\Contracts\ValueObjects\AnalysisError;
use CodeAtlas\Contracts\ValueObjects\AnalysisResult;
use CodeAtlas\Contracts\ValueObjects\FileReference;
use CodeAtlas\Contracts\ValueObjects\ProjectContext;
use CodeAtlas\Core\Parser\ParsedFile;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Extracts Eloquent models: the table each maps to, how they relate to
 * one another, and the casts, scopes, events and observers around them.
 *
 * This is the analyzer the graph has been pointing at since v0.2.0.
 * Controllers, services and repositories all emit DependsOn edges to
 * `model::{fqcn}`, and until now every one of those endpoints was a
 * placeholder the UI synthesized from the edge alone. With this
 * analyzer they become real nodes, and the request path finally
 * terminates somewhere the graph knows something about.
 *
 * Output:
 *   - one model node per class (ID: model::{fqcn} — exactly what the
 *     other three analyzers already target)
 *   - HasRelationship edges between models, one per related model,
 *     carrying every relationship that reaches it
 *   - Dispatches edges to the events a model fires
 *   - Extends / UsesTrait edges, plus the trait:: nodes they reference
 *   - a factory:: node and edge where HasFactory implies one
 */
final class ModelAnalyzer implements AnalyzerInterface
{
    public function __construct(
        private readonly ParserInterface $parser,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function name(): string
    {
        return 'models';
    }

    public function supportedNodeTypes(): array
    {
        return [
            NodeType::Model,
            NodeType::ModelRelationship,
            NodeType::Trait,
            NodeType::Interface,
            NodeType::Factory,
        ];
    }

    public function analyze(ProjectContext $context): AnalysisResult
    {
        $nodes = [];
        $edges = [];
        $errors = [];

        /** @var array<string, true> $emitted IDs of referenced nodes already emitted */
        $emitted = [];
        $filesAnalyzed = 0;
        $filesSkipped = 0;
        $modelCount = 0;
        $relationshipCount = 0;
        $tablesInferred = 0;

        [$observers, $observerErrors, $providersRead] = $this->observers($context);
        $errors = [...$errors, ...$observerErrors];
        $filesAnalyzed += $providersRead;

        foreach ($context->filesOfType(FileType::Model) as $file) {
            try {
                $parsed = $this->parser->parse($file->absolutePath);
                assert($parsed instanceof ParsedFile);
                $filesAnalyzed++;
            } catch (ParserException $e) {
                $filesSkipped++;
                $this->logger->warning('Skipping unparseable model {path}: {message}', [
                    'path' => $file->path,
                    'message' => $e->getMessage(),
                ]);
                $errors[] = new AnalysisError(
                    analyzer: $this->name(),
                    severity: Severity::Warning,
                    message: "Could not parse {$file->path}: {$e->getMessage()}",
                    file: $file->path,
                    exception: $e::class,
                );

                continue;
            }

            $model = (new ModelExtractor($parsed))->extract($observers);

            if ($model === null) {
                continue;
            }

            $nodes[] = $this->modelNode($model, $file);

            // Referenced nodes are per-model, but several models share a
            // trait: two using HasFactory would otherwise emit that node
            // twice. The pipeline's Graph is ID-keyed and would dedupe
            // it, but the JSON exporter writes each analyzer's nodes
            // straight into the contract, so a duplicate emitted inside
            // one result reaches the UI as a repeated node ID.
            foreach ($this->referencedNodes($model) as $referenced) {
                if (isset($emitted[$referenced->id()])) {
                    continue;
                }

                $emitted[$referenced->id()] = true;
                $nodes[] = $referenced;
            }

            $edges = [...$edges, ...$this->modelEdges($model)];

            $modelCount++;
            $relationshipCount += count($model->relationships);

            if (!$model->tableSource->isDeclared()) {
                $tablesInferred++;
            }
        }

        return new AnalysisResult(
            analyzer: $this->name(),
            nodes: $nodes,
            edges: $edges,
            metadata: [
                'models' => $modelCount,
                'relationships' => $relationshipCount,
                'tables_inferred' => $tablesInferred,
                'observers' => count($observers),
                'files_analyzed' => $filesAnalyzed,
                'files_skipped' => $filesSkipped,
            ],
            errors: $errors,
        );
    }

    /**
     * Observers registered across every service provider in the project.
     *
     * @return array{0: array<string, list<string>>, 1: list<AnalysisError>, 2: int}
     */
    private function observers(ProjectContext $context): array
    {
        $observers = [];
        $errors = [];
        $read = 0;

        foreach ($context->filesOfType(FileType::Provider) as $file) {
            try {
                $parsed = $this->parser->parse($file->absolutePath);
                assert($parsed instanceof ParsedFile);
                $read++;
            } catch (ParserException $e) {
                $this->logger->warning('Skipping unparseable provider {path}', ['path' => $file->path]);
                $errors[] = new AnalysisError(
                    analyzer: $this->name(),
                    severity: Severity::Warning,
                    message: "Could not parse {$file->path}: {$e->getMessage()}",
                    file: $file->path,
                    exception: $e::class,
                );

                continue;
            }

            foreach ((new ObserverExtractor($parsed))->extract() as $model => $found) {
                $observers[$model] = array_values(array_unique([
                    ...($observers[$model] ?? []),
                    ...$found,
                ]));
            }
        }

        return [$observers, $errors, $read];
    }

    /**
     * Whether a class belongs to the framework rather than the
     * application. CodeAtlas maps an application's architecture, and
     * `extends Model` is a fact about Laravel, not about this codebase.
     *
     * Traits are deliberately not filtered this way: `SoftDeletes` and
     * `HasFactory` change what a model does, so they are worth a node
     * and an edge even though they ship with the framework.
     */
    private function isFramework(string $fqcn): bool
    {
        return str_starts_with($fqcn, 'Illuminate\\');
    }

    private function modelNode(ModelData $model, FileReference $file): Node
    {
        $tags = [];

        if ($model->abstract) {
            $tags[] = 'abstract';
        }

        if (!$model->tableSource->isDeclared()) {
            $tags[] = 'table-inferred';
        }

        if ($model->relationships !== []) {
            $tags[] = 'has-relationships';
        }

        if ($model->massAssignable()) {
            $tags[] = 'mass-assignable';
        }

        return Node::make(
            type: NodeType::Model,
            qualifier: $model->fqcn,
            label: $model->name,
            group: $model->namespace,
            file: $file->withLineRange($model->line),
            metadata: $model->toArray(),
            tags: $tags,
        );
    }

    /**
     * Nodes for the traits, interfaces and factory this model
     * references. See the referenced-only node convention in
     * JSON_SCHEMA.md.
     *
     * @return list<Node>
     */
    private function referencedNodes(ModelData $model): array
    {
        $nodes = [];

        foreach ($model->traits as $trait) {
            $nodes[] = $this->referencedNode(NodeType::Trait, $trait);
        }

        foreach ($model->interfaces as $interface) {
            $nodes[] = $this->referencedNode(NodeType::Interface, $interface);
        }

        if ($model->factory !== null) {
            $nodes[] = $this->referencedNode(NodeType::Factory, $model->factory);
        }

        return $nodes;
    }

    private function referencedNode(NodeType $type, string $fqcn): Node
    {
        $position = strrpos($fqcn, '\\');

        return Node::make(
            type: $type,
            qualifier: $fqcn,
            label: $position === false ? $fqcn : substr($fqcn, $position + 1),
            group: $position === false ? null : substr($fqcn, 0, $position),
            metadata: ['fqcn' => $fqcn, 'referenced_only' => true],
            tags: ['referenced'],
        );
    }

    /**
     * @return list<Edge>
     */
    private function modelEdges(ModelData $model): array
    {
        $sourceId = NodeType::Model->id($model->fqcn);
        $edges = [];

        // Every model extends Illuminate\Database\Eloquent\Model, so an
        // edge to it says only "this is a model" — which the node type
        // already says — while inviting a model:: node for a framework
        // class that is not an application model at all. A model
        // extending another *application* model is different: that is
        // single-table inheritance, and worth an edge.
        if ($model->parent !== null && !$this->isFramework($model->parent)) {
            $edges[] = Edge::make(
                source: $sourceId,
                target: NodeType::Model->id($model->parent),
                type: EdgeType::Extends,
            );
        }

        foreach ($model->traits as $trait) {
            $edges[] = Edge::make(
                source: $sourceId,
                target: NodeType::Trait->id($trait),
                type: EdgeType::UsesTrait,
            );
        }

        foreach ($model->interfaces as $interface) {
            $edges[] = Edge::make(
                source: $sourceId,
                target: NodeType::Interface->id($interface),
                type: EdgeType::Implements,
            );
        }

        if ($model->factory !== null) {
            $edges[] = Edge::make(
                source: $sourceId,
                target: NodeType::Factory->id($model->factory),
                type: EdgeType::DependsOn,
                label: 'factory',
            );
        }

        return [
            ...$edges,
            ...$this->relationshipEdges($model, $sourceId),
            ...$this->eventEdges($model, $sourceId),
        ];
    }

    /**
     * One HasRelationship edge per related model.
     *
     * Edge IDs derive from source, target and type (Edge::make), so a
     * model declaring both `orders()` and `paidOrders()` against the
     * same target would otherwise produce two edges that collapse into
     * one, silently losing a label. Each target gets a single edge whose
     * metadata lists every relationship reaching it.
     *
     * @return list<Edge>
     */
    private function relationshipEdges(ModelData $model, string $sourceId): array
    {
        $edges = [];

        foreach ($model->relatedModels() as $related) {
            $relationships = $model->relationshipsTo($related);

            $edges[] = Edge::make(
                source: $sourceId,
                target: NodeType::Model->id($related),
                type: EdgeType::HasRelationship,
                label: $this->relationshipLabel($relationships),
                metadata: [
                    'relationships' => array_map(
                        static fn(RelationshipData $r): array => $r->toArray(),
                        $relationships,
                    ),
                ],
            );
        }

        return $edges;
    }

    /**
     * `hasMany orders` for one, `3 relationships` for several, so the
     * canvas stays readable.
     *
     * @param list<RelationshipData> $relationships
     */
    private function relationshipLabel(array $relationships): string
    {
        if (count($relationships) === 1) {
            $only = $relationships[0];

            return $only->type->value . ' ' . $only->name;
        }

        return count($relationships) . ' relationships';
    }

    /**
     * Events a model dispatches via `$dispatchesEvents`.
     *
     * @return list<Edge>
     */
    private function eventEdges(ModelData $model, string $sourceId): array
    {
        $edges = [];

        foreach ($model->events as $event => $class) {
            $edges[] = Edge::make(
                source: $sourceId,
                target: NodeType::Event->id($class),
                type: EdgeType::Dispatches,
                label: $event,
            );
        }

        return $edges;
    }
}
