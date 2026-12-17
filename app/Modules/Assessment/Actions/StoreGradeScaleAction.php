<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StoreGradeScaleAction
{
    /**
     * Creates the scale, or its next version when the name already exists in the section.
     *
     * @param  array{section_id: int|string, name: string, bands: array<int, array<string, mixed>>}  $data
     */
    public function execute(array $data, User $actor): GradeScale
    {
        $section = Section::findOrFail((int) $data['section_id']);
        Gate::forUser($actor)->authorize('create', [GradeScale::class, $section]);

        $bands = array_values($data['bands']);
        $mins = array_map(fn ($b) => (int) round((float) $b['min_score'] * 100), $bands);
        $labels = array_map(fn ($b) => mb_strtolower((string) $b['label']), $bands);

        if (count(array_unique($mins)) !== count($mins) || count(array_unique($labels)) !== count($labels)) {
            throw ValidationException::withMessages(['bands' => 'Each grade needs its own letter and its own lowest score.']);
        }
        if (! in_array(0, $mins, true)) {
            throw ValidationException::withMessages(['bands' => 'One grade must start at 0, so every score gets a grade.']);
        }

        // The collation can call two labels equal that PHP does not (A and Á).
        try {
            return DB::transaction(function () use ($data, $bands, $section, $actor): GradeScale {
                // Serialises version numbering for the section.
                Section::whereKey($section->id)->lockForUpdate()->first();
                $version = 1 + (int) GradeScale::where('section_id', $section->id)->where('name', $data['name'])->max('version');

                $scale = GradeScale::create(['section_id' => $section->id, 'name' => $data['name'], 'version' => $version]);
                foreach ($bands as $band) {
                    $scale->bands()->create([
                        'label' => $band['label'],
                        'min_score' => $band['min_score'],
                        'descriptor' => $band['descriptor'] ?? null,
                    ]);
                }

                AuditService::log($actor, 'assessment.grade_scale_created', GradeScale::class, $scale->id, null, $data);

                return $scale;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['bands' => 'Each grade needs its own letter and its own lowest score.']);
        }
    }
}
