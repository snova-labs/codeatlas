<?php

declare(strict_types=1);

namespace App\Support\Contracts;

interface OrderRepositoryInterface
{
    public function recent(): array;
}
