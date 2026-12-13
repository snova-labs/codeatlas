<?php

declare(strict_types=1);

namespace App\Repositories;

abstract class AbstractRepository
{
    abstract public function perPage(): int;
}
