<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;

/**
 * Everything the two results reports read, built once per request for ONE class and term.
 * A released term reads frozen snapshots only: a pair with a score row and no snapshot is "not frozen", never computed.
 * An unreleased term uses CalculationService (snapshot if there is one, otherwise computed).
 */
final class ResultsDataset
{
    public ?string $problem = null;

    public bool $frozen = false;

    public ?SchoolClass $class = null;

    public ?LevelTerm $levelTerm = null;

    public int $yearId = 0;

    /** @var array<int, Student> */
    public array $students = [];

    /** @var array<int, array<int, array<string, mixed>>> student => subject => result, limited to the subjects the user may read */
    public array $results = [];

    /** @var array<string, true> "student:subject" with a mark but no snapshot (released term only) */
    public array $notFrozen = [];

    /** @var array<int, string> subject id => name, the subjects shown */
    public array $subjects = [];

    /** True when the viewer may read every subject of the class, so overall and rank are shown. */
    public bool $seesAll = false;

    /** @var array<int, array<string, mixed>> */
    public array $overalls = [];

    /** @var array<int, int> student => competition rank on the overall final */
    public array $ranks = [];

    /** @param  array<string, string>  $filters */
    public static function build(ReportContext $c, array $filters): self
    {
        $d = new self;
        $class = isset($filters['class_id']) ? SchoolClass::with('yearGroup.section')->find((int) $filters['class_id']) : null;
        $term = isset($filters['term_id']) ? Term::find((int) $filters['term_id']) : null;
        if ($class === null || $term === null) {
            $d->problem = 'Choose a term and a class to see this report.';

            return $d;
        }
        if (isset($filters['year']) && (int) $filters['year'] !== (int) $term->academic_year_id) {
            $d->problem = 'That term belongs to a different academic year.';

            return $d;
        }
        if (! $c->scope((int) $term->academic_year_id)->allowsClass($class->id)) {
            $d->problem = 'You do not have access to this class.';

            return $d;
        }
        $code = $class->yearGroup->section->code;
        if (! in_array('numeric', EntryKinds::for($code), true)) {
            $d->problem = 'Rating reports for this class come in a later release. Only classes that enter marks are available here.';

            return $d;
        }
        // One query: "frozen" is whether this section's results are out (a withdrawn release stays frozen, so staff never see a recompute).
        $levelTerm = LevelTerm::where('term_id', $term->id)->where('level', EntryKinds::level($code))
            ->withExists(['releases as section_frozen' => fn ($q) => $q->where('section_id', $class->yearGroup->section_id)->whereIn('status', ['freezing', 'released'])])->first();
        if ($levelTerm === null) {
            $d->problem = 'This term is not set up for this class level.';

            return $d;
        }

        $d->class = $class;
        $d->levelTerm = $levelTerm;
        $d->yearId = (int) $term->academic_year_id;
        $d->frozen = (bool) $levelTerm->section_frozen;
        $scope = $c->scope($d->yearId);
        $d->seesAll = $scope->allSubjects($class->id);

        $ids = MarkRoster::classStudentIds($class, $d->yearId);
        $d->students = Student::whereIn('id', $ids)->orderBy('last_name')->orderBy('first_name')->get()->keyBy('id')->all();
        $calc = app(CalculationService::class);
        $all = $d->frozen ? $calc->frozenResults($levelTerm->id, $ids) : $calc->results($levelTerm->id, $ids);

        if ($d->frozen && $ids !== []) {
            $marked = NumericScore::where('level_term_id', $levelTerm->id)->whereIn('student_id', $ids)->where('status', '!=', 'not_entered')
                ->select('student_id', 'subject_id')->distinct()->get();
            foreach ($marked as $m) {
                if (! isset($all[$m->student_id][$m->subject_id])) {
                    $d->notFrozen["{$m->student_id}:{$m->subject_id}"] = true;
                }
            }
        }

        if ($d->seesAll) {
            $d->overalls = $calc->overallsFrom($all);
            foreach ($d->overalls as $studentId => $overall) {
                if (self::hasNotFrozen($d->notFrozen, $studentId)) {
                    $d->overalls[$studentId] = ['final' => null, 'grade' => null, 'descriptor' => null, 'mixed_versions' => false, 'not_calculable' => false];
                }
            }
            $d->ranks = self::rank(array_map(fn (array $o) => $o['final'] ?? null, $d->overalls));
        }

        $allowed = $scope->subjectIds($class->id);
        $subjectIds = collect($all)->flatMap(fn (array $s) => array_keys($s))
            ->merge(collect(array_keys($d->notFrozen))->map(fn (string $k) => (int) explode(':', $k)[1]))->unique()
            ->filter(fn ($id) => $allowed === null || in_array((int) $id, $allowed, true))->values()->all();
        $d->subjects = Subject::whereIn('id', $subjectIds)->orderBy('name')->pluck('name', 'id')->all();
        foreach ($all as $studentId => $bySubject) {
            $d->results[$studentId] = array_intersect_key($bySubject, $d->subjects);
        }

        return $d;
    }

