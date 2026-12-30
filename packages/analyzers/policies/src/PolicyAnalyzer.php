<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies;

use CodeAtlas\Analyzers\Policies\DTOs\AbilityCheck;
use CodeAtlas\Analyzers\Policies\DTOs\GateData;
use CodeAtlas\Analyzers\Policies\DTOs\PolicyData;
use CodeAtlas\Analyzers\Policies\Enums\ModelSource;
use CodeAtlas\Analyzers\Policies\Extraction\CheckExtractor;
use CodeAtlas\Analyzers\Policies\Extraction\ModelInference;
use CodeAtlas\Analyzers\Policies\Extraction\PolicyAttributeExtractor;
use CodeAtlas\Analyzers\Policies\Extraction\PolicyExtractor;
use CodeAtlas\Analyzers\Policies\Extraction\RegistrationExtractor;
use CodeAtlas\Analyzers\Policies\Extraction\RouteCheckExtractor;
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
 * Extracts Laravel's authorization layer: policies, the models they
 * guard, gates, and every place an ability is checked.
 *
 * Authorization is the one part of an application that is wrong by
 * omission. A missing route is a 404 somebody notices; a missing
 * authorization check is a door left open that looks exactly like a
 * closed one. Both halves have to be read and joined before anything
 * useful can be said, and this analyzer exists for that join:
 *
 *   - a policy nothing checks is a rule that does not run
 *   - an ability checked against a policy that does not declare it falls
 *     through to `before()` or denies, and matches nobody's intent
 *   - a policy reached only by `allows()` and `denies()` decides nothing
 *     by itself: something has to act on the boolean
 *   - a `before()` hook can grant every ability at once, which no route
 *     list shows
 *
 * None of those is visible from one side alone, which is why they are
 * computed here rather than left to a reader comparing two lists.
 *
 * Output:
 *   - one policy node per class (ID: policy::{fqcn})
 *   - one gate node per `Gate::define` ability (ID: gate::{ability})
 *   - Authorizes edges policy → model, labelled so an inferred pairing
 *     never reads as a declared one
 *   - Calls edges checker → policy or gate, one per checking class
 */
final class PolicyAnalyzer implements AnalyzerInterface
{
    /**
     * Where a checking class sits in the graph, by namespace, so a Calls
     * edge starts from the node another analyzer already emitted rather
     * than from an invented one.
     *
     * Deliberately the same table the event and job analyzers use: the
     * node ID convention is the contract between analyzers.
     */
    private const CHECKER_TYPES = [
        'App\\Http\\Controllers\\' => NodeType::Controller,
        'App\\Services\\' => NodeType::Service,
        'App\\Repositories\\' => NodeType::Repository,
        'App\\Models\\' => NodeType::Model,
        'App\\Jobs\\' => NodeType::Job,
        'App\\Listeners\\' => NodeType::Listener,
        'App\\Console\\Commands\\' => NodeType::Command,
        'App\\Policies\\' => NodeType::Policy,
    ];

    /**
     * File types searched for authorization checks. Wide, because an
     * application authorizes wherever it decides something, but a fixed
     * list rather than every file.
     */
    private const CHECK_SOURCES = [
        FileType::Controller,
        FileType::Service,
        FileType::Repository,
        FileType::Model,
        FileType::Job,
        FileType::Listener,
        FileType::Command,
        FileType::Policy,
    ];

    /**
     * Files already parsed this run, by absolute path. Null marks one
     * that would not parse, so a broken file is reported once rather than
     * on every pass that reaches it.
     *
     * @var array<string, ParsedFile|null>
     */
    private array $parsed = [];

    /**
     * Where each policy class was found, so a node can carry its file.
     *
     * @var array<string, FileReference>
     */
    private array $files = [];

    /**
     * Where each gate was defined, by ability.
     *
     * @var array<string, FileReference>
     */
    private array $gateFiles = [];

