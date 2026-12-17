<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\ResultType;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StoreSchemeDefaultAction
{
    /**
     * Which scheme a year group's future term links come from. Existing links are untouched.
     *
     * @param  array<string, mixed>  $data  year_group_id, entry_kind, assessment_scheme_id
     */
    public function execute(array $data, User $actor): YearGroupSchemeDefault
    {
        $yearGroup = YearGroup::with('section')->findOrFail((int) $data['year_group_id']);
        Gate::forUser($actor)->authorize('create', [YearGroupSchemeDefault::class, $yearGroup->section]);

        $kind = (string) $data['entry_kind'];
        $scheme = AssessmentScheme::has('versions')->find((int) $data['assessment_scheme_id']);

        if ($scheme === null || $scheme->section_id !== $yearGroup->section_id
            || ! in_array($kind, EntryKinds::for($yearGroup->section->code), true)
            || ($scheme->result_type === ResultType::RATINGS) !== ($kind !== 'numeric')) {
            throw ValidationException::withMessages(['assessment_scheme_id' => 'That scheme does not fit this year group and type.']);
        }

        return DB::transaction(function () use ($yearGroup, $kind, $scheme, $actor): YearGroupSchemeDefault {
            $default = YearGroupSchemeDefault::where('year_group_id', $yearGroup->id)->where('entry_kind', $kind)->lockForUpdate()->first();
            $before = $default ? ['assessment_scheme_id' => $default->assessment_scheme_id] : null;
            $default ??= new YearGroupSchemeDefault(['year_group_id' => $yearGroup->id, 'entry_kind' => $kind]);
            $default->assessment_scheme_id = $scheme->id;
            $default->save();

            AuditService::log($actor, 'assessment.scheme_default_set', YearGroupSchemeDefault::class, $default->id, $before, [
                'year_group_id' => $yearGroup->id,
                'entry_kind' => $kind,
                'assessment_scheme_id' => $scheme->id,
            ]);

            return $default;
        });
    }
}
