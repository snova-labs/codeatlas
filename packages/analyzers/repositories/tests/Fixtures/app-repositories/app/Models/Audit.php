<?php

declare(strict_types=1);

namespace App\Models;

class Audit
{
    public static function query()
    {
        return new static();
    }
}
