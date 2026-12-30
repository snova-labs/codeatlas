<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

class AdminService
{
    /**
     * A gate checked from outside a controller, and one checked through
     * the user object rather than the facade.
     */
    public function canEnterPanel(User $user): bool
    {
        return Gate::allows('access-admin-panel') && $user->can('view-reports');
    }
}
