<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Jobs\Enums;

/**
 * How a job declares that only one copy of it should exist at a time.
 *
 * The two interfaces differ in when the lock is released, which decides
 * whether a crashed worker blocks the job forever, so they are reported
 * apart rather than as one `unique: true`.
 */
enum UniquenessKind: string
{
    /** `ShouldBeUnique` — the lock is held until the job finishes or times out. */
    case Unique = 'unique';

    /** `ShouldBeUniqueUntilProcessing` — the lock is released once it starts. */
    case UntilProcessing = 'until_processing';
}
