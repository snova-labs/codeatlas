<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Events\DTOs;

/**
 * One event class: what it carries, who listens to it, and where it is
 * dispatched from.
 */
final readonly class EventData
{
    /**
     * @param list<array{name: string, type: string|null}> $properties
     * @param list<string> $interfaces
     * @param list<string> $traits
     * @param list<ListenerData> $listeners
     * @param list<DispatchSite> $dispatchSites
     */
    public function __construct(
        public string $fqcn,
        public string $name,
        public ?string $namespace,
        public array $properties,
        public array $interfaces,
        public array $traits,
        public bool $broadcast,
        public bool $abstract,
        public array $listeners = [],
        public array $dispatchSites = [],
        public ?int $line = null,
    ) {}

    public function id(): string
    {
        return 'event::' . $this->fqcn;
    }

    /**
     * The same event carrying the listeners and dispatch sites found
     * elsewhere in the project. The event class itself names neither.
     *
     * @param list<ListenerData> $listeners
     * @param list<DispatchSite> $sites
     */
    public function with(array $listeners, array $sites): self
    {
        return new self(
            fqcn: $this->fqcn,
            name: $this->name,
            namespace: $this->namespace,
            properties: $this->properties,
            interfaces: $this->interfaces,
            traits: $this->traits,
            broadcast: $this->broadcast,
            abstract: $this->abstract,
            listeners: $listeners,
            dispatchSites: $sites,
            line: $this->line,
        );
    }

    /**
     * Whether anything in the project dispatches this event.
     *
     * An event with listeners but no dispatch site is worth seeing: either
     * it fires from somewhere static analysis cannot follow, or it is dead.
     */
    public function dispatched(): bool
    {
        return $this->dispatchSites !== [];
    }

    /**
     * `Class::method` for each dispatch site, deduplicated and in the
     * order found — the `dispatched_by` of JSON_SCHEMA.md.
     *
     * @return list<string>
     */
    public function dispatchedBy(): array
    {
        $origins = [];

        foreach ($this->dispatchSites as $site) {
            $origin = $site->origin();

            if (!in_array($origin, $origins, true)) {
                $origins[] = $origin;
            }
        }

        return $origins;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'fqcn' => $this->fqcn,
            'name' => $this->name,
            'namespace' => $this->namespace,
            'listeners' => array_map(static fn(ListenerData $l): array => $l->toArray(), $this->listeners),
            'dispatched_by' => $this->dispatchedBy(),
            'dispatch_sites' => array_map(static fn(DispatchSite $s): array => $s->toArray(), $this->dispatchSites),
            'properties' => $this->properties,
            'implements_should_broadcast' => $this->broadcast,
            'abstract' => $this->abstract,
            'interfaces' => $this->interfaces,
            'traits' => $this->traits,
        ];
    }
}
