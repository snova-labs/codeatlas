<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $table = 'billing_invoices';

    protected $fillable = ['order_id', 'number', 'issued_at'];

    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
