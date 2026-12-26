<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $table = 'billing_invoices';

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
