<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StoreTermAction
{
    /**
     * Creates the term and both level_terms rows atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): Term
    {
        return DB::transaction(function () use ($data, $actor) {
            $year = AcademicYear::findOrFail($data['academic_year_id']);
            $this->checkWithinYear($year, $data['start_date'], $data['end_date']);
            $this->checkNoOverlap($year->id, $data['start_date'], $data['end_date']);

            $term = Term::create([
                'academic_year_id' => $year->id,
                'name' => $data['name'],
                'sort_order' => $data['sort_order'] ?? 0,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
            ]);

            LevelTerm::create(['term_id' => $term->id, 'level' => 'primary']);
            LevelTerm::create(['term_id' => $term->id, 'level' => 'secondary']);

            AuditService::log($actor, 'create', 'terms', $term->id, null, $term->toArray());

            return $term;
        });
    }

    private function checkWithinYear(AcademicYear $year, string $startDate, string $endDate): void
    {
        if ($startDate < $year->start_date->format('Y-m-d') || $endDate > $year->end_date->format('Y-m-d')) {
            throw new InvalidArgumentException('Term dates must fall within the academic year.');
        }

        if ($endDate <= $startDate) {
            throw new InvalidArgumentException('End date must be after start date.');
        }
    }

    private function checkNoOverlap(int $yearId, string $startDate, string $endDate, ?int $excludeId = null): void
    {
        $query = Term::where('academic_year_id', $yearId)
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('start_date', [$startDate, $endDate])
                    ->orWhereBetween('end_date', [$startDate, $endDate])
                    ->orWhere(function ($q) use ($startDate, $endDate) {
                        $q->where('start_date', '<=', $startDate)
                            ->where('end_date', '>=', $endDate);
                    });
            });

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        if ($query->exists()) {
            throw new InvalidArgumentException('Term dates overlap with an existing term in this year.');
        }
    }
}
