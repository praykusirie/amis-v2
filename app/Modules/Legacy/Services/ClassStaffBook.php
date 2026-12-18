<?php

namespace App\Modules\Legacy\Services;

use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\Reporter;
use Illuminate\Support\Facades\DB;

/**
 * Sorts homeroom and assistant candidates into insert, already there and held, looking at every class_staff row that exists.
 * v2 allows one homeroom per class and one homeroom class per user; a candidate that would break either is held, never moved.
 */
final class ClassStaffBook
{
    /** @var list<array{legacy_id: string, checksum: string, user_id: int, class_id: int, role: string}> */
    private array $insert = [];

    /** @var list<array{legacy_id: string, checksum: string, key: string}> */
    private array $same = [];

    /** @var array<string, array{new_id: int, checksum: ?string}> */
    private array $known;

    /** @var array<string, int> "class|user|role" => id */
    private array $existing = [];

    /** @var array<int, int> class => user, homeroom rows that exist or are planned */
    private array $homeroomOfClass = [];

    /** @var array<int, int> user => class */
    private array $homeroomOfUser = [];

    /** @var array<string, true> */
    private array $seen = [];

    public function __construct(private readonly IdMap $map)
    {
        $this->known = $map->all('class_staff');
        foreach (DB::table('class_staff')->get(['id', 'class_id', 'user_id', 'role']) as $e) {
            $this->existing["{$e->class_id}|{$e->user_id}|{$e->role}"] = (int) $e->id;
            if ($e->role === 'homeroom') {
                $this->homeroomOfClass[(int) $e->class_id] = (int) $e->user_id;
                $this->homeroomOfUser[(int) $e->user_id] = (int) $e->class_id;
            }
        }
    }

    public function offer(Reporter $r, string $legacyId, string $ref, int $user, int $class, string $role): void
    {
        $sum = IdMap::checksum([$user, $class, $role]);
        $key = "{$class}|{$user}|{$role}";
        if (isset($this->known[$legacyId])) {
            $r->count('class_staff', $this->known[$legacyId]['checksum'] === $sum ? 'STAFF_ROW_UNCHANGED' : 'CHANGED_AT_SOURCE', 1, $ref);

            return;
        }
        if (isset($this->existing[$key]) || isset($this->seen[$key])) {
            $r->count('class_staff', isset($this->existing[$key]) ? 'STAFF_ROW_EXISTS' : 'STAFF_ROW_DUPLICATE', 1, $ref);
            $this->same[] = ['legacy_id' => $legacyId, 'checksum' => $sum, 'key' => $key];

            return;
        }
        if ($role === 'homeroom') {
            if (isset($this->homeroomOfClass[$class]) && $this->homeroomOfClass[$class] !== $user) {
                $r->count('class_staff', 'HOMEROOM_CLASS_TAKEN', 1, $ref);

                return;
            }
            if (isset($this->homeroomOfUser[$user]) && $this->homeroomOfUser[$user] !== $class) {
                $r->count('class_staff', 'HOMEROOM_USER_TAKEN', 1, $ref);

                return;
            }
            $this->homeroomOfClass[$class] = $user;
            $this->homeroomOfUser[$user] = $class;
        }
        $r->count('class_staff', $role === 'homeroom' ? 'HOMEROOM_IMPORT' : 'ASSISTANT_IMPORT', 1, $ref);
        $this->seen[$key] = true;
        $this->insert[] = ['legacy_id' => $legacyId, 'checksum' => $sum, 'user_id' => $user, 'class_id' => $class, 'role' => $role];
    }

    public function expected(): string
    {
        return 'expected after apply: +'.count($this->insert).' class staff row(s); '.count($this->same).' already there or duplicate (recorded in the map, not added)';
    }

    public function write(ImportContext $c): void
    {
        $writer = new TeachingWriter;
        $roles = [];
        foreach ($this->insert as $i) {
            $roles[$i['user_id']] = $i['role'] === 'homeroom' ? 'homeroom_teacher' : ($roles[$i['user_id']] ?? 'assistant_teacher');
        }
        $ids = $writer->classStaff($c, $this->map, $this->insert);
        $put = [];
        foreach ($this->same as $s) {
            $id = $this->existing[$s['key']] ?? $ids[$s['key']] ?? 0;
            if ($id > 0) {
                $put[] = ['legacy_id' => $s['legacy_id'], 'new_id' => $id, 'checksum' => $s['checksum']];
            }
        }
        foreach (array_chunk($put, max(1, $c->chunk)) as $chunk) {
            $this->map->put('class_staff', $chunk);
        }
        foreach ($writer->ensureRoles($c->actor, $roles) as $userId) {
            $c->report->count('class_staff', 'ROLE_NOT_ADDED', 1, "user:{$userId}");
        }
    }
}
