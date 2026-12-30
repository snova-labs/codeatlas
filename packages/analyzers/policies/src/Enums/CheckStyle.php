<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies\Enums;

/**
 * How an authorization check was written.
 *
 * The distinction worth keeping is whether a failed check stops the
 * request or merely returns false. `authorize()` throws, so the code
 * after it cannot run unauthorized. `allows()` returns a boolean, and a
 * boolean that nothing branches on authorizes nothing at all — a bug
 * that reads exactly like a working check unless the style is recorded.
 */
enum CheckStyle: string
{
    /** `$this->authorize('view', $order)` in a controller. */
    case Authorize = 'authorize';

    /** `Gate::authorize('view', $order)`. */
    case GateAuthorize = 'gate_authorize';

    /** `Gate::allows('view', $order)`. */
    case GateAllows = 'gate_allows';

    /** `Gate::denies('view', $order)`. */
    case GateDenies = 'gate_denies';

    /** `Gate::any(['view', 'update'], $order)`. */
    case GateAny = 'gate_any';

    /** `Gate::none(['view', 'update'], $order)`. */
    case GateNone = 'gate_none';

    /** `$user->can('view', $order)`. */
    case Can = 'can';

    /** `$user->cannot('view', $order)`. */
    case Cannot = 'cannot';

    /** `->middleware('can:view,order')` on a route. */
    case Middleware = 'middleware';

    /**
     * Whether a failed check stops the request by itself.
     *
     * The boolean forms do not: something has to act on what they
     * return.
     */
    public function enforces(): bool
    {
        return match ($this) {
            self::Authorize, self::GateAuthorize, self::Middleware => true,
            default => false,
        };
    }
}
