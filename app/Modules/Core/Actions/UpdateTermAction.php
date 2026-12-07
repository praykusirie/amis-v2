<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use InvalidArgumentException;

class UpdateTermAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Term $term, array $data, User $actor): Term
    {
        $year = AcademicYear::findOrFail($term->academic_year_id);
        $startDate = $data['start_date'];
        $endDate = $data['end_date'];

        if ($startDate < $year->start_date->format('Y-m-d') || $endDate > $year->end_date->format('Y-m-d')) {
            throw new InvalidArgumentException('Term dates must fall within the academic year.');
        }

        if ($endDate <= $startDate) {
            throw new InvalidArgumentException('End date must be after start date.');
        }

        $overlap = Term::where('academic_year_id', $term->academic_year_id)
            ->where('id', '!=', $term->id)
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('start_date', [$startDate, $endDate])
                    ->orWhereBetween('end_date', [$startDate, $endDate])
                    ->orWhere(function ($q) use ($startDate, $endDate) {
                        $q->where('start_date', '<=', $startDate)
                            ->where('end_date', '>=', $endDate);
                    });
            })
            ->exists();

        if ($overlap) {
            throw new InvalidArgumentException('Term dates overlap with an existing term in this year.');
        }

        $before = $term->toArray();

        $term->update([
            'name' => $data['name'],
            'sort_order' => $data['sort_order'] ?? $term->sort_order,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);

        AuditService::log($actor, 'update', 'terms', $term->id, $before, $term->fresh()->toArray());

        return $term;
    }
}
