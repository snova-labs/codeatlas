<?php

declare(strict_types=1);

namespace App\Support\Concerns;

trait Sluggable
{
    public function slug(): string
    {
        return 'slug';
    }
}
