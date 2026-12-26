<?php

declare(strict_types=1);

namespace App\Support\Contracts;

interface OrderRepositoryInterface
{
    /**
     * @return array<int, mixed>
     */
    public function latest(): array;
}
