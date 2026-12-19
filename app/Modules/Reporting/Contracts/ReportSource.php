<?php

namespace App\Modules\Reporting\Contracts;

use Illuminate\Support\LazyCollection;

interface ReportSource
{
    public function total(): int;

    /** @return list<array<string, mixed>> rows keyed by column key */
    public function page(int $page, int $perPage): array;

    /** @return LazyCollection<int, array<string, mixed>> chunked, in the chosen sort order: for exports, never ->get() */
    public function rows(): LazyCollection;

    /** @return array<string, mixed> things the page and the file should say (source badge, notes) */
    public function meta(): array;
}
