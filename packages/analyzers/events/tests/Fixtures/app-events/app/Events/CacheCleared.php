<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A marker event: no payload, no listeners, never dispatched. */
final class CacheCleared
{
    use Dispatchable;
}
