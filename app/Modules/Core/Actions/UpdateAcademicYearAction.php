<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Services\AuditService;

class UpdateAcademicYearAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(AcademicYear $year, array $data, User $actor): AcademicYear
    {
        $before = $year->toArray();

        $year->update([
            'year_label' => $data['year_label'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
        ]);

        AuditService::log($actor, 'update', 'academic_years', $year->id, $before, $year->fresh()->toArray());

        return $year;
    }
}
