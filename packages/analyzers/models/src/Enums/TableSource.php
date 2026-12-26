<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Models\Enums;

/**
 * How a model's table name was determined.
 *
 * The same distinction the repository analyzer draws for models, for the
 * same reason: `protected $table = 'people'` is a fact about the code,
 * while a name derived from the class is CodeAtlas guessing what Laravel
 * would compute at runtime. Those guesses are usually right and
 * occasionally wrong, and a consumer that cannot tell them apart will
 * trust the wrong one.
 *
 * CodeAtlas never executes application code (CLAUDE.md), so it cannot
 * ask Laravel's inflector what a class pluralizes to — see
 * TableInference for what the convention route can and cannot do.
 */
enum TableSource: string
{
    /** `protected $table = 'orders';` — stated outright. */
    case Declared = 'declared';

    /** Derived from the class name by Laravel's naming convention. */
    case Convention = 'convention';

    public function isDeclared(): bool
    {
        return $this === self::Declared;
    }
}
