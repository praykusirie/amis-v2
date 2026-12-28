<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Actions\Concerns\LocksTermLink;
use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Assessment\Models\SchemeSubjectYearGroup;
use App\Modules\Assessment\Services\CardLock;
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

/**
 * What saving and clearing CPA ratings share: who may rate this class and subject, the open term,
 * the term's CPA link, and the check that every cell is a criterion of this subject for a student of
 * this class. Ratings have no assessment period, so the window is asked for the term only.
 */
abstract class RatingWriteAction
{
    use LocksTermLink;

    public function __construct(protected ResolveTermScheme $schemes) {}

    /**
     * @param  array<string, mixed>  $data  level_term_id, class_id, subject_id, cells
     * @param  Closure(LevelTerm, LevelTermScheme, Collection<int, SchemeCpaCriterion>, User, list<array<string, mixed>>): array<int, array<string, mixed>>  $write  returns the response cells
     * @return array{cells: list<array<string, mixed>>}
     */
    protected function run(array $data, User $actor, Closure $write): array
    {
        $levelTerm = LevelTerm::with('term')->findOrFail((int) $data['level_term_id']);
        $class = SchoolClass::with('yearGroup.section')->findOrFail((int) $data['class_id']);
        $subject = Subject::findOrFail((int) $data['subject_id']);
        $yearId = (int) $levelTerm->term->academic_year_id;
        Gate::forUser($actor)->authorize('enterRatings', [CpaRating::class, $class, $subject, $yearId]);

        /** @var list<array<string, mixed>> $cells */
        // A fixed order, so two saves on one sheet take their row locks the same way round.
        $cells = $data['cells'];
        usort($cells, fn (array $a, array $b) => [(int) $a['student_id'], (int) $a['criterion_id']] <=> [(int) $b['student_id'], (int) $b['criterion_id']]);
        $sent = [];
        foreach ($cells as $cell) {
            $key = (int) $cell['student_id'].':'.(int) $cell['criterion_id'];
            if (isset($sent[$key])) {
                $this->refuse('cells', 'The same rating was sent twice. No ratings were saved.');
            }
            $sent[$key] = true;
        }

        $response = DB::transaction(function () use ($levelTerm, $class, $subject, $actor, $cells, $yearId, $write): array {
            // Deactivated since the request began: the policy read the user it was given.
            if (! User::whereKey($actor->id)->sharedLock()->value('is_active')) {
                throw new AuthorizationException;
            }
            $section = $class->yearGroup->section;
            if ($levelTerm->level !== EntryKinds::level($section->code) || ! in_array('cpa', EntryKinds::for($section->code), true)) {
                $this->refuse('class_id', 'This class does not take CPA ratings in this term.');
            }
            if ($subject->section_id !== $section->id || ! $subject->is_active || $subject->subject_type !== 'CPA') {
                $this->refuse('subject_id', 'This subject is not taught in this class.');
            }

            app(EntryWindow::class)->assertOpen($levelTerm->id, $actor);
            app(CardLock::class)->assertWritable($levelTerm->id, $section->id, array_map(fn (array $c) => (int) $c['student_id'], $cells));

            $link = $this->schemes->resolve($levelTerm, $class->yearGroup, 'cpa', $actor->id);
            // A new scheme version moves unlocked links; this read waits for it and sees the result.
            $link = LevelTermScheme::whereKey($link->id)
                ->when($link->locked_at === null, fn ($q) => $q->lockForUpdate(), fn ($q) => $q->sharedLock())->firstOrFail();

            $offered = SchemeSubjectYearGroup::where(['scheme_version_id' => $link->scheme_version_id, 'subject_id' => $subject->id, 'year_group_id' => $class->year_group_id])->exists();
            if (! $offered) {
                $this->refuse('subject_id', 'This subject is not rated in this year group.');
            }
            $criteria = SchemeCpaCriterion::where(['scheme_version_id' => $link->scheme_version_id, 'subject_id' => $subject->id])->get()->keyBy('id');
            if (collect($cells)->contains(fn (array $c) => ! $criteria->has((int) $c['criterion_id']))) {
                $this->refuse('cells', 'A criterion is not part of this term\'s scheme for this subject. Reload the page. No ratings were saved.');
            }
            $roster = array_flip(MarkRoster::studentIds($class, $subject, $yearId));
            if (collect($cells)->contains(fn (array $c) => ! isset($roster[(int) $c['student_id']]))) {
                $this->refuse('cells', 'A student is not on this class list. No ratings were saved.');
            }

            return $write($levelTerm, $link, $criteria, $actor, $cells);
        }, 3);

        return ['cells' => $response];
    }
}
