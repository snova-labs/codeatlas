<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Jobs;

use CodeAtlas\Analyzers\Jobs\DTOs\DispatchSite;
use CodeAtlas\Analyzers\Jobs\DTOs\JobChain;
use CodeAtlas\Analyzers\Jobs\DTOs\JobData;
use CodeAtlas\Analyzers\Jobs\Enums\DispatchStyle;
use CodeAtlas\Analyzers\Jobs\Extraction\ChainExtractor;
use CodeAtlas\Analyzers\Jobs\Extraction\DispatchExtractor;
use CodeAtlas\Analyzers\Jobs\Extraction\JobExtractor;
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
 * Extracts Laravel's queue system: job classes, their queue configuration,
 * the chains and batches they run in, and the places each is dispatched.
 *
 * `job::` endpoints have been emitted by the event analyzer since v0.4.0,
 * where a job dispatches an event; they now carry their own retry policy,
 * uniqueness contract and dispatch sites.
 *
 * Two readings here are the interesting ones, and both are kept rather
 * than flattened.
 *
 * A **dispatch style** decides whether the job queues at all:
 * `dispatchSync` and `dispatchAfterResponse` run it in the same process,
 * so a ShouldQueue job reached only those ways is queued in name alone.
 * That is invisible from the class and worth surfacing.
 *
 * A **chain** is ordered and a batch is not. A chain's second job runs only
 * if the first succeeded, so the order is kept as written and becomes
 * job → job edges.
 *
 * Output:
 *   - one job node per class (ID: job::{fqcn} — what the event analyzer
 *     already targets)
 *   - Queues edges dispatcher → job, one per dispatching class
 *   - Queues edges job → job for each link in a chain
 */
final class JobAnalyzer implements AnalyzerInterface
{
    /**
     * Where a dispatching class sits in the graph, by namespace, so a
     * Queues edge starts from the node another analyzer already emitted
     * rather than from an invented one.
     *
     * Deliberately the same table the event analyzer uses: the node ID
     * convention is the contract between analyzers.
     */
    private const DISPATCHER_TYPES = [
        'App\\Http\\Controllers\\' => NodeType::Controller,
        'App\\Services\\' => NodeType::Service,
        'App\\Repositories\\' => NodeType::Repository,
        'App\\Models\\' => NodeType::Model,
        'App\\Jobs\\' => NodeType::Job,
        'App\\Listeners\\' => NodeType::Listener,
        'App\\Console\\Commands\\' => NodeType::Command,
    ];

    /**
     * File types searched for dispatch sites. A job is queued from
     * wherever the work starts, so this is deliberately wide — but a fixed
     * list rather than "every file", because parsing Blade views to find a
     * `dispatch()` call costs more than it returns.
     */
    private const DISPATCH_SOURCES = [
        FileType::Controller,
        FileType::Service,
        FileType::Repository,
        FileType::Model,
        FileType::Job,
        FileType::Listener,
        FileType::Command,
        FileType::Event,
        FileType::Provider,
    ];

    /**
     * Files already parsed this run, by absolute path. Null marks one that
     * would not parse, so a broken file is reported once rather than on
     * every pass that reaches it.
     *
     * @var array<string, ParsedFile|null>
     */
    private array $parsed = [];

    /**
     * Where each job class was found, so a node can carry its file. Keyed
     * by FQCN, and absent for a class named only by a dispatch site or a
     * chain — which is what marks it referenced-only.
     *
     * @var array<string, FileReference>
     */
    private array $files = [];

