<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Jobs\DTOs;

use CodeAtlas\Analyzers\Jobs\Enums\UniquenessKind;
use CodeAtlas\Contracts\Enums\NodeType;

/**
 * One job class, as the schema's `Jobs Result` describes it.
 */
final readonly class JobData
{
    /**
     * @param list<int> $backoff
     * @param list<string> $middleware
     * @param list<string> $methods
     * @param list<DispatchSite> $dispatchSites
     * @param list<JobChain> $chains
     */
    public function __construct(
        public string $fqcn,
        public string $name,
        public ?string $namespace,
        public ?string $queue,
        public ?string $connection,
        public ?int $tries,
        public ?int $timeout,
        public array $backoff,
        public ?UniquenessKind $uniqueness,
        public bool $batchable,
        public bool $queued,
        public bool $abstract,
        public array $middleware,
        public array $methods,
        public array $dispatchSites,
        public array $chains,
        public int $line,
    ) {}

    public function id(): string
    {
        return NodeType::Job->id($this->fqcn);
    }

    /**
     * @param list<DispatchSite> $sites
     * @param list<JobChain> $chains
     */
    public function with(array $sites, array $chains): self
    {
        return new self(
            fqcn: $this->fqcn,
            name: $this->name,
            namespace: $this->namespace,
            queue: $this->queue,
            connection: $this->connection,
            tries: $this->tries,
            timeout: $this->timeout,
            backoff: $this->backoff,
            uniqueness: $this->uniqueness,
            batchable: $this->batchable,
            queued: $this->queued,
            abstract: $this->abstract,
            middleware: $this->middleware,
            methods: $this->methods,
            dispatchSites: $sites,
            chains: $chains,
            line: $this->line,
        );
    }

    public function dispatched(): bool
    {
        // A chained job has no dispatch call site of its own — the chain
        // puts it on the queue — so counting only call sites reported
        // every chained job as never dispatched while the graph showed an
        // edge queueing it.
        return $this->dispatchSites !== [] || $this->chains !== [];
    }

    /**
     * Whether every dispatch of this job runs it inline.
     *
     * A ShouldQueue job reached only by dispatchSync or
     * dispatchAfterResponse never actually queues, which is usually a
     * mistake and is invisible from the class alone.
     */
    public function queuedInNameOnly(): bool
    {
        // Guarded on the call sites themselves, not on dispatched():
        // that also counts chain membership now, and with no call sites
        // the loop below is vacuously true — which reported every
        // chain-only job as queued in name alone.
        if (!$this->queued || $this->dispatchSites === []) {
            return false;
        }

        // A chain puts the job on the queue, so one is enough to settle it.
        if ($this->chains !== []) {
            return false;
        }

        foreach ($this->dispatchSites as $site) {
            if ($site->style->isQueued()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Deduplicated origins, in first-seen order.
     *
     * @return list<string>
     */
    public function dispatchedBy(): array
    {
        $origins = [];

        foreach ($this->dispatchSites as $site) {
            $origins[$site->origin()] = true;
        }

        // Where a chain set the job in motion, the class that declared the
        // chain is the origin — including for a job further down it, which
        // a worker enqueues but that class put in the run.
        foreach ($this->chains as $chain) {
            $origins[$chain->origin()] = true;
        }

        return array_keys($origins);
    }

    /**
     * The jobs this one hands on to, across every chain it appears in.
     *
     * @return list<string>
     */
    public function successors(): array
    {
        $next = [];

        foreach ($this->chains as $chain) {
            $successor = $chain->successorOf($this->fqcn);

            if ($successor !== null) {
                $next[$successor] = true;
            }
        }

        return array_keys($next);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id(),
            'fqcn' => $this->fqcn,
            'name' => $this->name,
            'namespace' => $this->namespace,
            'queue' => $this->queue,
            'connection' => $this->connection,
            'tries' => $this->tries,
            'timeout' => $this->timeout,
            'backoff' => $this->backoff,
            'unique' => $this->uniqueness !== null,
            'uniqueness' => $this->uniqueness?->value,
            'batch' => $this->batchable,
            'queued' => $this->queued,
            'abstract' => $this->abstract,
            'chain' => $this->successors(),
            'chains' => array_map(static fn(JobChain $c): array => $c->toArray(), $this->chains),
            'middleware' => $this->middleware,
            'methods' => $this->methods,
            'dispatched_by' => $this->dispatchedBy(),
            'dispatch_sites' => array_map(static fn(DispatchSite $s): array => $s->toArray(), $this->dispatchSites),
        ];
    }
}
