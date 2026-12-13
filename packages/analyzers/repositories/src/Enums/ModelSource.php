<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Repositories\Enums;

/**
 * How a repository's model was inferred.
 *
 * The four routes to a model are not equally reliable, and a map that
 * presents a guess with the same confidence as a declaration is worse
 * than one that admits the difference. This enum is what lets a consumer
 * tell them apart: the UI can render a ReturnType inference more
 * tentatively than a Constructor one, and a reviewer can see why
 * CodeAtlas believes what it believes.
 *
 * Ordered by confidence, highest first. ModelInference takes the first
 * that yields a result.
 */
enum ModelSource: string
{
    /** `__construct(private User $model)` — the repository is handed its model. */
    case Constructor = 'constructor';

    /** `protected $model = User::class;` — declared, but not type-checked. */
    case Property = 'property';

    /** `User::query()->...` in a method body — used, but never declared. */
    case StaticCall = 'static_call';

    /** `public function find(int $id): ?User` — implied by what it returns. */
    case ReturnType = 'return_type';

    /**
     * Confidence order, highest first.
     *
     * @return list<self>
     */
    public static function byConfidence(): array
    {
        return [self::Constructor, self::Property, self::StaticCall, self::ReturnType];
    }

    /**
     * Whether this inference comes from a declaration rather than usage.
     * Declared sources survive refactoring of method bodies; inferred
     * ones do not, which is worth showing in an inspector.
     */
    public function isDeclared(): bool
    {
        return $this === self::Constructor || $this === self::Property;
    }
}
