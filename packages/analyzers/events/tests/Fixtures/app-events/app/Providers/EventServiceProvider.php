<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\OrderPlaced;
use App\Events\OrderShipped;
use App\Listeners\RecordOrderMetrics;
use App\Listeners\TrackShipment;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;

final class EventServiceProvider extends ServiceProvider
{
    /**
     * Both array shapes Laravel accepts: a list of listeners, and a
     * single listener given on its own.
     *
     * @var array<class-string, array<int, class-string>|class-string>
     */
    protected $listen = [
        OrderPlaced::class => [
            RecordOrderMetrics::class,
        ],
        OrderShipped::class => TrackShipment::class,
    ];

    public function boot(): void
    {
        Event::listen(OrderShipped::class, \App\Listeners\LogRawPayload::class);
    }
}
