<?php

namespace App\Modules\Legacy\Support;

use Illuminate\Support\Facades\DB;

/** legacy_id_map access. Lookups are loaded once per source and entity. */
class IdMap
{
    /** @var array<string, array<string, array{new_id: int, checksum: ?string}>> */
    private array $cache = [];

    public function __construct(private readonly string $source) {}

    /** @return array<int|string, array{new_id: int, checksum: ?string}> */
    public function all(string $entity, ?string $source = null): array
    {
        $source ??= $this->source;
        $k = "{$source}|{$entity}";
        if (! isset($this->cache[$k])) {
            $this->cache[$k] = [];
            foreach (DB::table('legacy_id_map')->where('source', $source)->where('entity', $entity)->get(['legacy_id', 'new_id', 'checksum']) as $r) {
                $this->cache[$k][(string) $r->legacy_id] = ['new_id' => (int) $r->new_id, 'checksum' => $r->checksum];
            }
        }

        return $this->cache[$k];
    }

    public function newId(string $entity, string|int $legacyId, ?string $source = null): ?int
    {
        return $this->all($entity, $source)[(string) $legacyId]['new_id'] ?? null;
    }

    /** @param  list<array{legacy_id: string|int, new_id: int, checksum: ?string}>  $rows */
    public function put(string $entity, array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $now = now();
        $payload = array_map(fn ($r) => [
            'source' => $this->source, 'entity' => $entity, 'legacy_id' => (string) $r['legacy_id'],
            'new_id' => $r['new_id'], 'checksum' => $r['checksum'], 'created_at' => $now, 'updated_at' => $now,
        ], $rows);
        DB::table('legacy_id_map')->upsert($payload, ['source', 'entity', 'legacy_id'], ['new_id', 'checksum', 'updated_at']);
        foreach ($rows as $r) {
            $this->cache["{$this->source}|{$entity}"][(string) $r['legacy_id']] = ['new_id' => $r['new_id'], 'checksum' => $r['checksum']];
        }
    }

    /** @param  array<int|string, mixed>  $payload */
    public static function checksum(array $payload): string
    {
        return sha1((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
