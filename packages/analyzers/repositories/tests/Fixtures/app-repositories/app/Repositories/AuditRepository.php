<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Audit;

/**
 * Model inferred only from a return type -- the weakest route, and the
 * one a consumer should present most tentatively.
 */
class AuditRepository
{
    public function latest(): ?Audit
    {
        return null;
    }
}
