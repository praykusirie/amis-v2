<?php

namespace App\Modules\Examinations\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use App\Modules\Examinations\Events\ExamSubmitted;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Models\ExaminationExcuseRequest;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Models\ExaminationWindow;
use App\Modules\Examinations\Support\ExamSettings;
use App\Modules\Homework\Actions\StoreHomeworkFiles;
use App\Modules\Homework\Support\AttachmentChecker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * A teacher sends an exam paper for review, or sends a rejected one again. The window is read again, under a lock, at the moment the row is written.
 * After closing, a paper gets in only with an approved excuse, or when it replaces a rejected one whose chain started in time.
 */
class SubmitPaperAction
{
    /**
     * @param  array{window_id: int|string, class_id: int|string, subject_id: int|string, title: string, copies_required: int|string, printing_instructions?: ?string, needed_by: string}  $data
     *
     * @throws ExamException
     */
    public function execute(User $actor, array $data, UploadedFile $file, ?ExaminationSubmission $rejected = null): ExaminationSubmission
    {
        // A resubmission keeps the window, class and subject of the paper it replaces, whatever was posted.
        if ($rejected !== null) {
            $data = ['window_id' => $rejected->window_id, 'class_id' => $rejected->class_id, 'subject_id' => $rejected->subject_id] + $data;
        }
        $class = SchoolClass::with('yearGroup.section')->findOrFail($data['class_id']);
        $subject = Subject::findOrFail($data['subject_id']);
        Gate::forUser($actor)->authorize('submit', [ExaminationSubmission::class, $class, $subject]);
        if (! $class->is_active || $subject->section_id !== $class->yearGroup->section_id || ! $subject->is_active) {
            throw new ExamException('That subject is not taught in this class.', 'subject_id');
        }
        if (($problem = AttachmentChecker::problem($file, ExamSettings::maxBytes(), ExamSettings::examTypes())) !== null) {
            throw new ExamException($problem, 'file');
        }

        $uuid = (string) Str::uuid();
        $ext = strtolower($file->getClientOriginalExtension());
        $path = null;
        try {
            $paper = DB::transaction(function () use ($actor, $data, $file, $rejected, $class, $subject, $uuid, $ext, &$path): ExaminationSubmission {
                $window = ExaminationWindow::whereKey($data['window_id'])->lockForUpdate()->first();
                if ($window === null || $window->section_id !== $class->yearGroup->section_id) {
                    throw new ExamException('This submission window is not open for this class.', 'window_id');
                }
                $parent = $rejected === null ? null : $this->replaceable($actor, $rejected);
                $excuse = $window->accepting() ? null : $this->excuseFor($actor, $window, $class, $subject, $parent);
                $path = "exams/{$window->academic_year_id}/{$uuid}/".Str::uuid().".{$ext}";
                // The disk does not throw, so a failed write must be checked or a paper with no file would be saved.
                if (! Storage::disk('private')->put($path, (string) file_get_contents((string) $file->getRealPath()))) {
                    throw new ExamException('The file could not be saved. Try again.', 'file');
                }
                $paper = ExaminationSubmission::create([
                    'uuid' => $uuid, 'window_id' => $window->id, 'revision_of' => $parent?->id, 'excuse_request_id' => $excuse?->id, 'academic_year_id' => $window->academic_year_id, 'term_id' => $window->term_id,
                    'class_id' => $class->id, 'subject_id' => $subject->id, 'document_type' => 'exam', 'title' => trim($data['title']),
                    'file_path' => $path, 'original_filename' => StoreHomeworkFiles::displayName($file->getClientOriginalName(), $ext),
                    'file_mime' => AttachmentChecker::mimeFor($ext), 'file_size' => (int) $file->getSize(),
                    'copies_required' => (int) $data['copies_required'], 'printing_instructions' => $data['printing_instructions'] ?? null,
                    'needed_by' => $data['needed_by'], 'status' => 'submitted', 'submitted_by' => $actor->id,
                ]);
                $excuse?->update(['used_at' => now()]);
                AuditService::log($actor, 'examinations.submitted', 'examination_submission', $paper->id, null, [
                    'window_id' => $window->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'copies' => $paper->copies_required,
                    'revision_of' => $paper->revision_of, 'excuse_request_id' => $excuse?->id,
                ]);

                return $paper;
            });
        } catch (Throwable $e) {
            if ($path !== null) {
                Storage::disk('private')->delete($path);
            }
            throw $e;
        }
        // Outside the try: a failing listener must never delete the file of a saved paper.
        ExamSubmitted::dispatch($paper->id);

        return $paper;
    }

    /** The rejected paper, still mine and not yet sent again. */
    private function replaceable(User $actor, ExaminationSubmission $rejected): ExaminationSubmission
    {
        $parent = ExaminationSubmission::whereKey($rejected->id)->lockForUpdate()->firstOrFail();
        if ($parent->submitted_by !== $actor->id || $parent->document_type !== 'exam' || $parent->status !== 'rejected') {
            throw new ExamException('Only your own rejected paper can be sent again.', 'file');
        }
        if (ExaminationSubmission::where('revision_of', $parent->id)->exists()) {
            throw new ExamException('This paper has already been sent again.', 'file');
        }

        return $parent;
    }

    /** Null when no excuse is needed; otherwise the approved, unused excuse that this paper uses up. */
    private function excuseFor(User $actor, ExaminationWindow $window, SchoolClass $class, Subject $subject, ?ExaminationSubmission $parent): ?ExaminationExcuseRequest
    {
        $closed = $window->state() === 'closed';
        // Last year's window takes no more papers, even as a resubmission.
        $thisYear = $window->academic_year_id === (int) AcademicYear::where('is_current', true)->value('id');
        if ($closed && $thisYear && $parent !== null && $this->startedInTime($parent)) {
            return null;
        }
        $excuse = $closed ? ExaminationExcuseRequest::where(['teacher_id' => $actor->id, 'window_id' => $window->id, 'class_id' => $class->id, 'subject_id' => $subject->id])
            ->where('status', 'approved')->whereNull('used_at')->orderBy('id')->lockForUpdate()->first() : null;

        return $excuse ?? throw new ExamException('This submission window is not open for this class. A late paper needs an approved excuse.', 'window_id');
    }

    /** The first paper of the chain needed no excuse. */
    private function startedInTime(ExaminationSubmission $paper): bool
    {
        while ($paper->revision_of !== null) {
            $paper = ExaminationSubmission::findOrFail($paper->revision_of);
        }

        return $paper->excuse_request_id === null;
    }
}
