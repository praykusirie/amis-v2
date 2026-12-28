<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardTerm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/** Opens or closes a term for cards, one section at a time. The audit row holds ids, the mode and the LENGTH of the reason, never the text. */
class SetReportCardTermAction
{
    public function execute(User $actor, LevelTerm $levelTerm, Section $section, string $mode, string $reason): ReportCardTerm
    {
        Gate::forUser($actor)->authorize('openTerm', ReportCard::class);
        if (! in_array($mode, ['open', 'closed'], true) || mb_strlen(trim($reason)) < 10) {
            throw new InvalidArgumentException('A mode of open or closed and a reason of at least 10 characters are needed.');
        }
        if ($levelTerm->level !== EntryKinds::level($section->code)) {
            throw new InvalidArgumentException('This term does not belong to that section.');
        }

        return DB::transaction(function () use ($actor, $levelTerm, $section, $mode, $reason): ReportCardTerm {
            $row = ReportCardTerm::where('level_term_id', $levelTerm->id)->where('section_id', $section->id)->lockForUpdate()->first();
            // 4d: closing would switch the card lock off and let guardians see numbers without a published card while an approved or published card exists.
            if ($mode === 'closed' && $this->hasLiveCards($levelTerm, $section)) {
                throw new InvalidArgumentException('Cards of this section are approved or published for this term. Unpublish and withdraw the approval first, then close the term.');
            }
            $was = $row?->mode;
            $values = ['mode' => $mode, 'opened_by' => $actor->id, 'reason' => trim($reason)];
            $row = $row === null ? ReportCardTerm::create($values + ['level_term_id' => $levelTerm->id, 'section_id' => $section->id]) : tap($row)->update($values);
            AuditService::log($actor, $mode === 'open' ? 'report_card.term_opened' : 'report_card.term_closed', ReportCardTerm::class, $row->id, ['mode' => $was ?? 'closed'], [
                'level_term_id' => $levelTerm->id, 'section_id' => $section->id, 'mode' => $mode, 'reason_length' => mb_strlen(trim($reason)),
            ]);

            return $row;
        });
    }

    /** Any approved, published or sent card of a pupil enrolled in a class of this section for the term's year. */
    private function hasLiveCards(LevelTerm $levelTerm, Section $section): bool
    {
        $levelTerm->loadMissing('term');
        $classIds = SchoolClass::whereIn('year_group_id', $section->yearGroups()->select('id'))->select('id');
        $pupils = Enrollment::where('academic_year_id', $levelTerm->term->academic_year_id)->whereIn('class_id', $classIds)->select('student_id');

        return ReportCard::where('level_term_id', $levelTerm->id)->whereIn('status', ReportCard::LOCKING)->whereIn('student_id', $pupils)->exists();
    }
}
