<?php

declare(strict_types=1);

namespace App\Support\Contracts;

interface OrderServiceInterface
{
    public function place(array $data): mixed;
}
