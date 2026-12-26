<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tag extends Model
{
    protected $fillable = ['name'];

    public function orders()
    {
        return $this->belongsToMany(Order::class, 'order_tag');
    }
}
