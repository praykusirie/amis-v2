<?php

namespace App\Modules\Legacy\Support;

use App\Models\User;

/** Everything a step needs. $apply false means plan only: nothing is written. */
class ImportContext
{
    public function __construct(
        public readonly User $actor,
        public readonly bool $apply,
        public readonly LegacyReader $reader,
        public readonly Reporter $report,
        public readonly int $chunk = 200,
        public readonly ?string $reviewDir = null,
        public readonly ?string $signOff = null,
        public readonly ?XlsxTabs $sheet = null,
        public readonly bool $activate = false,
        public readonly string $source = '',
    ) {}
}
