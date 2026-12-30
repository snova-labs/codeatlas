<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies\DTOs;

use CodeAtlas\Contracts\Enums\NodeType;

/**
 * One ability registered with `Gate::define()`.
 *
 * A gate is the half of Laravel authorization that has no class of its
 * own: an ability name bound to a closure or a callable. It matters here
 * for two reasons. It is checked exactly like a policy ability, so it
 * belongs on the same map; and without it, every `can('view-reports')`
 * would look like a policy ability nothing implements, which is the one
 * finding this analyzer exists to make trustworthy.
 */
final readonly class GateData
{
    /**
     * @param list<AbilityCheck> $checks
     */
    public function __construct(
        public string $ability,
        /** The provider that defined it. */
        public ?string $definedIn,
        /** `Policy::method` where the handler is a callable, else null. */
        public ?string $handler,
        /** Whether the handler is an inline closure rather than a callable. */
        public bool $closure,
        public int $line,
        public array $checks = [],
    ) {}

    public function id(): string
    {
        return NodeType::Gate->id($this->ability);
    }

    /**
     * @param list<AbilityCheck> $checks
     */
    public function with(array $checks): self
    {
        return new self(
            ability: $this->ability,
            definedIn: $this->definedIn,
            handler: $this->handler,
            closure: $this->closure,
            line: $this->line,
            checks: $checks,
        );
    }

    public function checked(): bool
    {
        return $this->checks !== [];
    }

    /**
     * The classes that check this gate, each once, in first-seen order.
     *
     * @return list<string>
     */
    public function checkedBy(): array
    {
        $classes = [];

        foreach ($this->checks as $check) {
            $classes[$check->class] = true;
        }

        return array_keys($classes);
    }

    /**
     * @return array{
     *     id: string,
     *     ability: string,
     *     defined_in: string|null,
     *     handler: string|null,
     *     closure: bool,
     *     checked_by: list<string>,
     *     checks: list<array<string, mixed>>,
     *     line: int
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id(),
            'ability' => $this->ability,
            'defined_in' => $this->definedIn,
            'handler' => $this->handler,
            'closure' => $this->closure,
            'checked_by' => $this->checkedBy(),
            'checks' => array_map(static fn(AbilityCheck $c): array => $c->toArray(), $this->checks),
            'line' => $this->line,
        ];
    }
}
