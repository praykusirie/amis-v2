<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Actions\Concerns\LocksTermLink;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SchemeSkillCompetency;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Assessment\Services\CardLock;
use App\Modules\Assessment\Services\EntryWindow;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * What saving and clearing skill ratings share: who may rate this class, the open term, the term's
 * skill link, and the check that every cell is a competency of that link's version for a student of
 * this class. Skill ratings have no assessment period, so the window is asked for the term only.
 */
abstract class SkillWriteAction
{
    use LocksTermLink;

    public function __construct(protected ResolveTermScheme $schemes) {}

    /**
     * @param  array<string, mixed>  $data  level_term_id, class_id, cells
     * @param  Closure(LevelTerm, LevelTermScheme, Collection<int, SchemeSkillCompetency>, User, list<array<string, mixed>>): array<int, array<string, mixed>>  $write  returns the response cells
     * @return array{cells: list<array<string, mixed>>}
     */
    protected function run(array $data, User $actor, Closure $write): array
    {
        $levelTerm = LevelTerm::with('term')->findOrFail((int) $data['level_term_id']);
        $class = SchoolClass::with('yearGroup.section')->findOrFail((int) $data['class_id']);
        $yearId = (int) $levelTerm->term->academic_year_id;
        Gate::forUser($actor)->authorize('enterRatings', [SkillRating::class, $class, $yearId]);

        /** @var list<array<string, mixed>> $cells */
        // A fixed order, so two saves on one sheet take their row locks the same way round.
        $cells = $data['cells'];
        usort($cells, fn (array $a, array $b) => [(int) $a['student_id'], (int) $a['competency_id']] <=> [(int) $b['student_id'], (int) $b['competency_id']]);
        $sent = [];
        foreach ($cells as $cell) {
            $key = (int) $cell['student_id'].':'.(int) $cell['competency_id'];
            if (isset($sent[$key])) {
                $this->refuse('cells', 'The same rating was sent twice. No ratings were saved.');
            }
            $sent[$key] = true;
        }

        $response = DB::transaction(function () use ($levelTerm, $class, $actor, $cells, $yearId, $write): array {
            // Deactivated since the request began: the policy read the user it was given.
            if (! User::whereKey($actor->id)->sharedLock()->value('is_active')) {
                throw new AuthorizationException;
            }
            $section = $class->yearGroup->section;
            if ($levelTerm->level !== EntryKinds::level($section->code) || ! in_array('skill', EntryKinds::for($section->code), true)) {
                $this->refuse('class_id', 'This class does not take skill ratings in this term.');
            }

            app(EntryWindow::class)->assertOpen($levelTerm->id, $actor);
            app(CardLock::class)->assertWritable($levelTerm->id, $section->id, array_map(fn (array $c) => (int) $c['student_id'], $cells));

            $link = $this->schemes->resolve($levelTerm, $class->yearGroup, 'skill', $actor->id);
            // A new scheme version moves unlocked links; this read waits for it and sees the result.
            $link = LevelTermScheme::whereKey($link->id)
                ->when($link->locked_at === null, fn ($q) => $q->lockForUpdate(), fn ($q) => $q->sharedLock())->firstOrFail();

            $competencies = SchemeSkillCompetency::where('scheme_version_id', $link->scheme_version_id)->get()->keyBy('id');
            if (collect($cells)->contains(fn (array $c) => ! $competencies->has((int) $c['competency_id']))) {
                $this->refuse('cells', 'A competency is not part of this term\'s scheme for this class. Reload the page. No ratings were saved.');
            }
            $roster = array_flip(MarkRoster::classStudentIds($class, $yearId));
            if (collect($cells)->contains(fn (array $c) => ! isset($roster[(int) $c['student_id']]))) {
                $this->refuse('cells', 'A student is not on this class list. No ratings were saved.');
            }

            return $write($levelTerm, $link, $competencies, $actor, $cells);
        }, 3);

        return ['cells' => $response];
    }
}