    /**
     * Students who take the subject (optional subjects respected) plus anyone who already has a mark for it.
     *
     * @return array<int, true>
     */
    public function subjectRoster(int $subjectId): array
    {
        if ($this->class === null) {
            return [];
        }
        $subject = Subject::find($subjectId);
        if ($subject === null) {
            return [];
        }
        $roster = array_flip(MarkRoster::studentIds($this->class, $subject, $this->yearId));
        foreach ($this->results as $studentId => $bySubject) {
            if (isset($bySubject[$subjectId])) {
                $roster[$studentId] = true;
            }
        }
        foreach (array_keys($this->notFrozen) as $key) {
            [$studentId, $sid] = array_map('intval', explode(':', $key));
            if ($sid === $subjectId) {
                $roster[$studentId] = true;
            }
        }

        return array_intersect_key($roster, $this->students);
    }

    /** @return array<int, string> student id => comma list of the subjects they take, from the class roster rule */
    public function subjectsTaken(): array
    {
        $names = Subject::whereIn('id', StudentSubject::where('academic_year_id', $this->yearId)->whereIn('student_id', array_keys($this->students))->select('subject_id'))->pluck('name', 'id');
        $taken = [];
        foreach (StudentSubject::where('academic_year_id', $this->yearId)->whereIn('student_id', array_keys($this->students))->get(['student_id', 'subject_id']) as $row) {
            $taken[$row->student_id][] = $names[$row->subject_id] ?? '';
        }

        return array_map(function (array $list) {
            sort($list);

            return implode(', ', array_filter($list));
        }, $taken);
    }

    public function isNotFrozen(int $studentId, int $subjectId): bool
    {
        return isset($this->notFrozen["{$studentId}:{$subjectId}"]);
    }

    /**
     * Competition ranking (1, 1, 3): equal values share a rank; empty values are unranked.
     *
     * @param  array<int, int|float|null>  $values  keyed by student id
     * @return array<int, int>
     */
    public static function rank(array $values): array
    {
        $present = array_filter($values, fn ($v) => $v !== null);
        arsort($present);
        $ranks = [];
        $position = 0;
        $rank = 0;
        $last = null;
        foreach ($present as $id => $value) {
            $position++;
            if ($last === null || $value < $last) {
                $rank = $position;
                $last = $value;
            }
            $ranks[$id] = $rank;
        }

        return $ranks;
    }

    /** @param  array<string, true>  $notFrozen */
    private static function hasNotFrozen(array $notFrozen, int $studentId): bool
    {
        foreach (array_keys($notFrozen) as $key) {
            if (str_starts_with($key, $studentId.':')) {
                return true;
            }
        }

        return false;
    }
}
