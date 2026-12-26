<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Events\DTOs;

use CodeAtlas\Analyzers\Events\Enums\ListenerSource;

/**
 * One listener, and the event it handles.
 *
 * `handles` is nullable on purpose. A listener registered only by a
 * closure, or one whose `handle()` takes no typed parameter, genuinely has
 * no event CodeAtlas can name without running the application — and
 * reporting that honestly is worth more than guessing from the class name.
 */
final readonly class ListenerData
{
    /**
     * @param list<string> $methods Public method names, `handle` included
     */
    public function __construct(
        public string $fqcn,
        public string $name,
        public ?string $namespace,
        public ?string $handles,
        public ?ListenerSource $source,
        public bool $queued,
        public ?string $queue,
        public ?string $connection,
        public bool $abstract,
        public array $methods = [],
        public ?int $line = null,
    ) {}

    public function id(): string
    {
        return 'listener::' . $this->fqcn;
    }

    /**
     * The same listener with its event supplied from elsewhere — a
     * `$listen` array, say, when the class itself only type-hints.
     *
     * The stronger source wins, so a declared mapping is never downgraded
     * by a later type-hint reading of the same pair.
     */
    public function withEvent(string $event, ListenerSource $source): self
    {
        if ($this->source !== null && $this->source->rank() >= $source->rank()) {
            return $this;
        }

        return new self(
            fqcn: $this->fqcn,
            name: $this->name,
            namespace: $this->namespace,
            handles: $event,
            source: $source,
            queued: $this->queued,
            queue: $this->queue,
            connection: $this->connection,
            abstract: $this->abstract,
            methods: $this->methods,
            line: $this->line,
        );
    }

    /**
     * The listener as it appears inside an event's `listeners` array.
     *
     * Shaped by JSON_SCHEMA.md's Events Result; `source` is the addition
     * this analyzer documents there.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'fqcn' => $this->fqcn,
            'name' => $this->name,
            'queued' => $this->queued,
            'queue' => $this->queue,
            'connection' => $this->connection,
            'source' => $this->source?->value,
        ];
    }

    /**
     * The listener as its own node's metadata.
     *
     * @return array<string, mixed>
     */
    public function toNodeArray(): array
    {
        return [
            ...$this->toArray(),
            'namespace' => $this->namespace,
            'handles' => $this->handles,
            'abstract' => $this->abstract,
            'methods' => $this->methods,
        ];
    }
}
