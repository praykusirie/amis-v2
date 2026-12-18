<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Assessment\Services\EntryWindow;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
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
     * @param  Closure(LevelTerm, LevelTermScheme, Collection<int, SchemeComponent>, User, Subject): array<int, array<string, mixed>>  $write  returns the response cells
     * @return array{cells: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    protected function run(array $data, User $actor, Closure $write): array
    {
        $levelTerm = LevelTerm::with('term')->findOrFail((int) $data['level_term_id']);
        $class = SchoolClass::with('yearGroup.section')->findOrFail((int) $data['class_id']);
        $subject = Subject::findOrFail((int) $data['subject_id']);
        $yearId = (int) $levelTerm->term->academic_year_id;
        Gate::forUser($actor)->authorize('enterMarks', [NumericScore::class, $class, $subject, $yearId]);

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
            if ($levelTerm->level !== 'secondary' || EntryKinds::level($section->code) !== 'secondary') {
                $this->refuse('class_id', 'The marks grid is for secondary classes and terms.');
            }
            if ($subject->section_id !== $section->id || ! $subject->is_active) {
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
            $roster = array_flip(MarkRoster::studentIds($class, $subject, $yearId));
            if (collect($cells)->contains(fn (array $c) => ! isset($roster[(int) $c['student_id']]))) {
                $this->refuse('cells', 'A student is not on this class list for this subject. No marks were saved.');
            }

            return $write($levelTerm, $link, $components, $actor, $subject);
        }, 3);

        $students = array_values(array_unique(array_map(fn (array $c) => (int) $c['student_id'], $cells)));
        $results = $this->calculation->results($levelTerm->id, $students);
        $rows = array_map(fn (int $id) => [
            'student_id' => $id,
            'final' => $results[$id][$subject->id]['final'] ?? null,
            'grade' => $results[$id][$subject->id]['grade'] ?? null,
            'parts' => $results[$id][$subject->id]['parts'] ?? [],
        ], $students);

        return ['cells' => $response, 'rows' => $rows];
    }

    protected function refuse(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
