<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StoreRatingScaleAction
{
    /**
     * Creates the scale, or its next version when the name already exists in the section.
     *
     * @param  array{section_id: int|string, name: string, options: array<int, array<string, mixed>>}  $data
     */
    public function execute(array $data, User $actor): RatingScale
    {
        $section = Section::findOrFail((int) $data['section_id']);
        Gate::forUser($actor)->authorize('create', [RatingScale::class, $section]);

        $options = array_values($data['options']);

        // The unique index is the duplicate check: its collation also treats accented spellings as equal.
        try {
            return DB::transaction(function () use ($data, $options, $section, $actor): RatingScale {
                // Serialises version numbering for the section.
                Section::whereKey($section->id)->lockForUpdate()->first();
                $version = 1 + (int) RatingScale::where('section_id', $section->id)->where('name', $data['name'])->max('version');

                $scale = RatingScale::create(['section_id' => $section->id, 'name' => $data['name'], 'version' => $version]);
                foreach ($options as $i => $option) {
                    $scale->options()->create([
                        'label' => $option['label'],
                        'description' => $option['description'] ?? null,
                        'legend' => $option['legend'] ?? null,
                        'sort' => $i + 1,
                    ]);
                }

                AuditService::log($actor, 'assessment.rating_scale_created', RatingScale::class, $scale->id, null, $data);

                return $scale;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['options' => 'Each rating needs its own name.']);
        }
    }
}
