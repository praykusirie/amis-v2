<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Reporting\Contracts\ReportSource;
use Illuminate\Support\LazyCollection;

/**
 * A report whose rows are built in PHP for one bounded set (one class), such as results with a whole-class rank.
 * Sorted and paged in memory; rank is computed before any of this, so it never depends on the page or the sort.
 */
final class ComputedSource implements ReportSource
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $meta
     */
    public function __construct(private readonly array $rows, private readonly string $sort, private readonly string $dir, private readonly array $meta = []) {}

    public function total(): int
    {
        return count($this->rows);
    }

    public function page(int $page, int $perPage): array
    {
        return array_slice($this->sorted(), ($page - 1) * $perPage, $perPage);
    }

    public function rows(): LazyCollection
    {
        return LazyCollection::make($this->sorted());
    }

    public function meta(): array
    {
        return $this->meta;
    }

    /**
     * Empty cells sort last in either direction; ties keep their original order.
     *
     * @return list<array<string, mixed>>
     */
    private function sorted(): array
    {
        $indexed = array_map(null, array_keys($this->rows), $this->rows);
        usort($indexed, function (array $a, array $b) {
            $x = $a[1][$this->sort] ?? null;
            $y = $b[1][$this->sort] ?? null;
            $emptyX = $x === null || $x === '' || ! is_scalar($x);
            $emptyY = $y === null || $y === '' || ! is_scalar($y);
            if ($emptyX || $emptyY) {
                return $emptyX <=> $emptyY ?: $a[0] <=> $b[0];
            }
            $cmp = (is_numeric($x) && is_numeric($y)) ? $x <=> $y : strnatcasecmp((string) $x, (string) $y);
            $cmp = $this->dir === 'desc' ? -$cmp : $cmp;

            return $cmp ?: $a[0] <=> $b[0];
        });

        return array_map(fn (array $pair) => $pair[1], $indexed);
    }
}
