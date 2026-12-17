<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\ResultType;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LinkSchemeAction
{
    /**
     * Sets which scheme version a year group uses for one kind of entry in one term.
     *
     * @param  array<string, mixed>  $data  level_term_id, year_group_id, entry_kind, scheme_version_id
     */
    public function execute(array $data, User $actor): LevelTermScheme
    {
        $yearGroup = YearGroup::with('section')->findOrFail((int) $data['year_group_id']);
        Gate::forUser($actor)->authorize('create', [LevelTermScheme::class, $yearGroup->section]);

        $kind = (string) $data['entry_kind'];
        $version = SchemeVersion::with('scheme')->findOrFail((int) $data['scheme_version_id']);
        $isRatings = $version->scheme->result_type === ResultType::RATINGS;

        if ($version->scheme->section_id !== $yearGroup->section_id || $isRatings !== ($kind !== 'numeric')
            || ! in_array($kind, EntryKinds::for($yearGroup->section->code), true)) {
            $this->refuse('scheme_version_id', 'That scheme does not fit this year group and type.');
        }

        return DB::transaction(function () use ($data, $yearGroup, $kind, $version, $actor): LevelTermScheme {
            $levelTerm = LevelTerm::with('term')->lockForUpdate()->findOrFail((int) $data['level_term_id']);
            $this->checkTerm($levelTerm, $yearGroup);

            $link = LevelTermScheme::where('level_term_id', $levelTerm->id)
                ->where('year_group_id', $yearGroup->id)
                ->where('entry_kind', $kind)
                ->lockForUpdate()
                ->first();

            if ($link?->locked_at !== null) {
                $this->refuse('scheme_version_id', 'Marks have already been entered for this term, so its scheme cannot change. Choose the new version for the next term.');
            }

            $before = $link ? ['scheme_version_id' => $link->scheme_version_id] : null;
            $link ??= new LevelTermScheme([
                'level_term_id' => $levelTerm->id,
                'year_group_id' => $yearGroup->id,
                'entry_kind' => $kind,
            ]);
            $link->scheme_version_id = $version->id;
            // Chosen by a person: a new scheme version leaves it where it is.
            $link->source = 'manual';
            $link->save();

            AuditService::log($actor, 'assessment.scheme_linked', LevelTermScheme::class, $link->id, $before, [
                'level_term_id' => $levelTerm->id,
                'year_group_id' => $yearGroup->id,
                'entry_kind' => $kind,
                'scheme_version_id' => $version->id,
            ]);

            return $link;
        });
    }

    private function checkTerm(LevelTerm $levelTerm, YearGroup $yearGroup): void
    {
        $level = EntryKinds::level($yearGroup->section->code);
        if ($levelTerm->level !== $level) {
            $this->refuse('level_term_id', 'That term belongs to the other school level.');
        }
        if ($levelTerm->status === 'closed') {
            $this->refuse('level_term_id', 'That term is closed.');
        }

        $current = CurrentLevelTerm::with('levelTerm.term.academicYear')->where('level', $level)->first()?->levelTerm->term;
        $term = $levelTerm->term;
        $later = $current && ($term->academic_year_id === $current->academic_year_id
            ? $term->sort_order >= $current->sort_order
            : $term->academicYear->start_date > $current->academicYear->start_date);
        if (! $later) {
            $this->refuse('level_term_id', 'Only the current term or a later one can be changed.');
        }
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
