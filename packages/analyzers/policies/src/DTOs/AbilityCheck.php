<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies\DTOs;

use CodeAtlas\Analyzers\Policies\Enums\CheckStyle;

/**
 * One place an ability is checked: who checks it, which ability, and how.
 *
 * The subject is the model or class the check was made against, where the
 * call named one. It is what pairs a bare ability name like `view` with
 * the policy that implements it — without it, `view` could belong to any
 * policy in the application.
 */
final readonly class AbilityCheck
{
    public function __construct(
        /** The class containing the check. */
        public string $class,
        /** The method containing it, or null at class level. */
        public ?string $method,
        public string $ability,
        public CheckStyle $style,
        /** The model or class checked against, where the call names one. */
        public ?string $subject,
        public int $line,
        /**
         * The route node qualifier this check sits on, e.g. `get::/invoices/{invoice}`,
         * or null for a check written inside a class body.
         */
        public ?string $route = null,
    ) {}

    /**
     * @return array{
     *     class: string,
     *     method: string|null,
     *     ability: string,
     *     style: string,
     *     subject: string|null,
     *     enforces: bool,
     *     line: int
     * }
     */
    public function toArray(): array
    {
        return [
            'class' => $this->class,
            'method' => $this->method,
            'ability' => $this->ability,
            'style' => $this->style->value,
            'subject' => $this->subject,
            'enforces' => $this->style->enforces(),
            'route' => $this->route,
            'line' => $this->line,
        ];
    }
}
