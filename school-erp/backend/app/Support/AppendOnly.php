<?php

declare(strict_types=1);

namespace App\Support;

use LogicException;

/** Model rows can be inserted, never changed or deleted. */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(static fn () => throw new LogicException(static::class.' is append-only.'));
        static::deleting(static fn () => throw new LogicException(static::class.' is append-only.'));
    }
}
