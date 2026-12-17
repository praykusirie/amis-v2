<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StoreSchemeAction
{
    public function __construct(private StoreSchemeVersionAction $storeVersion) {}

    /**
     * A new scheme and its first version, or nothing.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): SchemeVersion
    {
        $section = Section::findOrFail((int) $data['section_id']);
        Gate::forUser($actor)->authorize('create', [AssessmentScheme::class, $section]);

        return DB::transaction(function () use ($data, $section, $actor): SchemeVersion {
            Section::whereKey($section->id)->lockForUpdate()->first();
            if (AssessmentScheme::where('section_id', $section->id)->where('name', $data['name'])->exists()) {
                throw ValidationException::withMessages(['name' => 'This section already has a scheme with that name.']);
            }

            $scheme = AssessmentScheme::create([
                'section_id' => $section->id,
                'name' => $data['name'],
                'result_type' => $data['result_type'],
            ]);
            AuditService::log($actor, 'assessment.scheme_created', AssessmentScheme::class, $scheme->id, null, [
                'section_id' => $section->id, 'name' => $scheme->name, 'result_type' => $scheme->result_type,
            ]);

            return $this->storeVersion->execute($scheme, $data, $actor);
        });
    }
}
