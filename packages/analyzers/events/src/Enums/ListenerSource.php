<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Events\Enums;

/**
 * How a listener's event was established.
 *
 * Laravel offers three ways to wire a listener to an event, and they are
 * not equally certain. A `$listen` array names both sides outright. A
 * `handle()` type-hint relies on auto-discovery being on — true by default
 * in Laravel 11, but a project can disable it, in which case the pairing is
 * real in the code and absent at runtime. An `Event::listen()` call is a
 * registration CodeAtlas can read but whose arguments may be computed.
 *
 * The distinction travels with the listener rather than being flattened,
 * for the same reason the repository analyzer records ModelSource: a reader
 * deciding whether to trust a connection needs to know where it came from.
 */
enum ListenerSource: string
{
    /** Named in an EventServiceProvider's `$listen` array. */
    case Declared = 'declared';

    /** Inferred from the `handle()` signature, via auto-discovery. */
    case TypeHint = 'type_hint';

    /** Registered by an `Event::listen()` call. */
    case Runtime = 'runtime';

    /**
     * Whether the pairing was stated outright rather than inferred.
     */
    public function isDeclared(): bool
    {
        return $this === self::Declared;
    }

    /**
     * Precedence when more than one source names the same pairing. A
     * declared mapping outranks a type-hint, which outranks a call site.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Declared => 3,
            self::TypeHint => 2,
            self::Runtime => 1,
        };
    }
}
