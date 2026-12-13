<?php

declare(strict_types=1);

namespace App\Models;

class Order
{
    public static function query()
    {
        return new static();
    }
}
