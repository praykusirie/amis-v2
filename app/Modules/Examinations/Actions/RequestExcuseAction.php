<?php

namespace App\Modules\Examinations\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Models\ExaminationExcuseRequest;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Models\ExaminationWindow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** A teacher asks to send a paper to a window that has closed. */
class RequestExcuseAction
{
    /** @param  array{window_id: int|string, class_id: int|string, subject_id: int|string, reason: string}  $data */
    public function execute(User $actor, array $data): ExaminationExcuseRequest
    {
        $class = SchoolClass::with('yearGroup')->findOrFail($data['class_id']);
        $subject = Subject::findOrFail($data['subject_id']);
        Gate::forUser($actor)->authorize('submit', [ExaminationSubmission::class, $class, $subject]);

        return DB::transaction(function () use ($actor, $data, $class, $subject): ExaminationExcuseRequest {
            // The window lock also stops two identical requests arriving together.
            $window = ExaminationWindow::whereKey($data['window_id'])->lockForUpdate()->first();
            if ($window === null || $window->section_id !== $class->yearGroup->section_id || $subject->section_id !== $window->section_id || $window->state() !== 'closed'
                || $window->academic_year_id !== (int) AcademicYear::where('is_current', true)->value('id')) {
                throw new ExamException('An excuse can be asked for a closed window of this class only.', 'window_id');
            }
            $key = ['teacher_id' => $actor->id, 'window_id' => $window->id, 'class_id' => $class->id, 'subject_id' => $subject->id];
            if (ExaminationExcuseRequest::where($key)->whereNull('used_at')->whereIn('status', ['pending', 'approved'])->exists()) {
                throw new ExamException('You already have a request for this window, class and subject.', 'window_id');
            }
            $excuse = ExaminationExcuseRequest::create($key + [
                'academic_year_id' => $window->academic_year_id, 'term_id' => $window->term_id, 'reason' => trim($data['reason']), 'status' => 'pending',
            ]);
            AuditService::log($actor, 'examinations.excuse_requested', 'examination_excuse_request', $excuse->id, null, [
                'window_id' => $window->id, 'class_id' => $class->id, 'subject_id' => $subject->id,
            ]);

            return $excuse;
        });
    }
}
