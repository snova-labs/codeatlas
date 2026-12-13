<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Repositories;

use CodeAtlas\Analyzers\Repositories\DTOs\RepositoryData;
use CodeAtlas\Analyzers\Repositories\Extraction\BindingExtractor;
use CodeAtlas\Analyzers\Repositories\Extraction\RepositoryExtractor;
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
 * Extracts Laravel repository classes: the model each one speaks for,
 * which of its methods run queries, and the contract services depend on
 * it by.
 *
 * This is the layer that closes the request path. Routes reach
 * controllers, controllers reach services, services reach repositories —
 * and until now `repository::` and `model::` were the only endpoints in
 * the merged graph with no analyzer behind them. A repository is also
 * the only place that answers which model a data-access class is for,
 * since nothing in PHP declares it; see ModelInference, which records
 * how confidently it inferred what it did.
 *
 * Output:
 *   - one repository node per class (ID: repository::{fqcn} — exactly
 *     what the controller and service analyzers already target)
 *   - a DependsOn edge to model::{fqcn} for the inferred model, carrying
 *     model_source in its metadata
 *   - DependsOn edges for other constructor dependencies by namespace
 *     convention, and Calls edges for resolved call sites
 *   - Extends / Implements / UsesTrait edges, plus the interface:: and
 *     trait:: nodes they reference
 */
final class RepositoryAnalyzer implements AnalyzerInterface
{
    /**
     * Namespace prefix → dependency node type, by Laravel convention.
     *
     * Deliberately the same table the controller and service analyzers
     * use: the node ID convention is the contract between analyzers, so
     * all three must map App\Models\Foo to the same model::App\Models\Foo.
     */
    private const DEPENDENCY_TYPES = [
        'App\\Services\\' => NodeType::Service,
        'App\\Repositories\\' => NodeType::Repository,
        'App\\Models\\' => NodeType::Model,
    ];

