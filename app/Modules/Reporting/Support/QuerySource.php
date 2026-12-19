<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Reporting\Contracts\ReportSource;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\LazyCollection;

/**
 * A report that is one database query: counted, sorted by a whitelisted column list, and paged in the database.
 * Exports walk the same query in 500-row pages so memory stays flat and the file keeps the chosen sort.
 *
 * @template TModel of Model
 */
final class QuerySource implements ReportSource
{
    private const CHUNK = 500;

    /**
     * @param  Builder<TModel>  $query
     * @param  Closure(Collection<int, TModel>): list<array<string, mixed>>  $mapper  one call per page, so lookups happen once per page
     * @param  array<string, list<string>>  $sorts  column key => database columns
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        private readonly Builder $query,
        private readonly Closure $mapper,
        private readonly array $sorts,
        private readonly string $sort,
        private readonly string $dir,
        private readonly string $idColumn,
        private readonly array $meta = [],
    ) {}

    public function total(): int
    {
        return (clone $this->query)->toBase()->getCountForPagination();
    }

    public function page(int $page, int $perPage): array
    {
        return ($this->mapper)($this->ordered()->forPage($page, $perPage)->get());
    }

    public function rows(): LazyCollection
    {
        return LazyCollection::make(function () {
            $page = 1;
            do {
                $models = $this->ordered()->forPage($page++, self::CHUNK)->get();
                yield from ($this->mapper)($models);
            } while ($models->count() === self::CHUNK);
        });
    }

    public function meta(): array
    {
        return $this->meta;
    }

    /** @return Builder<TModel> */
    private function ordered(): Builder
    {
        $query = clone $this->query;
        foreach ($this->sorts[$this->sort] ?? [] as $column) {
            $query->orderBy($column, $this->dir);
        }

        return $query->orderBy($this->idColumn);
    }
}
