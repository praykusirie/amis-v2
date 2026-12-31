<?php

namespace App\Modules\Examinations\Actions;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use App\Modules\Examinations\Events\WorksheetSubmitted;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Support\ExamAccess;
use App\Modules\Examinations\Support\ExamSettings;
use App\Modules\Examinations\Support\PaperFile;
use App\Modules\Homework\Support\AttachmentChecker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** A worksheet or homework sheet goes straight to the print queue: no window and no reviewer. */
class SubmitWorksheetAction
{
    /**
     * @param  array{class_id: int|string, subject_id: int|string, title: string, copies_required: int|string, printing_instructions?: ?string, needed_by: string}  $data
     *
     * @throws ExamException
     */
    public function execute(User $actor, array $data, UploadedFile $file): ExaminationSubmission
    {
        $class = SchoolClass::with('yearGroup.section')->findOrFail($data['class_id']);
        $subject = Subject::findOrFail($data['subject_id']);
        Gate::forUser($actor)->authorize('submit', [ExaminationSubmission::class, $class, $subject]);
        if (! $class->is_active || $subject->section_id !== $class->yearGroup->section_id || ! $subject->is_active) {
            throw new ExamException('That subject is not taught in this class.', 'subject_id');
        }
        if (($problem = AttachmentChecker::problem($file, ExamSettings::maxBytes(), ExamSettings::worksheetTypes())) !== null) {
            throw new ExamException($problem, 'file');
        }
        $term = ExamAccess::currentTerm($class->yearGroup->section)
            ?? throw new ExamException('No term is open for this class yet. Ask an administrator to set the current term.', 'class_id');

        $uuid = (string) Str::uuid();
        $stored = null;
        try {
            $paper = DB::transaction(function () use ($actor, $data, $file, $class, $subject, $term, $uuid, &$stored): ExaminationSubmission {
                $stored = PaperFile::store($file, $term->academic_year_id, $uuid);
                $paper = ExaminationSubmission::create($stored + [
                    'uuid' => $uuid, 'academic_year_id' => $term->academic_year_id, 'term_id' => $term->id, 'class_id' => $class->id, 'subject_id' => $subject->id,
                    'document_type' => 'worksheet', 'title' => trim($data['title']), 'copies_required' => (int) $data['copies_required'],
                    'printing_instructions' => $data['printing_instructions'] ?? null, 'needed_by' => $data['needed_by'], 'status' => 'approved', 'submitted_by' => $actor->id,
                ]);
                AuditService::log($actor, 'examinations.worksheet_submitted', 'examination_submission', $paper->id, null, [
                    'class_id' => $class->id, 'subject_id' => $subject->id, 'copies' => $paper->copies_required,
                ]);

                return $paper;
            });
        } catch (Throwable $e) {
            if ($stored !== null) {
                Storage::disk('private')->delete($stored['file_path']);
            }
            throw $e;
        }
        WorksheetSubmitted::dispatch($paper->id);

        return $paper;
    }
}