    public function __construct(
        private readonly ParserInterface $parser,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function name(): string
    {
        return 'policies';
    }

    public function supportedNodeTypes(): array
    {
        return [NodeType::Policy, NodeType::Gate];
    }

    public function analyze(ProjectContext $context): AnalysisResult
    {
        $errors = [];

        $models = $this->models($context, $errors);
        $attributed = $this->attributes($context, $errors);
        [$registered, $gates] = $this->registrations($context, $errors);
        $policies = $this->policies($context, $errors);
        $checks = $this->checks($context, $models, $errors);

        $inference = new ModelInference($registered, $attributed, $models);
        $resolved = $this->resolve($policies, $inference);
        [$wired, $wiredGates, $unresolved] = $this->wire($resolved, $gates, $checks);

        return new AnalysisResult(
            analyzer: $this->name(),
            nodes: $this->nodes($wired, $wiredGates),
            edges: $this->edges($wired, $wiredGates),
            metadata: $this->metadata($wired, $wiredGates, $checks, $unresolved),
            errors: $errors,
        );
    }

    /**
     * Short class name => model FQCN, for every scanned model.
     *
     * Read from the scanner's own classification rather than from the
     * model analyzer, which this package may not import. What it needs is
     * only the names, which a parse gives directly.
     *
     * @param list<AnalysisError> $errors
     *
     * @return array<string, string>
     */
    private function models(ProjectContext $context, array &$errors): array
    {
        $models = [];

        foreach ($context->filesOfType(FileType::Model) as $file) {
            $parsed = $this->parse($file, $errors);

            if ($parsed === null) {
                continue;
            }

            foreach ($parsed->classNames() as $fqcn) {
                // classNames() already returns qualified names. Passing one
                // back to resolveClassName() prepends the file's namespace a
                // second time and yields App\Models\App\Models\Order.
                $parts = explode('\\', $fqcn);
                $short = array_pop($parts);

                if ($short === null || $short === '') {
                    continue;
                }

                $models[$short] ??= $fqcn;
            }
        }

        return $models;
    }

    /**
     * Model FQCN => policy FQCN, from `#[UsePolicy]` attributes.
     *
     * @param list<AnalysisError> $errors
     *
     * @return array<string, string>
     */
    private function attributes(ProjectContext $context, array &$errors): array
    {
        $pairs = [];

        foreach ($context->filesOfType(FileType::Model) as $file) {
            $parsed = $this->parse($file, $errors);

            if ($parsed === null) {
                continue;
            }

            foreach ((new PolicyAttributeExtractor($parsed))->extract() as $model => $policy) {
                $pairs[$model] ??= $policy;
            }
        }

        return $pairs;
    }

    /**
     * Provider-declared pairings and gates.
     *
     * @param list<AnalysisError> $errors
     *
     * @return array{0: array<string, string>, 1: array<string, GateData>}
     */
    private function registrations(ProjectContext $context, array &$errors): array
    {
        $pairs = [];
        $gates = [];

        foreach ($context->filesOfType(FileType::Provider) as $file) {
            $parsed = $this->parse($file, $errors);

            if ($parsed === null) {
                continue;
            }

            $extractor = new RegistrationExtractor($parsed);

            foreach ($extractor->policies() as $model => $policy) {
                $pairs[$model] ??= $policy;
            }

            foreach ($extractor->gates() as $gate) {
                if (!isset($gates[$gate->ability])) {
                    $gates[$gate->ability] = $gate;
                    $this->gateFiles[$gate->ability] = $file->withLineRange($gate->line);
                }
            }
        }

        return [$pairs, $gates];
    }

    /**
     * @param list<AnalysisError> $errors
     *
     * @return array<string, PolicyData>
     */
    private function policies(ProjectContext $context, array &$errors): array
    {
        $policies = [];

        foreach ($context->filesOfType(FileType::Policy) as $file) {
            $parsed = $this->parse($file, $errors);

            if ($parsed === null) {
                continue;
            }

            foreach ((new PolicyExtractor($parsed))->extractAll() as $policy) {
                $policies[$policy->fqcn] = $policy;
                $this->files[$policy->fqcn] = $file->withLineRange($policy->lineStart, $policy->lineEnd);
            }
        }

        return $policies;
    }

    /**
     * Every ability check in the application, from code and from routes.
     *
     * @param array<string, string> $models
     * @param list<AnalysisError> $errors
     *
     * @return list<AbilityCheck>
     */
    private function checks(ProjectContext $context, array $models, array &$errors): array
    {
        $checks = [];

        foreach (self::CHECK_SOURCES as $type) {
            foreach ($context->filesOfType($type) as $file) {
                $parsed = $this->parse($file, $errors);

                if ($parsed === null) {
                    continue;
                }

                foreach ((new CheckExtractor($parsed))->extract() as $check) {
                    $checks[] = $check;
                }
            }
        }

        foreach ($context->filesOfType(FileType::Route) as $file) {
            $parsed = $this->parse($file, $errors);

            if ($parsed === null) {
                continue;
            }

            $label = basename($file->path);

            foreach ((new RouteCheckExtractor($parsed, $models))->extract($label) as $check) {
                $checks[] = $check;
            }
        }

        return $checks;
    }

    /**
     * Attach each policy's model and registration state.
     *
     * @param array<string, PolicyData> $policies
     *
     * @return array<string, PolicyData>
     */
    private function resolve(array $policies, ModelInference $inference): array
    {
        $resolved = [];

        foreach ($policies as $fqcn => $policy) {
            [$model, $source] = $inference->for($policy);

            $resolved[$fqcn] = $policy->with(
                $model,
                $source,
                $inference->isRegistered($policy),
                [],
            );
        }

        return $resolved;
    }

    /**
     * Join checks onto the policy or gate each resolves to.
     *
     * A check reaches a policy through its subject: the model it was made
     * against has a policy, and that is the one asked. A check with no
     * subject falls back to the gate of the same name, because a gate
     * ability is global and needs none. Anything left over is counted
     * rather than attached to a guess.
     *
     * @param array<string, PolicyData> $policies
     * @param array<string, GateData> $gates
     * @param list<AbilityCheck> $checks
     *
     * @return array{0: list<PolicyData>, 1: list<GateData>, 2: int}
     */
    private function wire(array $policies, array $gates, array $checks): array
    {
        $byPolicy = [];
        $byGate = [];
        $unresolved = 0;

        $policyForModel = [];

        foreach ($policies as $fqcn => $policy) {
            if ($policy->model !== null) {
                $policyForModel[$policy->model] ??= $fqcn;
            }
        }

        foreach ($checks as $check) {
            $policy = $check->subject !== null ? ($policyForModel[$check->subject] ?? null) : null;

            if ($policy !== null) {
                $byPolicy[$policy] ??= [];
                $byPolicy[$policy][] = $check;

                continue;
            }

            if (isset($gates[$check->ability])) {
                $byGate[$check->ability] ??= [];
                $byGate[$check->ability][] = $check;

                continue;
            }

            ++$unresolved;
        }

        $wired = [];

        foreach ($policies as $fqcn => $policy) {
            $wired[] = $policy->with(
                $policy->model,
                $policy->modelSource,
                $policy->registered,
                $byPolicy[$fqcn] ?? [],
            );
        }

        $wiredGates = [];

        foreach ($gates as $ability => $gate) {
            $wiredGates[] = $gate->with($byGate[$ability] ?? []);
        }

        return [$wired, $wiredGates, $unresolved];
    }

    /**
     * @param list<PolicyData> $policies
     * @param list<GateData> $gates
     *
     * @return list<Node>
     */
    private function nodes(array $policies, array $gates): array
    {
        $nodes = [];
        $seen = [];

        $viaGate = $this->policiesBehindGates($gates);

        foreach ($policies as $policy) {
            if (isset($seen[$policy->id()])) {
                continue;
            }

            $seen[$policy->id()] = true;

            $nodes[] = Node::make(
                type: NodeType::Policy,
                qualifier: $policy->fqcn,
                label: $policy->name,
                group: $policy->namespace,
                file: $this->files[$policy->fqcn] ?? null,
                metadata: [...$policy->toArray(), 'backs_gate' => isset($viaGate[$policy->fqcn])],
                tags: $this->policyTags($policy, isset($viaGate[$policy->fqcn])),
            );
        }

        foreach ($gates as $gate) {
            if (isset($seen[$gate->id()])) {
                continue;
            }

            $seen[$gate->id()] = true;

            $nodes[] = Node::make(
                type: NodeType::Gate,
                qualifier: $gate->ability,
                label: $gate->ability,
                group: $gate->definedIn,
                file: $this->gateFiles[$gate->ability] ?? null,
                metadata: $gate->toArray(),
                tags: $this->gateTags($gate),
            );
        }

        return $nodes;
    }

    /**
     * @return list<string>
     */
    private function policyTags(PolicyData $policy, bool $backsGate): array
    {
        $tags = [];

        if ($policy->beforeHook) {
            $tags[] = 'has-before-hook';
        }

        if (!$policy->registered) {
            $tags[] = 'convention-only';
        }

        if ($policy->modelSource !== null && !$policy->modelSource->isDeclared()) {
            $tags[] = 'model-inferred';
        }

        if ($policy->model === null) {
            $tags[] = 'no-model';
        }

        // A policy behind a gate that something checks is reached through
        // that gate, not by a call naming the policy. Counting only direct
        // checks would report a working rule as dead.
        if (!$policy->checked() && !$policy->abstract && !$backsGate) {
            $tags[] = 'never-checked';
        }

        if ($policy->advisoryOnly()) {
            $tags[] = 'advisory-only';
        }

        if ($policy->unimplementedAbilities() !== []) {
            $tags[] = 'missing-abilities';
        }

        if ($policy->abstract) {
            $tags[] = 'abstract';
        }

        return $tags;
    }

    /**
     * Policies reached as the handler of a gate something checks.
     *
     * A gate nothing checks reaches nothing, so its handler is not counted:
     * the whole chain behind an unchecked gate is dead, and saying the
     * policy is live would hide that.
     *
     * @param list<GateData> $gates
     *
     * @return array<string, true>
     */
    private function policiesBehindGates(array $gates): array
    {
        $behind = [];

        foreach ($gates as $gate) {
            if ($gate->handler === null || !$gate->checked()) {
                continue;
            }

            [$class] = explode('::', $gate->handler, 2);

            if ($class !== '') {
                $behind[$class] = true;
            }
        }

        return $behind;
    }

    /**
     * @return list<string>
     */
    private function gateTags(GateData $gate): array
    {
        $tags = ['gate'];

        if ($gate->closure) {
            $tags[] = 'closure';
        }

        if (!$gate->checked()) {
            $tags[] = 'never-checked';
        }

        return $tags;
    }

    /**
     * @param list<PolicyData> $policies
     * @param list<GateData> $gates
     *
     * @return list<Edge>
     */
    private function edges(array $policies, array $gates): array
    {
        $edges = [];
        $seen = [];

        foreach ($policies as $policy) {
            foreach ([...$this->modelEdges($policy), ...$this->checkEdges($policy->id(), $policy->checks)] as $edge) {
                if (!isset($seen[$edge->id()])) {
                    $seen[$edge->id()] = true;
                    $edges[] = $edge;
                }
            }
        }

        foreach ($gates as $gate) {
            foreach ([...$this->checkEdges($gate->id(), $gate->checks), ...$this->handlerEdges($gate)] as $edge) {
                if (!isset($seen[$edge->id()])) {
                    $seen[$edge->id()] = true;
                    $edges[] = $edge;
                }
            }
        }

        return $edges;
    }

    /**
     * The gate → policy edge, where a gate is backed by a policy method.
     *
     * `Gate::define('view-reports', [ReportPolicy::class, 'view'])` reaches
     * that policy as surely as any `authorize()` call does. Without this
     * edge the handler is extracted and then unused, and the policy behind
     * a working gate reports as a rule nothing checks.
     *
     * @return list<Edge>
     */
    private function handlerEdges(GateData $gate): array
    {
        if ($gate->handler === null || !str_contains($gate->handler, '::')) {
            return [];
        }

        [$class, $method] = explode('::', $gate->handler, 2);

        return [Edge::make(
            source: $gate->id(),
            target: NodeType::Policy->id($class),
            type: EdgeType::Calls,
            label: $method,
            metadata: [
                'handler' => $gate->handler,
                'ability' => $gate->ability,
            ],
        )];
    }

    /**
     * The policy → model edge, labelled so a guess reads as one.
     *
     * @return list<Edge>
     */
    private function modelEdges(PolicyData $policy): array
    {
        if ($policy->model === null || $policy->modelSource === null) {
            return [];
        }

        $declared = $policy->modelSource->isDeclared();

        return [Edge::make(
            source: $policy->id(),
            target: NodeType::Model->id($policy->model),
            type: EdgeType::Authorizes,
            label: $declared ? 'model' : 'model (inferred)',
            metadata: [
                'model' => $policy->model,
                'model_source' => $policy->modelSource->value,
                'declared' => $declared,
            ],
        )];
    }

    /**
     * One Calls edge per checking class.
     *
     * Per class, not per call site: Edge::make derives an edge's ID from
     * source, target and type, so two edges between the same pair would
     * collapse into one and lose a label.
     *
     * @param list<AbilityCheck> $checks
     *
     * @return list<Edge>
     */
    private function checkEdges(string $target, array $checks): array
    {
        // Grouped by source node, not by class: two routes in one file are
        // two sources, while every check in one class is one edge.
        $bySource = [];

        foreach ($checks as $check) {
            $source = $this->sourceId($check);

            if ($source === null) {
                continue;
            }

            $bySource[$source] ??= [];
            $bySource[$source][] = $check;
        }

        $edges = [];

        foreach ($bySource as $source => $mine) {
            $abilities = [];

            foreach ($mine as $check) {
                $abilities[$check->ability] = true;
            }

            $names = array_keys($abilities);
            $enforced = array_filter($mine, static fn(AbilityCheck $c): bool => $c->style->enforces());

            $edges[] = Edge::make(
                source: $source,
                target: $target,
                type: EdgeType::Calls,
                label: count($names) === 1 ? $names[0] : count($names) . ' abilities',
                metadata: [
                    'abilities' => $names,
                    'checks' => array_map(static fn(AbilityCheck $c): array => $c->toArray(), $mine),
                    'enforced' => $enforced !== [],
                ],
            );
        }

        return $edges;
    }

    /**
     * The node ID of a checking class, by namespace.
     *
     * A route file is not a class and has no node of its own, so checks
     * from one contribute to the policy's metadata but start no edge:
     * pointing at an invented node would be worse than pointing at
     * nothing.
     */
    private function checkerId(string $class): ?string
    {
        foreach (self::CHECKER_TYPES as $prefix => $type) {
            if (str_starts_with($class, $prefix)) {
                return $type->id($class);
            }
        }

        return null;
    }

    /**
     * The node a check starts from.
     *
     * A check written in a class body starts at that class. One written on
     * a route starts at the route itself, which is the only way a policy
     * authorized by `can:` middleware alone gets anything pointing at it —
     * the route file is not a class and has no node of its own.
     */
    private function sourceId(AbilityCheck $check): ?string
    {
        if ($check->route !== null) {
            return NodeType::Route->id($check->route);
        }

        return $this->checkerId($check->class);
    }

    /**
     * @param list<PolicyData> $policies
     * @param list<GateData> $gates
     * @param list<AbilityCheck> $checks
     *
     * @return array<string, int|float|string|bool>
     */
    private function metadata(array $policies, array $gates, array $checks, int $unresolved): array
    {
        $abilities = 0;
        $unimplemented = 0;
        $behind = $this->policiesBehindGates($gates);

        foreach ($policies as $policy) {
            $abilities += count($policy->abilities);
            $unimplemented += count($policy->unimplementedAbilities());
        }

        return [
            'policies' => count($policies),
            'gates' => count($gates),
            'abilities' => $abilities,
            'checks' => count($checks),
            'unresolved_checks' => $unresolved,
            'policies_checked' => count(array_filter($policies, static fn(PolicyData $p): bool => $p->checked())),
            'policies_never_checked' => count(array_filter(
                $policies,
                fn(PolicyData $p): bool => !$p->checked() && !$p->abstract && !isset($behind[$p->fqcn]),
            )),
            'policies_registered' => count(array_filter($policies, static fn(PolicyData $p): bool => $p->registered)),
            'policies_with_before_hook' => count(
                array_filter($policies, static fn(PolicyData $p): bool => $p->beforeHook),
            ),
            'policies_advisory_only' => count(
                array_filter($policies, static fn(PolicyData $p): bool => $p->advisoryOnly()),
            ),
            'models_inferred' => count(array_filter(
                $policies,
                static fn(PolicyData $p): bool => $p->modelSource === ModelSource::Convention,
            )),
            'unimplemented_abilities' => $unimplemented,
            'gates_never_checked' => count(array_filter($gates, static fn(GateData $g): bool => !$g->checked())),
            'files_analyzed' => count(array_filter($this->parsed, static fn(?ParsedFile $p): bool => $p !== null)),
            'files_skipped' => count(array_filter($this->parsed, static fn(?ParsedFile $p): bool => $p === null)),
        ];
    }

    /**
     * Parse once per file per run, remembering failures.
     *
     * @param list<AnalysisError> $errors
     */
    private function parse(FileReference $file, array &$errors): ?ParsedFile
    {
        if (array_key_exists($file->absolutePath, $this->parsed)) {
            return $this->parsed[$file->absolutePath];
        }

        try {
            $parsed = $this->parser->parse($file->absolutePath);

            $this->parsed[$file->absolutePath] = $parsed instanceof ParsedFile ? $parsed : null;
        } catch (ParserException $e) {
            $this->logger->warning('Policy analyzer could not parse a file', [
                'path' => $file->path,
                'error' => $e->getMessage(),
            ]);

            $this->parsed[$file->absolutePath] = null;

            $errors[] = new AnalysisError(
                analyzer: $this->name(),
                severity: Severity::Warning,
                message: "Could not parse {$file->path}: {$e->getMessage()}",
                file: $file->path,
                exception: $e::class,
            );
        }

        return $this->parsed[$file->absolutePath];
    }
}
