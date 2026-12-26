<?php

declare(strict_types=1);

namespace App\Models;

use App\Events\OrderPlaced;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'orders';

    protected $fillable = ['customer_id', 'reference', 'status', 'total'];

    protected $hidden = ['internal_note'];

    protected $casts = [
        'placed_at' => 'datetime',
        'total' => 'decimal:2',
    ];

    protected $dispatchesEvents = [
        'created' => OrderPlaced::class,
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class, 'order_id');
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'order_tag');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    public function scopeRecent($query)
    {
        return $query->latest();
    }
}
