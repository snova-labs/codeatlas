<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies\Enums;

/**
 * How a policy's model was determined.
 *
 * Nothing in PHP states which model a policy guards. Laravel finds out
 * four ways, and they are not equally reliable: a registration says so
 * outright, while the naming convention is a guess that happens to be
 * right most of the time. A map that renders a guess with the same
 * confidence as a declaration is worse than one that admits the
 * difference, so which route produced the model travels with it.
 *
 * Ordered by confidence, highest first. ModelInference takes the first
 * that yields a result.
 */
enum ModelSource: string
{
    /** `$policies = [Order::class => OrderPolicy::class]`, or `Gate::policy(...)`. */
    case Registered = 'registered';

    /** `#[UsePolicy(OrderPolicy::class)]` on the model itself. */
    case Attribute = 'attribute';

    /** An ability's second parameter: `view(User $user, Order $order)`. */
    case TypeHint = 'type_hint';

    /** `OrderPolicy` => `App\Models\Order`, by Laravel's auto-discovery. */
    case Convention = 'convention';

    /**
     * Confidence order, highest first.
     *
     * @return list<self>
     */
    public static function byConfidence(): array
    {
        return [self::Registered, self::Attribute, self::TypeHint, self::Convention];
    }

    /**
     * Whether something in the code states this pairing, rather than it
     * being read off a name.
     *
     * Only Convention is a guess: the other three are each written down
     * somewhere, even if a type hint states it only in passing.
     */
    public function isDeclared(): bool
    {
        return $this !== self::Convention;
    }
}
