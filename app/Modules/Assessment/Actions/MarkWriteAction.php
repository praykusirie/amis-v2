<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Models\SchemeReportSubject;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Assessment\Services\EntryWindow;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * What saving and clearing marks share: the class and subject check, the entry window, the
 * term's scheme link and the check that every cell belongs to this sheet. Nothing is written here.
 */
abstract class MarkWriteAction
{
    public function __construct(protected ResolveTermScheme $schemes, protected CalculationService $calculation) {}

    /**
     * @param  array<string, mixed>  $data  level_term_id, class_id, subject_id, cells
     * @param  Closure(LevelTerm, LevelTermScheme, Collection<int, SchemeComponent>, User, Subject|null): array<int, array<string, mixed>>  $write  returns the response cells
     * @return array{cells: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    protected function run(array $data, User $actor, Closure $write, string $ability = 'enterMarks'): array
    {
        $levelTerm = LevelTerm::with('term')->findOrFail((int) $data['level_term_id']);
        $class = SchoolClass::with('yearGroup.section')->findOrFail((int) $data['class_id']);
        // Absence is class-wide: it may come without the subject on screen.
        $subject = isset($data['subject_id']) ? Subject::findOrFail((int) $data['subject_id']) : null;
        $yearId = (int) $levelTerm->term->academic_year_id;
        Gate::forUser($actor)->authorize($ability, $ability === 'markAbsence'
            ? [NumericScore::class, $class, $yearId]
            : [NumericScore::class, $class, $subject, $yearId]);

        /** @var list<array<string, mixed>> $cells */
        // A fixed order, so two saves on one sheet take their row locks the same way round.
        $cells = $data['cells'];
        usort($cells, fn (array $a, array $b) => [(int) $a['student_id'], (int) $a['component_id']] <=> [(int) $b['student_id'], (int) $b['component_id']]);
        $sent = [];
        foreach ($cells as $cell) {
            $key = (int) $cell['student_id'].':'.(int) $cell['component_id'];
            if (isset($sent[$key])) {
                $this->refuse('cells', 'The same mark was sent twice. No marks were saved.');
            }
            $sent[$key] = true;
        }

        $response = DB::transaction(function () use ($levelTerm, $class, $subject, $actor, $cells, $yearId, $write): array {
            // Deactivated since the request began: the policy read the user it was given.
            if (! User::whereKey($actor->id)->sharedLock()->value('is_active')) {
                throw new AuthorizationException;
            }
            $section = $class->yearGroup->section;
            if ($levelTerm->level !== EntryKinds::level($section->code) || ! in_array('numeric', EntryKinds::for($section->code), true)) {
                $this->refuse('class_id', 'This class does not take marks in this term.');
            }
            if ($subject !== null && ($subject->section_id !== $section->id || ! $subject->is_active)) {
                $this->refuse('subject_id', 'This subject is not taught in this class.');
            }

            app(EntryWindow::class)->assertOpen($levelTerm->id, $actor);

            $link = $this->schemes->resolve($levelTerm, $class->yearGroup, 'numeric', $actor->id);
            // A new scheme version moves unlocked links; this read waits for it and sees the result.
            // Exclusive only while it can still be locked by this save; shared locks let saves run side by side.
            $link = LevelTermScheme::whereKey($link->id)
                ->when($link->locked_at === null, fn ($q) => $q->lockForUpdate(), fn ($q) => $q->sharedLock())->firstOrFail();
            $components = SchemeComponent::where('scheme_version_id', $link->scheme_version_id)->get()->keyBy('id');
            if (collect($cells)->contains(fn (array $c) => ! $components->has((int) $c['component_id']))) {
                $this->refuse('cells', 'A column is not part of this term\'s scheme. Reload the page. No marks were saved.');
            }
            // Primary schemes list their report subjects (no Music, no Art); the secondary ones list none.
            $reportSubjects = SchemeReportSubject::where('scheme_version_id', $link->scheme_version_id)->pluck('subject_id');
            if ($subject !== null && $reportSubjects->isNotEmpty() && ! $reportSubjects->contains($subject->id)) {
                $this->refuse('subject_id', 'This subject does not take marks in this scheme.');
            }
            // A period opens as the term moves on, so each column asks. The term itself was checked above.
            foreach (collect($cells)->pluck('component_id')->map(fn ($id) => (int) $id)->unique() as $componentId) {
                app(EntryWindow::class)->assertOpen($levelTerm->id, $actor, $components[$componentId]);
            }
            $roster = array_flip($subject ? MarkRoster::studentIds($class, $subject, $yearId) : MarkRoster::classStudentIds($class, $yearId));
            if (collect($cells)->contains(fn (array $c) => ! isset($roster[(int) $c['student_id']]))) {
                $this->refuse('cells', 'A student is not on this class list for this subject. No marks were saved.');
            }

            return $write($levelTerm, $link, $components, $actor, $subject);
        }, 3);

        $students = array_values(array_unique(array_map(fn (array $c) => (int) $c['student_id'], $cells)));
        $results = $subject ? $this->calculation->results($levelTerm->id, $students) : [];
        $rows = $subject === null ? [] : array_map(fn (int $id) => [
            'student_id' => $id,
            'final' => $results[$id][$subject->id]['final'] ?? null,
            'grade' => $results[$id][$subject->id]['grade'] ?? null,
            'parts' => $results[$id][$subject->id]['parts'] ?? [],
        ], $students);

        return ['cells' => $response, 'rows' => $rows];
    }

    /** The first stored cell fixes the term's scheme for the year group. A builder update skips the model's refusal to touch a locked link; this is the one allowed change. */
    protected function lockLink(LevelTermScheme $link, User $actor): void
    {
        if (LevelTermScheme::whereKey($link->id)->whereNull('locked_at')->update(['locked_at' => now()]) === 1) {
            AuditService::log($actor, 'assessment.term_link_locked', LevelTermScheme::class, $link->id, ['locked_at' => null], $link->auditRow() + ['locked_at' => now()->toIso8601String()]);
        }
    }

    protected function refuse(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
