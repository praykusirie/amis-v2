<?php

namespace App\Modules\Assessment\Services;

use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The term's scheme link for a year group, created from the year group's default when missing.
 * No authorization here: teacher saves reach it, and they hold no scheme permission.
 * Every caller authorizes first (SchemeDefaultsTest lists them).
 * It never locks level_terms: two saves holding shared locks on it would deadlock.
 */
class ResolveTermScheme
{
    /**
     * @param  int|string  $triggeredBy  id of the user whose action caused this, or the console command
     *
     * @throws ValidationException
     */
    public function resolve(LevelTerm $levelTerm, YearGroup $yearGroup, string $kind, int|string $triggeredBy): LevelTermScheme
    {
        $yearGroup->loadMissing('section');
        $code = $yearGroup->section->code;
        if (EntryKinds::level($code) !== $levelTerm->level || ! in_array($kind, EntryKinds::for($code), true)) {
            $this->refuse("{$yearGroup->name} does not use that kind of entry in this term.");
        }

        $where = ['level_term_id' => $levelTerm->id, 'year_group_id' => $yearGroup->id, 'entry_kind' => $kind];
        if ($link = LevelTermScheme::where($where)->first()) {
            return $link;
        }

        return DB::transaction(function () use ($levelTerm, $yearGroup, $kind, $where, $triggeredBy): LevelTermScheme {
            $plan = $this->plan($levelTerm, collect([$yearGroup]), $kind);
            if ($plan['missing'] !== []) {
                $this->refuse("No default scheme is set for {$yearGroup->name}. Set one on the Term schemes page.");
            }
            if ($plan['marked'] !== []) {
                $this->refuse("{$yearGroup->name} already has ".($kind === 'numeric' ? 'marks' : 'ratings').' in this term but no scheme. The scheme version cannot be guessed; ask an administrator.');
            }
            if ($plan['create'] === []) {
                // Someone else created it since the check above; a locking read sees their row.
                return LevelTermScheme::where($where)->sharedLock()->firstOrFail();
            }

            try {
                $link = LevelTermScheme::create($plan['create'][0]);
            } catch (UniqueConstraintViolationException) {
                return LevelTermScheme::where($where)->sharedLock()->firstOrFail();
            }
            $this->auditCreated($levelTerm, collect([$link]), $triggeredBy);

            return $link;
        });
    }

    /**
     * Every missing link of one term, in a fixed number of queries. What cannot be created
     * is named, not guessed.
     *
     * @param  int|string  $triggeredBy  as for resolve()
     * @return array{created: int, missing: list<string>, marked: list<string>}
     */
    public function createForTerm(LevelTerm $levelTerm, int|string $triggeredBy): array
    {
        try {
            return $this->createMissing($levelTerm, $triggeredBy);
        } catch (UniqueConstraintViolationException) {
            // A link saved meanwhile rolled the whole batch back; a second pass sees it and skips it.
            return $this->createMissing($levelTerm, $triggeredBy);
        }
    }

    /** @return array{created: int, missing: list<string>, marked: list<string>} */
    private function createMissing(LevelTerm $levelTerm, int|string $triggeredBy): array
    {
        return DB::transaction(function () use ($levelTerm, $triggeredBy): array {
            $yearGroups = YearGroup::with('section')->where('is_active', true)->get()
                ->filter(fn (YearGroup $g) => EntryKinds::level($g->section->code) === $levelTerm->level)
                ->values();
            $plan = $this->plan($levelTerm, $yearGroups);

            if ($plan['create'] !== []) {
                $now = now();
                LevelTermScheme::insert(array_map(fn (array $row) => $row + ['created_at' => $now, 'updated_at' => $now], $plan['create']));
                $wanted = array_flip(array_map(fn (array $r) => "{$r['year_group_id']}:{$r['entry_kind']}", $plan['create']));
                $this->auditCreated($levelTerm, LevelTermScheme::where('level_term_id', $levelTerm->id)->get()
                    ->filter(fn (LevelTermScheme $l) => isset($wanted["{$l->year_group_id}:{$l->entry_kind}"]))->values(), $triggeredBy);
            }

            return ['created' => count($plan['create']), 'missing' => $plan['missing'], 'marked' => $plan['marked']];
        });
    }

