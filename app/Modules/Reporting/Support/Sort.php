<?php

namespace App\Modules\Reporting\Support;

final class Sort
{
    /** @param  'asc'|'desc'  $dir */
    public function __construct(public readonly string $key, public readonly string $dir = 'asc') {}
}
