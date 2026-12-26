<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Models\Enums;

/**
 * The Eloquent relationship methods a model body can declare.
 *
 * Cases are the method names exactly as they are written
 * (`hasMany`, `belongsToMany`), because the method call *is* the
 * declaration: `public function orders() { return $this->hasMany(...) }`.
 * Matching on the name is therefore reading the code, not guessing at
 * it, which is what keeps relationship extraction a fact rather than an
 * inference.
 */
enum RelationType: string
{
    case HasOne = 'hasOne';
    case HasMany = 'hasMany';
    case BelongsTo = 'belongsTo';
    case BelongsToMany = 'belongsToMany';
    case HasOneThrough = 'hasOneThrough';
    case HasManyThrough = 'hasManyThrough';
    case MorphTo = 'morphTo';
    case MorphOne = 'morphOne';
    case MorphMany = 'morphMany';
    case MorphToMany = 'morphToMany';
    case MorphedByMany = 'morphedByMany';

    /**
     * Whether this relationship yields a collection rather than a single
     * model — the difference between `$user->orders` being iterable and
     * `$order->user` being one record.
     */
    public function isToMany(): bool
    {
        return match ($this) {
            self::HasMany, self::BelongsToMany, self::HasManyThrough,
            self::MorphMany, self::MorphToMany, self::MorphedByMany => true,
            default => false,
        };
    }

    /**
     * Whether the related model is polymorphic.
     *
     * This matters to a consumer: a polymorphic relation's target is
     * decided at runtime by a stored type column, so for MorphTo there
     * is no related model to draw an edge to, and reporting one would be
     * a fabrication.
     */
    public function isPolymorphic(): bool
    {
        return match ($this) {
            self::MorphTo, self::MorphOne, self::MorphMany,
            self::MorphToMany, self::MorphedByMany => true,
            default => false,
        };
    }

    /**
     * `morphTo()` is the one relation that names no related class at
     * all — its target is whatever the type column holds.
     */
    public function hasKnownTarget(): bool
    {
        return $this !== self::MorphTo;
    }

    /**
     * Every method name that declares a relationship.
     *
     * @return list<string>
     */
    public static function methodNames(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}
