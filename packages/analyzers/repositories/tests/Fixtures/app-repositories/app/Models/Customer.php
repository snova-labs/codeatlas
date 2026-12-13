<?php

declare(strict_types=1);

namespace App\Models;

class Customer
{
    public static function query()
    {
        return new static();
    }
}
