<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Vendor\Package\Jobs\ThirdPartyJob;

class NightlyRun
{
    public function handle(): void
    {
        // A job from a package: named by a dispatch, but its class is not
        // in the scanned source.
        dispatch(new ThirdPartyJob());
    }
}
