<?php

namespace App\Modules\Legacy\Services;

use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\Reporter;
use Illuminate\Support\Facades\DB;

/**
 * Sorts teacher-assignment candidates into insert, already there and duplicate, looking at every row that exists,
 * including rows from earlier runs and rows made in the app [LESSONS: re-runnable imports compare against everything].
 * A row an earlier run imported (it is in the map) is never added again, even if a person deleted it in the app since.
 */
final class AssignmentBook
{
    /** @var list<array{legacy_id: string, checksum: string, user_id: int, class_id: int, subject_id: int}> */
    private array $insert = [];

    /** @var list<array{legacy_id: string, checksum: string, triple: string}> */
    private array $same = [];

    /** @var array<string, array{new_id: int, checksum: ?string}> */
    private array $known;

    /** @var array<string, int> */
    private array $existing = [];

    /** @var array<string, true> */
    private array $seen = [];

    public function __construct(private readonly IdMap $map, private readonly int $yearId)
    {
        $this->known = $map->all('teacher_assignment');
        foreach (DB::table('teacher_assignments')->where('academic_year_id', $yearId)->get(['id', 'user_id', 'class_id', 'subject_id']) as $e) {
            $this->existing["{$e->user_id}|{$e->class_id}|{$e->subject_id}"] = (int) $e->id;
        }
    }

    public function offer(Reporter $r, string $legacyId, string $ref, int $user, int $class, int $subject): void
    {
        $sum = IdMap::checksum([$user, $class, $subject, $this->yearId]);
        if (isset($this->known[$legacyId])) {
            $r->count('assignments', $this->known[$legacyId]['checksum'] === $sum ? 'ASSIGNMENT_UNCHANGED' : 'CHANGED_AT_SOURCE', 1, $ref);

            return;
        }
        $triple = "{$user}|{$class}|{$subject}";
        if (isset($this->existing[$triple]) || isset($this->seen[$triple])) {
            $r->count('assignments', isset($this->existing[$triple]) ? 'ASSIGNMENT_EXISTS' : 'ASSIGNMENT_DUPLICATE', 1, $ref);
            $this->same[] = ['legacy_id' => $legacyId, 'checksum' => $sum, 'triple' => $triple];

            return;
        }
        $r->count('assignments', 'ASSIGNMENT_IMPORT', 1, $ref);
        $this->seen[$triple] = true;
        $this->insert[] = ['legacy_id' => $legacyId, 'checksum' => $sum, 'user_id' => $user, 'class_id' => $class, 'subject_id' => $subject];
    }

    public function expected(string $yearLabel): string
    {
        return 'expected after apply: +'.count($this->insert)." assignment(s) for {$yearLabel}; ".count($this->same).' already there or duplicate (recorded in the map, not added)';
    }

    public function write(ImportContext $c): void
    {
        $ids = (new TeachingWriter)->assignments($c, $this->map, $this->insert, $this->yearId);
        $put = [];
        foreach ($this->same as $s) {
            $id = $this->existing[$s['triple']] ?? $ids[$s['triple']] ?? 0;
            if ($id > 0) {
                $put[] = ['legacy_id' => $s['legacy_id'], 'new_id' => $id, 'checksum' => $s['checksum']];
            }
        }
        foreach (array_chunk($put, max(1, $c->chunk)) as $chunk) {
            $this->map->put('teacher_assignment', $chunk);
        }
    }
}
