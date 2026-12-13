<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * A repository in name and location only: no model, no queries. Proves
 * query_methods reports a genuinely empty data-access surface rather
 * than defaulting to every method.
 */
class MapperRepository
{
    public function toArray(object $row): array
    {
        return (array) $row;
    }
}
