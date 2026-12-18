<?php

namespace App\Modules\Legacy\Support;

use RuntimeException;

/** A refusal with a stable reason code. The message is the code only, never data. */
class LegacyRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
