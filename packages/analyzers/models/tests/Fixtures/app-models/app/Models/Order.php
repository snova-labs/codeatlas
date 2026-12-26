<?php

declare(strict_types=1);

namespace App\Models;

use App\Events\OrderPlaced;
use App\Observers\OrderObserver;
use App\Support\Concerns\Sluggable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy([OrderObserver::class])]
class Order extends Model
{
    use HasFactory;
    use Sluggable;
    use SoftDeletes;

    protected $table = 'orders';

    protected $fillable = ['reference', 'status', 'total'];

    protected $hidden = ['internal_note'];

    protected $appends = ['display_total'];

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
        return $this->hasMany(OrderItem::class, 'order_id', 'id');
    }

    /**
     * A second relationship to the same target: these must not collapse
     * into one edge and lose a label.
     */
    public function shippedItems()
    {
        return $this->hasMany(OrderItem::class, 'order_id')->where('shipped', true);
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'order_tag');
    }

    public function comments()
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    public function scopeRecent($query)
    {
        return $query->latest();
    }

    public function notARelationship(): string
    {
        return 'plain method';
    }
}
