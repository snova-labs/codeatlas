<?php

declare(strict_types=1);

namespace App\Repositories;

use Illuminate\Support\Facades\DB;

/**
 * Queries, but through the builder facade rather than a model, so it has
 * query methods and no inferable model at all.
 */
class StatsRepository
{
    public function totals(): array
    {
        return DB::table('orders')->selectRaw('count(*)')->get();
    }
}
