<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Events\Enums;

/**
 * The form a dispatch site took.
 *
 * Laravel accepts several, and which one a codebase uses is worth seeing:
 * `OrderPlaced::dispatch(...)` and `event(new OrderPlaced(...))` are the
 * same thing to the framework but not to someone reading for a pattern.
 */
enum DispatchStyle: string
{
    /** `event(new OrderPlaced($order))` */
    case Helper = 'helper';

    /** `OrderPlaced::dispatch($order)` — the Dispatchable trait. */
    case Static_ = 'static';

    /** `Event::dispatch(new OrderPlaced($order))` */
    case Facade = 'facade';

    /** `$dispatcher->dispatch(new OrderPlaced($order))` */
    case Instance = 'instance';

    /**
     * `protected $dispatchesEvents = ['created' => OrderPlaced::class]`
     * on an Eloquent model — Laravel fires it, so the model really does
     * dispatch the event even though no call site says so.
     */
    case ModelDeclaration = 'model_declaration';

    /**
     * Whether a call site in the code produced this, as opposed to a
     * declaration the framework acts on.
     */
    public function isCallSite(): bool
    {
        return $this !== self::ModelDeclaration;
    }
}
