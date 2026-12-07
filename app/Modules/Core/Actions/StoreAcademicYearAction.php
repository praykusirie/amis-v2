<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Services\AuditService;

class StoreAcademicYearAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): AcademicYear
    {
        $year = AcademicYear::create([
            'year_label' => $data['year_label'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'is_current' => false, // use SetCurrentAcademicYearAction to activate
        ]);

        AuditService::log($actor, 'create', 'academic_years', $year->id, null, $year->toArray());

        return $year;
    }
}