    public function __construct(
        private readonly ParserInterface $parser,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function name(): string
    {
        return 'repositories';
    }

    public function supportedNodeTypes(): array
    {
        return [NodeType::Repository, NodeType::Interface, NodeType::Trait];
    }

    public function analyze(ProjectContext $context): AnalysisResult
    {
        $nodes = [];
        $edges = [];
        $errors = [];
        $filesAnalyzed = 0;
        $filesSkipped = 0;
        $repositoryCount = 0;
        $modelsInferred = 0;
        $queryMethods = 0;

        [$bindings, $bindingErrors, $providersRead] = $this->bindings($context);
        $errors = [...$errors, ...$bindingErrors];
        $filesAnalyzed += $providersRead;

        foreach ($context->filesOfType(FileType::Repository) as $file) {
            try {
                $parsed = $this->parser->parse($file->absolutePath);
                assert($parsed instanceof ParsedFile);
                $filesAnalyzed++;
            } catch (ParserException $e) {
                $filesSkipped++;
                $this->logger->warning('Skipping unparseable repository {path}: {message}', [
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

            $repository = (new RepositoryExtractor($parsed))->extract($bindings);

            if ($repository === null) {
                continue;
            }

            $nodes[] = $this->repositoryNode($repository, $file);
            $nodes = [...$nodes, ...$this->referencedNodes($repository)];
            $edges = [...$edges, ...$this->repositoryEdges($repository)];
            $repositoryCount++;

            if ($repository->model !== null) {
                $modelsInferred++;
            }

            $queryMethods += count($repository->queryMethods());
        }

        return new AnalysisResult(
            analyzer: $this->name(),
            nodes: $nodes,
            edges: $edges,
            metadata: [
                'repositories' => $repositoryCount,
                'models_inferred' => $modelsInferred,
                'query_methods' => $queryMethods,
                'bindings' => count($bindings),
                'files_analyzed' => $filesAnalyzed,
                'files_skipped' => $filesSkipped,
            ],
            errors: $errors,
        );
    }

    /**
     * Container bindings across every service provider in the project.
     *
     * @return array{0: array<string, string>, 1: list<AnalysisError>, 2: int}
     */
    private function bindings(ProjectContext $context): array
    {
        $bindings = [];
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

            $bindings = [...$bindings, ...(new BindingExtractor($parsed))->extract()];
        }

        return [$bindings, $errors, $read];
    }

    private function repositoryNode(RepositoryData $repository, FileReference $file): Node
    {
        $tags = [];

        if ($repository->abstract) {
            $tags[] = 'abstract';
        }

        if ($repository->interface !== null) {
            $tags[] = 'bound';
        }

        if ($repository->model !== null) {
            $tags[] = 'has-model';
        }

        if ($repository->modelSource !== null && !$repository->modelSource->isDeclared()) {
            $tags[] = 'model-inferred';
        }

        return Node::make(
            type: NodeType::Repository,
            qualifier: $repository->fqcn,
            label: $repository->name,
            group: $repository->namespace,
            file: $file->withLineRange($repository->line),
            metadata: $repository->toArray(),
            tags: $tags,
        );
    }

    /**
     * Nodes for the interfaces and traits this repository references.
     * See the referenced-only node convention in JSON_SCHEMA.md.
     *
     * @return list<Node>
     */
    private function referencedNodes(RepositoryData $repository): array
    {
        $nodes = [];

        foreach ($this->allInterfaces($repository) as $interface) {
            $nodes[] = $this->referencedNode(NodeType::Interface, $interface);
        }

        foreach ($repository->traits as $trait) {
            $nodes[] = $this->referencedNode(NodeType::Trait, $trait);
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
     * Declared interfaces, plus the bound contract when a provider binds
     * one the class does not declare directly.
     *
     * @return list<string>
     */
    private function allInterfaces(RepositoryData $repository): array
    {
        $interfaces = $repository->interfaces;

        if ($repository->interface !== null && !in_array($repository->interface, $interfaces, true)) {
            $interfaces[] = $repository->interface;
        }

        return $interfaces;
    }

    /**
     * @return list<Edge>
     */
    private function repositoryEdges(RepositoryData $repository): array
    {
        $edges = [];
        $sourceId = NodeType::Repository->id($repository->fqcn);

        if ($repository->parent !== null) {
            $edges[] = Edge::make(
                source: $sourceId,
                target: NodeType::Repository->id($repository->parent),
                type: EdgeType::Extends,
            );
        }

        foreach ($this->allInterfaces($repository) as $interface) {
            $edges[] = Edge::make(
                source: $sourceId,
                target: NodeType::Interface->id($interface),
                type: EdgeType::Implements,
            );
        }

        foreach ($repository->traits as $trait) {
            $edges[] = Edge::make(
                source: $sourceId,
                target: NodeType::Trait->id($trait),
                type: EdgeType::UsesTrait,
            );
        }

        return [
            ...$edges,
            ...$this->modelEdge($repository, $sourceId),
            ...$this->dependencyEdges($repository, $sourceId),
            ...$this->callEdges($repository, $sourceId),
        ];
    }

    /**
     * The edge this analyzer exists for: which model this repository
     * speaks for, and how that was inferred.
     *
     * @return list<Edge>
     */
    private function modelEdge(RepositoryData $repository, string $sourceId): array
    {
        if ($repository->model === null || $repository->modelSource === null) {
            return [];
        }

        return [
            Edge::make(
                source: $sourceId,
                target: NodeType::Model->id($repository->model),
                type: EdgeType::DependsOn,
                label: $repository->modelSource->isDeclared() ? 'model' : 'model (inferred)',
                metadata: [
                    'model_source' => $repository->modelSource->value,
                    'declared' => $repository->modelSource->isDeclared(),
                ],
            ),
        ];
    }

    /**
     * Constructor dependencies other than the model, which has its own
     * edge above carrying its provenance.
     *
     * @return list<Edge>
     */
    private function dependencyEdges(RepositoryData $repository, string $sourceId): array
    {
        $edges = [];

        foreach ($repository->dependencies as $dependency) {
            if ($dependency->fqcn === $repository->model) {
                continue;
            }

            $type = $this->nodeTypeFor($dependency->fqcn);

            if ($type === null) {
                continue;
            }

            $edges[] = Edge::make(
                source: $sourceId,
                target: $type->id($dependency->fqcn),
                type: EdgeType::DependsOn,
                label: $dependency->parameter,
            );
        }

        return $edges;
    }

    /**
     * One Calls edge per target class.
     *
     * Edge IDs are derived from source, target, and type (see
     * Edge::make), so two edges to the same target would collapse into
     * one in the merged graph and the second label would be lost. Each
     * target gets a single edge whose metadata lists every method called
     * on it; the per-call-site detail stays in the node's metadata.
     *
     * @return list<Edge>
     */
    private function callEdges(RepositoryData $repository, string $sourceId): array
    {
        /** @var array<string, array{fqcn: string, type: NodeType, methods: list<string>, lines: list<int>}> $targets */
        $targets = [];

        foreach ($repository->calls as $sites) {
            foreach ($sites as $site) {
                $type = $this->nodeTypeFor($site->targetFqcn);

                if ($type === null) {
                    continue;
                }

                $key = $site->targetFqcn;
                $targets[$key] ??= ['fqcn' => $key, 'type' => $type, 'methods' => [], 'lines' => []];

                if (!in_array($site->method, $targets[$key]['methods'], true)) {
                    $targets[$key]['methods'][] = $site->method;
                    $targets[$key]['lines'][] = $site->line;
                }
            }
        }

        $edges = [];

        foreach ($targets as $target) {
            $edges[] = Edge::make(
                source: $sourceId,
                target: $target['type']->id($target['fqcn']),
                type: EdgeType::Calls,
                label: $this->callLabel($target['methods']),
                metadata: ['methods' => $target['methods'], 'lines' => $target['lines']],
            );
        }

        return $edges;
    }

    /**
     * A compact edge label: the method name when there is one call, a
     * count when there are several, so the canvas stays readable.
     *
     * @param list<string> $methods
     */
    private function callLabel(array $methods): string
    {
        return count($methods) === 1
            ? $methods[0] . '()'
            : count($methods) . ' methods';
    }

    /**
     * The node type a class FQCN maps to, by namespace convention, or
     * null when it is not something this graph represents.
     */
    private function nodeTypeFor(string $fqcn): ?NodeType
    {
        foreach (self::DEPENDENCY_TYPES as $prefix => $type) {
            if (str_starts_with($fqcn, $prefix)) {
                return $type;
            }
        }

        return null;
    }
}
