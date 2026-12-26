<?php

declare(strict_types=1);

namespace App\Models;

use App\Events\OrderPlaced;
use Illuminate\Database\Eloquent\Model;

final class Order extends Model
{
    public bool $exists = true;

    /**
     * Laravel fires these; no call site says so.
     *
     * @var array<string, class-string>
     */
    protected $dispatchesEvents = [
        'created' => OrderPlaced::class,
    ];
}
