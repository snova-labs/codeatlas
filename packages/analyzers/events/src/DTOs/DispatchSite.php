<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Events\DTOs;

use CodeAtlas\Analyzers\Events\Enums\DispatchStyle;

/**
 * One place an event is dispatched from.
 *
 * `class` is the dispatching class and `method` the function it happened
 * in, so the pair reads as the `App\Services\OrderService::place` that
 * JSON_SCHEMA.md's `dispatched_by` asks for.
 */
final readonly class DispatchSite
{
    public function __construct(
        public string $event,
        public string $class,
        public ?string $method,
        public DispatchStyle $style,
        public int $line,
    ) {}

    /**
     * `Class::method`, or the bare class where the dispatch happened
     * outside any method.
     */
    public function origin(): string
    {
        return $this->method === null ? $this->class : "{$this->class}::{$this->method}";
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'origin' => $this->origin(),
            'class' => $this->class,
            'method' => $this->method,
            'style' => $this->style->value,
            'line' => $this->line,
        ];
    }
}
