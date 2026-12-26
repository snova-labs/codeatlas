<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Jobs\SettleOrder;

class QueueFollowUp
{
    public function handle(object $event): void
    {
        SettleOrder::withChain([new \App\Jobs\ReleaseStock()])->dispatch();
    }
}
