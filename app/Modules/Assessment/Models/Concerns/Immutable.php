<?php

namespace App\Modules\Assessment\Models\Concerns;

use LogicException;

/** Past results point at these rows, so a change is always a new row, never an edit. */
trait Immutable
{
    public static function bootImmutable(): void
    {
        $refuse = function (): never {
            throw new LogicException(static::class.' rows are immutable: create a new version.');
        };

        static::updating($refuse);
        static::deleting($refuse);
    }

    /**
     * touch() skips the updating event when nothing is dirty, so refuse it here too.
     *
     * @param  string|array<int, string>|null  $attribute
     */
    public function touch($attribute = null): never
    {
        throw new LogicException(static::class.' rows are immutable: create a new version.');
    }
}
