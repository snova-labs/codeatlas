<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Two studly words: the convention pluralizes the last one only.
 */
class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = ['order_id', 'sku', 'quantity'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
