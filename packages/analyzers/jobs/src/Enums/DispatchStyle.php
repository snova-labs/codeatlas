<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Jobs\Enums;

/**
 * The form a job dispatch took.
 *
 * Laravel offers several, and they are not interchangeable: two of them
 * mean the job never reaches a queue at all, which is exactly the kind of
 * thing an architecture map should show rather than flatten.
 */
enum DispatchStyle: string
{
    /** `dispatch(new SendInvoice($order))` */
    case Helper = 'helper';

    /** `SendInvoice::dispatch($order)` */
    case Static_ = 'static';

    /** `Bus::dispatch(new SendInvoice($order))` */
    case Facade = 'facade';

    /** `$bus->dispatch(new SendInvoice($order))` */
    case Instance = 'instance';

    /** `SendInvoice::dispatchSync($order)` — runs inline, never queued. */
    case Sync = 'sync';

    /** `SendInvoice::dispatchAfterResponse($order)` — inline, after the response. */
    case AfterResponse = 'after_response';

    /** A link in a `Bus::chain([...])` or `->chain([...])`. */
    case Chain = 'chain';

    /** A member of a `Bus::batch([...])`. */
    case Batch = 'batch';

    /**
     * Whether this dispatch actually puts the job on a queue.
     *
     * `dispatchSync` and `dispatchAfterResponse` run the job in the same
     * process, so a job reached only those ways is queued in name alone —
     * worth seeing, since its whole point is usually to be queued.
     */
    public function isQueued(): bool
    {
        return $this !== self::Sync && $this !== self::AfterResponse;
    }
}
