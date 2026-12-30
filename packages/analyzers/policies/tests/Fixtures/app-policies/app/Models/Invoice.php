<?php

declare(strict_types=1);

namespace App\Models;

use App\Policies\InvoicePolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;

/**
 * Paired with its policy by attribute rather than by a provider, which is
 * the Laravel 11 form.
 */
#[UsePolicy(InvoicePolicy::class)]
class Invoice extends Model {}
