<?php

namespace App\Modules\Legacy\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The only way import code reads v1. It exposes selects only: there is no write method. */
class LegacyReader
{
    public function connection(): ConnectionInterface
    {
        return DB::connection('legacy');
    }

    public function has(string $table): bool
    {
        return DB::connection('legacy')->getSchemaBuilder()->hasTable($table);
    }

    /** @param  list<string>  $columns
     * @return Collection<int, \stdClass> */
    public function all(string $table, array $columns = ['*'], string $orderBy = 'id'): Collection
    {
        return $this->connection()->table($table)->orderBy($orderBy)->get($columns);
    }

    /** Keyset chunks, so 10k rows never sit in one result set.
     * @param  list<string>  $columns
     * @param  callable(Collection<int, \stdClass>): void  $each */
    public function chunk(string $table, string $key, int $size, array $columns, callable $each): void
    {
        $last = null;
        while (true) {
            $q = $this->connection()->table($table)->orderBy($key)->limit($size);
            if ($last !== null) {
                $q->where($key, '>', $last);
            }
            $rows = $q->get($columns);
            if ($rows->isEmpty()) {
                return;
            }
            $each($rows);
            $last = $rows->last()->{$key};
        }
    }
}
