<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\GenerateReport;
use App\Jobs\ReleaseStock;
use App\Jobs\SendInvoice;
use App\Jobs\SettleOrder;
use App\Jobs\WarmCache;
use Illuminate\Support\Facades\Bus;

class OrderService
{
    public function place(array $attributes): void
    {
        dispatch(new SendInvoice());
        SettleOrder::dispatch($attributes)->delay(60);
        Bus::dispatch(new GenerateReport());
    }

    public function refresh(): void
    {
        WarmCache::dispatchSync();
        ReleaseStock::dispatchAfterResponse();
    }

    public function conditionally(bool $ready, array $attributes): void
    {
        SendInvoice::dispatchIf($ready, $attributes);
    }

    public function chained(): void
    {
        Bus::chain([new SendInvoice(), new SettleOrder(), new ReleaseStock()])->dispatch();
    }

    public function batched(): void
    {
        Bus::batch([new SendInvoice(), GenerateReport::class])->dispatch();
    }

    public function unresolvable(mixed $job): void
    {
        // Naming this would mean tracking the assignment; the analyzer
        // reports nothing rather than guessing.
        dispatch($job);
    }
}