    /** For the term switch, which must succeed whatever happens here. resolve() covers any gap. */
    public function createForTermQuietly(LevelTerm $levelTerm, int|string $triggeredBy): void
    {
        try {
            $this->createForTerm($levelTerm, $triggeredBy);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * What is missing for these year groups. Locks the default rows against a change meanwhile.
     * A link saved by someone else can still collide; both callers handle the duplicate.
     *
     * @param  Collection<int, YearGroup>  $yearGroups  with section loaded
     * @return array{create: list<array<string, mixed>>, missing: list<string>, marked: list<string>}
     */
    private function plan(LevelTerm $levelTerm, Collection $yearGroups, ?string $only = null): array
    {
        $defaults = YearGroupSchemeDefault::whereIn('year_group_id', $yearGroups->pluck('id'))->lockForUpdate()->get()
            ->keyBy(fn (YearGroupSchemeDefault $d) => "{$d->year_group_id}:{$d->entry_kind}");
        $existing = LevelTermScheme::where('level_term_id', $levelTerm->id)->get()
            ->keyBy(fn (LevelTermScheme $l) => "{$l->year_group_id}:{$l->entry_kind}");
        // Scheme first, as a new version does, so the version read here cannot be superseded mid-insert.
        $schemeIds = $defaults->pluck('assessment_scheme_id')->unique();
        AssessmentScheme::whereIn('id', $schemeIds)->sharedLock()->get();
        $latest = SchemeVersion::whereIn('assessment_scheme_id', $schemeIds)->orderBy('version')->sharedLock()->get()
            ->keyBy('assessment_scheme_id');
        // Each kind is blocked only by its own table: numeric marks, CPA ratings and skill ratings never stop each other's link.
        $marks = [];

        $create = [];
        $missing = [];
        $blocked = [];
        foreach ($yearGroups as $group) {
            foreach (EntryKinds::for($group->section->code) as $kind) {
                $key = "{$group->id}:{$kind}";
                if (($only !== null && $kind !== $only) || $existing->has($key)) {
                    continue;
                }
                $default = $defaults->get($key);
                $version = $default ? $latest->get($default->assessment_scheme_id) : null;
                if ($version === null) {
                    $missing[] = $group->name;
                } elseif ($this->hasStored($marks[$kind] ??= $this->marked($levelTerm, $kind), $group->id)) {
                    $blocked[] = $group->name;
                } else {
                    $create[] = [
                        'level_term_id' => $levelTerm->id, 'year_group_id' => $group->id, 'entry_kind' => $kind,
                        'scheme_version_id' => $version->id, 'source' => 'default',
                    ];
                }
            }
        }

        return ['create' => $create, 'missing' => array_values(array_unique($missing)), 'marked' => $blocked];
    }

    /** @param  array{array<int, int>, bool}  $stored */
    private function hasStored(array $stored, int $yearGroupId): bool
    {
        return $stored[1] || isset($stored[0][$yearGroupId]);
    }

    /**
     * Year groups with stored cells of this kind in this term, and whether any cell cannot be placed in one.
     *
     * @return array{array<int, int>, bool}
     */
    private function marked(LevelTerm $levelTerm, string $kind): array
    {
        $table = match ($kind) {
            'numeric' => NumericScore::class,
            'cpa' => CpaRating::class,
            'skill' => SkillRating::class,
            default => null,
        };
        $students = $table === null ? collect() : $table::where('level_term_id', $levelTerm->id)->distinct()->pluck('student_id');
        if ($students->isEmpty()) {
            return [[], false];
        }
        $placed = Enrollment::join('classes', 'classes.id', '=', 'student_enrollments.class_id')
            ->where('student_enrollments.academic_year_id', $levelTerm->term()->value('academic_year_id'))
            ->whereIn('student_enrollments.student_id', $students)
            ->get(['student_enrollments.student_id', 'classes.year_group_id']);

        return [$placed->pluck('year_group_id')->flip()->all(), $placed->pluck('student_id')->unique()->count() < $students->count()];
    }

    /** @param  Collection<int, LevelTermScheme>  $links */
    private function auditCreated(LevelTerm $levelTerm, Collection $links, int|string $triggeredBy): void
    {
        AuditService::log(
            null, 'assessment.term_links_created', LevelTerm::class, $levelTerm->id,
            ['links' => $links->map(fn (LevelTermScheme $l) => ['scheme_version_id' => null] + $l->auditRow())->values()->all()],
            ['triggered_by' => $triggeredBy, 'links' => $links->map(fn (LevelTermScheme $l) => $l->auditRow())->values()->all()],
        );
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['scheme' => $message]);
    }
}