    public function __construct(
        private readonly ParserInterface $parser,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function name(): string
    {
        return 'jobs';
    }

    public function supportedNodeTypes(): array
    {
        return [NodeType::Job];
    }

    public function analyze(ProjectContext $context): AnalysisResult
    {
        [$jobs, $jobErrors] = $this->jobs($context);
        [$sites, $chains, $batches, $dispatchErrors] = $this->dispatches($context);

        $errors = [...$jobErrors, ...$dispatchErrors];
        $wired = $this->wire($jobs, $sites, $chains);

        return new AnalysisResult(
            analyzer: $this->name(),
            nodes: $this->nodes($wired),
            edges: $this->edges($wired),
            metadata: [
                'jobs' => count($wired),
                'queued_jobs' => count(array_filter($wired, static fn(JobData $j): bool => $j->queued)),
                'dispatch_sites' => array_sum(array_map(count(...), $sites)),
                'jobs_dispatched' => count(array_filter($wired, static fn(JobData $j): bool => $j->dispatched())),
                'jobs_never_dispatched' => count(
                    array_filter($wired, static fn(JobData $j): bool => !$j->dispatched()),
                ),
                'queued_in_name_only' => count(
                    array_filter($wired, static fn(JobData $j): bool => $j->queuedInNameOnly()),
                ),
                'unique_jobs' => count(array_filter($wired, static fn(JobData $j): bool => $j->uniqueness !== null)),
                'batchable_jobs' => count(array_filter($wired, static fn(JobData $j): bool => $j->batchable)),
                'chains' => count($chains),
                'batches' => count($batches),
                'files_analyzed' => count(array_filter($this->parsed, static fn(?ParsedFile $p): bool => $p !== null)),
                'files_skipped' => count(array_filter($this->parsed, static fn(?ParsedFile $p): bool => $p === null)),
            ],
            errors: $errors,
        );
    }

    /**
     * @return array{0: array<string, JobData>, 1: list<AnalysisError>}
     */
    private function jobs(ProjectContext $context): array
    {
        $jobs = [];
        $errors = [];

        foreach ($context->filesOfType(FileType::Job) as $file) {
            $parsed = $this->parse($file, $errors);

            if ($parsed === null) {
                continue;
            }

            foreach ((new JobExtractor($parsed))->extractAll() as $job) {
                $jobs[$job->fqcn] = $job;
                $this->files[$job->fqcn] = $file;
            }
        }

        return [$jobs, $errors];
    }

    /**
     * @return array{
     *     0: array<string, list<DispatchSite>>,
     *     1: list<JobChain>,
     *     2: list<JobChain>,
     *     3: list<AnalysisError>
     * }
     */
    private function dispatches(ProjectContext $context): array
    {
        $byJob = [];
        $chains = [];
        $batches = [];
        $errors = [];

        foreach (self::DISPATCH_SOURCES as $type) {
            foreach ($context->filesOfType($type) as $file) {
                $parsed = $this->parse($file, $errors);

                if ($parsed === null) {
                    continue;
                }

                foreach ((new DispatchExtractor($parsed))->extract() as $site) {
                    $byJob[$site->job] ??= [];
                    $byJob[$site->job][] = $site;
                }

                $found = new ChainExtractor($parsed);
                $chains = [...$chains, ...$found->chains()];
                $batches = [...$batches, ...$found->batches()];
            }
        }

        return [$byJob, $chains, $batches, $errors];
    }

    /**
     * Attach dispatch sites and chains to the jobs they name, and invent a
     * referenced-only job for any class named by a dispatch or a chain
     * that no file under app/Jobs declared.
     *
     * @param array<string, JobData> $jobs
     * @param array<string, list<DispatchSite>> $sites
     * @param list<JobChain> $chains
     *
     * @return list<JobData>
     */
    private function wire(array $jobs, array $sites, array $chains): array
    {
        foreach (array_keys($sites) as $fqcn) {
            $jobs[$fqcn] ??= $this->referenced($fqcn);
        }

        foreach ($chains as $chain) {
            foreach ($chain->jobs as $fqcn) {
                $jobs[$fqcn] ??= $this->referenced($fqcn);
            }
        }

        $wired = [];

        foreach ($jobs as $fqcn => $job) {
            $mine = array_values(array_filter(
                $chains,
                static fn(JobChain $c): bool => in_array($fqcn, $c->jobs, true),
            ));

            $wired[] = $job->with($sites[$fqcn] ?? [], $mine);
        }

        return $wired;
    }

    /**
     * A job named by a dispatch or a chain whose class is not in the
     * scanned source — a package's job, or one outside app/Jobs.
     *
     * Emitted as a real node rather than left to the UI to synthesize,
     * tagged so a reader can see the difference.
     */
    private function referenced(string $fqcn): JobData
    {
        $parts = explode('\\', $fqcn);
        $name = array_pop($parts) ?: $fqcn;

        return new JobData(
            fqcn: $fqcn,
            name: $name,
            namespace: $parts === [] ? null : implode('\\', $parts),
            queue: null,
            connection: null,
            tries: null,
            timeout: null,
            backoff: [],
            uniqueness: null,
            batchable: false,
            queued: false,
            abstract: false,
            middleware: [],
            methods: [],
            dispatchSites: [],
            chains: [],
            line: 0,
        );
    }

    /**
     * @param list<JobData> $jobs
     *
     * @return list<Node>
     */
    private function nodes(array $jobs): array
    {
        $nodes = [];
        $seen = [];

        foreach ($jobs as $job) {
            if (isset($seen[$job->id()])) {
                continue;
            }

            $seen[$job->id()] = true;
            $known = isset($this->files[$job->fqcn]);

            $nodes[] = Node::make(
                type: NodeType::Job,
                qualifier: $job->fqcn,
                label: $job->name,
                group: $job->namespace,
                file: $this->files[$job->fqcn] ?? null,
                metadata: [...$job->toArray(), 'referenced_only' => !$known],
                tags: $this->tags($job, $known),
            );
        }

        return $nodes;
    }

    /**
     * @return list<string>
     */
    private function tags(JobData $job, bool $known): array
    {
        $tags = [];

        if ($job->queued) {
            $tags[] = 'queued';
        }

        if ($job->uniqueness !== null) {
            $tags[] = $job->uniqueness->value;
        }

        if ($job->batchable) {
            $tags[] = 'batchable';
        }

        if ($known && !$job->dispatched()) {
            $tags[] = 'never-dispatched';
        }

        if ($job->queuedInNameOnly()) {
            $tags[] = 'not-actually-queued';
        }

        if (!$known) {
            $tags[] = 'referenced';
        }

        return $tags;
    }

    /**
     * One Queues edge per dispatching class, and one per chain link.
     *
     * Per dispatching class, not per call site: Edge::make derives an
     * edge's ID from source, target and type, so two edges between the
     * same pair would collapse into one and lose a label.
     *
     * @param list<JobData> $jobs
     *
     * @return list<Edge>
     */
    private function edges(array $jobs): array
    {
        $edges = [];
        $seen = [];

        // Dispatch edges first, then chain edges, so that a class which
        // both dispatches a job directly and chains it keeps the richer
        // dispatch edge rather than whichever came first.
        foreach ([$this->dispatchEdges(...), $this->chainEdges(...)] as $pass) {
            foreach ($jobs as $job) {
                foreach ($pass($job) as $edge) {
                    if (!isset($seen[$edge->id()])) {
                        $seen[$edge->id()] = true;
                        $edges[] = $edge;
                    }
                }
            }
        }

        return $edges;
    }

    /**
     * @return list<Edge>
     */
    private function dispatchEdges(JobData $job): array
    {
        $byClass = [];

        foreach ($job->dispatchSites as $site) {
            $byClass[$site->class] ??= [];
            $byClass[$site->class][] = $site;
        }

        $edges = [];

        foreach ($byClass as $class => $sites) {
            $source = $this->nodeIdFor($class);

            if ($source === null || $source === $job->id()) {
                continue;
            }

            $methods = [];
            $queued = false;

            foreach ($sites as $site) {
                if ($site->method !== null) {
                    $methods[$site->method] = true;
                }

                if ($site->style->isQueued()) {
                    $queued = true;
                }
            }

            $names = array_keys($methods);

            $edges[] = Edge::make(
                source: $source,
                target: $job->id(),
                type: EdgeType::Queues,
                label: count($names) === 1 ? $names[0] . '()' : ($queued ? 'queues' : 'runs inline'),
                metadata: [
                    'methods' => $names,
                    'styles' => array_values(array_unique(
                        array_map(static fn(DispatchSite $s): string => $s->style->value, $sites),
                    )),
                    'queued' => $queued,
                ],
            );
        }

        return $edges;
    }

    /**
     * The edges a chain contributes: job → job for each link, and one from
     * the class that declared the chain to its head job.
     *
     * The head edge matters because `Bus::chain([A, B])->dispatch()` is not
     * a dispatch call — DispatchExtractor does not see it — so without it
     * the chain floats in the graph with nothing pointing into it. Only the
     * head: B is reached through A, not through the declaring class.
     *
     * @return list<Edge>
     */
    private function chainEdges(JobData $job): array
    {
        $edges = [];

        foreach ($job->chains as $chain) {
            if (($chain->jobs[0] ?? null) !== $job->fqcn) {
                continue;
            }

            $source = $this->nodeIdFor($chain->class);

            if ($source === null || $source === $job->id()) {
                continue;
            }

            $edges[] = Edge::make(
                source: $source,
                target: $job->id(),
                type: EdgeType::Queues,
                label: $chain->method . '()',
                metadata: [
                    'methods' => [$chain->method],
                    'styles' => [DispatchStyle::Chain->value],
                    'queued' => true,
                    'chain_head' => true,
                ],
            );
        }

        foreach ($job->successors() as $next) {
            $edges[] = Edge::make(
                source: $job->id(),
                target: NodeType::Job->id($next),
                type: EdgeType::Queues,
                label: 'then',
                metadata: ['chained' => true],
            );
        }

        return $edges;
    }

    /**
     * The graph ID for a dispatching class, or null when no analyzer owns
     * a node for it — better no edge than one pointing at nothing.
     */
    private function nodeIdFor(string $fqcn): ?string
    {
        foreach (self::DISPATCHER_TYPES as $prefix => $type) {
            if (str_starts_with($fqcn, $prefix)) {
                return $type->id($fqcn);
            }
        }

        return null;
    }

    /**
     * @param list<AnalysisError> $errors
     */
    private function parse(FileReference $file, array &$errors): ?ParsedFile
    {
        if (array_key_exists($file->absolutePath, $this->parsed)) {
            return $this->parsed[$file->absolutePath];
        }

        try {
            $parsed = $this->parser->parse($file->absolutePath);
            assert($parsed instanceof ParsedFile);
            $this->parsed[$file->absolutePath] = $parsed;

            return $parsed;
        } catch (ParserException $e) {
            $this->parsed[$file->absolutePath] = null;
            $this->logger->warning('Skipping unparseable file {path}: {message}', [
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

            return null;
        }
    }
}
