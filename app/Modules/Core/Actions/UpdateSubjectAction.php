<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UpdateSubjectAction
{
    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function execute(array $data, Subject $subject, User $actor): Subject
    {
        Gate::forUser($actor)->authorize('update', $subject);

        return DB::transaction(function () use ($data, $subject, $actor): Subject {
            $before = $subject->only(['name', 'code', 'subject_type', 'category', 'is_optional']);

            $subject->update([
                'name' => $data['name'],
                'code' => $data['code'] ?? null,
                'subject_type' => $data['subject_type'] ?? null,
                'category' => $data['category'] ?? null,
                'is_optional' => $data['is_optional'] ?? false,
            ]);

            AuditService::log($actor, 'subject.updated', Subject::class, $subject->id, $before, [
                'name' => $subject->name,
                'code' => $subject->code,
                'subject_type' => $subject->subject_type,
                'category' => $subject->category,
                'is_optional' => $subject->is_optional,
            ]);

            return $subject;
        });
    }
}
