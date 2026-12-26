<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Comment extends Model
{
    /**
     * morphTo names no class: the target is whatever the type column
     * holds at runtime, so there is nothing to draw an edge to.
     */
    public function commentable()
    {
        return $this->morphTo();
    }
}
