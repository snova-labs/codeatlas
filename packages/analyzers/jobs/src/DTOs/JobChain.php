<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Jobs\DTOs;

/**
 * An ordered run of jobs declared with `Bus::chain([...])` or
 * `Job::withChain([...])`.
 *
 * Order is the whole point — each link runs only if the one before it
 * succeeded — so the list is kept as written rather than as a set.
 */
final readonly class JobChain
{
    /**
     * @param list<string> $jobs FQCNs, in the order they will run
     */
    public function __construct(
        public array $jobs,
        public string $class,
        public ?string $method,
        public int $line,
    ) {}

    /** `App\Services\OrderService::place`, or the bare class. */
    public function origin(): string
    {
        return $this->method === null ? $this->class : $this->class . '::' . $this->method;
    }

    /** The job that runs after the given one, if the chain names one. */
    public function successorOf(string $job): ?string
    {
        $at = array_search($job, $this->jobs, true);

        if ($at === false) {
            return null;
        }

        return $this->jobs[$at + 1] ?? null;
    }

    /**
     * @return array{jobs: list<string>, origin: string, line: int}
     */
    public function toArray(): array
    {
        return [
            'jobs' => $this->jobs,
            'origin' => $this->origin(),
            'line' => $this->line,
        ];
    }
}
