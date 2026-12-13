<?php

declare(strict_types=1);

namespace App\Models;

class Invoice
{
    public static function query()
    {
        return new static();
    }
}
