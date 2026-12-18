<?php

namespace App\Modules\Legacy\Services;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Actions\AssignRoleAction;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use Illuminate\Support\Facades\DB;

/**
 * Writes teacher assignments, class staff and optional-subject rows in chunks, in bulk, with one audit event per chunk.
 * It does not call the 1.6 Actions row by row: those refuse an inactive teacher (every imported account starts inactive),
 * open one transaction and one audit event per row, and stamp the acting user and "now" on a student subject.
 * The rules the Actions enforce are checked by the steps before they get here and by tests that run the Actions on the same fixtures.
 */
class TeachingWriter
{
    /**
     * @param  list<array{legacy_id: string|int, checksum: string, user_id: int, class_id: int, subject_id: int}>  $items
     * @return array<string, int> "user|class|subject" => teacher_assignments.id for the rows written
     */
    public function assignments(ImportContext $c, IdMap $map, array $items, int $yearId): array
    {
        self::requireRows(['users' => array_column($items, 'user_id'), 'classes' => array_column($items, 'class_id'), 'subjects' => array_column($items, 'subject_id')]);
        $ids = [];
        foreach (array_chunk($items, max(1, $c->chunk)) as $chunk) {
            DB::transaction(function () use ($c, $map, $chunk, $yearId, &$ids): void {
                $now = now();
                DB::table('teacher_assignments')->insert(array_map(fn ($i) => [
                    'user_id' => $i['user_id'], 'class_id' => $i['class_id'], 'subject_id' => $i['subject_id'], 'academic_year_id' => $yearId, 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
                $rows = DB::table('teacher_assignments')->where('academic_year_id', $yearId)->whereIn('user_id', array_unique(array_column($chunk, 'user_id')))
                    ->whereIn('class_id', array_unique(array_column($chunk, 'class_id')))->get(['id', 'user_id', 'class_id', 'subject_id']);
                $have = [];
                foreach ($rows as $row) {
                    $have["{$row->user_id}|{$row->class_id}|{$row->subject_id}"] = (int) $row->id;
                }
                $put = [];
                foreach ($chunk as $i) {
                    $k = "{$i['user_id']}|{$i['class_id']}|{$i['subject_id']}";
                    $ids[$k] = $have[$k] ?? throw new LegacyRefused('ASSIGNMENT_ID_RESOLVE');
                    $put[] = ['legacy_id' => $i['legacy_id'], 'new_id' => $ids[$k], 'checksum' => $i['checksum']];
                }
                $map->put('teacher_assignment', $put);
                AuditService::log($c->actor, 'legacy.assignments_imported', 'teacher_assignment', 'chunk', null, ['count' => count($chunk), 'year_id' => $yearId, 'legacy_ids' => array_column($chunk, 'legacy_id')]);
            });
        }

        return $ids;
    }

    /**
     * @param  list<array{legacy_id: string|int, checksum: string, user_id: int, class_id: int, role: string}>  $items  role is homeroom or assistant
     * @return array<string, int> "class|user|role" => class_staff.id
     */
    public function classStaff(ImportContext $c, IdMap $map, array $items): array
    {
        self::requireRows(['users' => array_column($items, 'user_id'), 'classes' => array_column($items, 'class_id')]);
        $ids = [];
        foreach (array_chunk($items, max(1, $c->chunk)) as $chunk) {
            DB::transaction(function () use ($c, $map, $chunk, &$ids): void {
                $now = now();
                DB::table('class_staff')->insert(array_map(fn ($i) => ['class_id' => $i['class_id'], 'user_id' => $i['user_id'], 'role' => $i['role'], 'created_at' => $now, 'updated_at' => $now], $chunk));
                $rows = DB::table('class_staff')->whereIn('class_id', array_unique(array_column($chunk, 'class_id')))->whereIn('user_id', array_unique(array_column($chunk, 'user_id')))->get(['id', 'class_id', 'user_id', 'role']);
                $have = [];
                foreach ($rows as $row) {
                    $have["{$row->class_id}|{$row->user_id}|{$row->role}"] = (int) $row->id;
                }
                $put = [];
                foreach ($chunk as $i) {
                    $k = "{$i['class_id']}|{$i['user_id']}|{$i['role']}";
                    $ids[$k] = $have[$k] ?? throw new LegacyRefused('CLASS_STAFF_ID_RESOLVE');
                    $put[] = ['legacy_id' => $i['legacy_id'], 'new_id' => $ids[$k], 'checksum' => $i['checksum']];
                }
                $map->put('class_staff', $put);
                AuditService::log($c->actor, 'legacy.class_staff_imported', 'class_staff', 'chunk', null, ['count' => count($chunk), 'legacy_ids' => array_column($chunk, 'legacy_id')]);
            });
        }

        return $ids;
    }

    /**
     * A map row can point at a v2 row that was deleted or reset since (a rebuilt target with an old map). Writing would stop on a foreign key
     * error (1452) halfway; this stops first, before any row of the step is written, and names only the table and how many ids are gone.
     *
     * @param  array<string, list<int>>  $refs  table => ids the rows will point at
     */
    public static function requireRows(array $refs): void
    {
        foreach ($refs as $table => $ids) {
            $ids = array_values(array_unique(array_map('intval', $ids)));
            if ($ids === []) {
                continue;
            }
            $missing = count($ids) - DB::table($table)->whereIn('id', $ids)->count();
            if ($missing > 0) {
                throw new LegacyRefused("MAP_POINTS_AT_MISSING_ROW {$table} {$missing} (the id map is older than this database: tell me before rerunning)");
            }
        }
    }

    /**
     * The spatie role that goes with a class-staff row, added under the same rules as assigning it directly.
     *
     * @param  array<int, string>  $roleByUser  user id => homeroom_teacher or assistant_teacher
     * @return list<int> user ids whose role could not be added
     */
    public function ensureRoles(User $actor, array $roleByUser): array
    {
        $failed = [];
        foreach (User::whereIn('id', array_keys($roleByUser))->with('roles')->get() as $user) {
            if (! $user->hasRole($roleByUser[$user->id])) {
                try {
                    (new AssignRoleAction)->execute($actor, $user, $roleByUser[$user->id]);
                } catch (\Throwable) {
                    $failed[] = $user->id;
                }
            }
        }

        return $failed;
    }
}
