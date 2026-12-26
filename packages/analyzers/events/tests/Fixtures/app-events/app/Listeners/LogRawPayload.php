<?php

declare(strict_types=1);

namespace App\Listeners;

/** handle() takes a builtin, so no event can be named for it. */
final class LogRawPayload
{
    public function handle(array $payload): void
    {
        //
    }
}
