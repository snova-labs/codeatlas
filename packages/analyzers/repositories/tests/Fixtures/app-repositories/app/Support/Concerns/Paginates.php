<?php

declare(strict_types=1);

namespace App\Support\Concerns;

trait Paginates
{
    public function perPage(): int
    {
        return 25;
    }
}
