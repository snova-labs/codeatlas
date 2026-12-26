<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Jobs\DTOs;

use CodeAtlas\Analyzers\Jobs\Enums\DispatchStyle;

/**
 * One place a job is dispatched from.
 */
final readonly class DispatchSite
{
    public function __construct(
        public string $job,
        public string $class,
        public ?string $method,
        public DispatchStyle $style,
        public int $line,
        /** Whether a delay was applied: `->delay(now()->addMinutes(5))`. */
        public bool $delayed = false,
    ) {}

    /** `App\Services\OrderService::place`, or the bare class. */
    public function origin(): string
    {
        return $this->method === null ? $this->class : $this->class . '::' . $this->method;
    }

    /**
     * @return array{origin: string, class: string, method: string|null, style: string, line: int, delayed: bool}
     */
    public function toArray(): array
    {
        return [
            'origin' => $this->origin(),
            'class' => $this->class,
            'method' => $this->method,
            'style' => $this->style->value,
            'line' => $this->line,
            'delayed' => $this->delayed,
        ];
    }
}
