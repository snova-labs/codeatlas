<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * No $table: the name has to come from the convention.
 * $guarded = [] with no $fillable leaves mass assignment wide open.
 */
class Customer extends Model
{
    protected $guarded = [];

    /**
     * Laravel 11 moved casts from a property to a method.
     */
    protected function casts(): array
    {
        return [
            'verified_at' => 'immutable_datetime',
            'preferences' => 'array',
        ];
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function invoices()
    {
        return $this->hasManyThrough(Invoice::class, Order::class);
    }
}
