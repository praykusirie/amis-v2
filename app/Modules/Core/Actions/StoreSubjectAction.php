<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StoreSubjectAction
{
    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws \InvalidArgumentException
     */
    public function execute(array $data, User $actor): Subject
    {
        Gate::forUser($actor)->authorize('create', Subject::class);

        $section = Section::findOrFail((int) $data['section_id']);
        $this->checkSectionAccess($actor, $section);

        return DB::transaction(function () use ($data, $actor): Subject {
            $subject = Subject::create([
                'section_id' => $data['section_id'],
                'name' => $data['name'],
                'code' => $data['code'] ?? null,
                'subject_type' => $data['subject_type'] ?? null,
                'category' => $data['category'] ?? null,
                'is_optional' => $data['is_optional'] ?? false,
                'is_active' => true,
            ]);

            AuditService::log($actor, 'subject.created', Subject::class, $subject->id, null, [
                'section_id' => $subject->section_id,
                'name' => $subject->name,
                'code' => $subject->code,
            ]);

            return $subject;
        });
    }

    private function checkSectionAccess(User $actor, Section $section): void
    {
        if ($actor->hasRole(['super_admin', 'admin'])) {
            return;
        }

        $userSectionIds = $actor->scopedSections()->pluck('sections.id');

        if ($userSectionIds->isEmpty() || ! $userSectionIds->contains($section->id)) {
            throw new \InvalidArgumentException('You do not have access to this section.');
        }
    }
}
