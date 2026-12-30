<?php

namespace App\Modules\Homework\Support;

use App\Modules\Core\Models\Subject;
use App\Modules\Homework\Models\HomeworkPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * THE rule for who a post is for. The staff "visible to N pupils" count, the download check and (7b) the parent portal all ask here, so they cannot
 * disagree. A core subject targets every pupil with an active enrolment in the class; an optional subject only the pupils enrolled in it.
 */
final class HomeworkTargets
{
    /** The pupils a post in this class and subject reaches, as a query of `students.id`. */
    public static function studentIds(int $classId, Subject $subject, int $academicYearId): QueryBuilder
    {
        return DB::table('student_enrollments')
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->where('student_enrollments.class_id', $classId)
            ->where('student_enrollments.academic_year_id', $academicYearId)
            ->where('student_enrollments.status', 'active')
            ->where('students.status', 'active')
            ->when($subject->is_optional, fn (QueryBuilder $q) => $q->whereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('student_subjects')
                ->whereColumn('student_subjects.student_id', 'student_enrollments.student_id')
                ->where('student_subjects.subject_id', $subject->id)
                ->where('student_subjects.academic_year_id', $academicYearId)))
            ->select('students.id');
    }

    public static function count(HomeworkPost $post): int
    {
        return self::studentIds($post->class_id, $post->subject, $post->academic_year_id)->count();
    }

    public static function reaches(HomeworkPost $post, int $studentId): bool
    {
        return self::studentIds($post->class_id, $post->subject, $post->academic_year_id)->where('students.id', $studentId)->exists();
    }

    /**
     * Active posts that reach one pupil (the 7b portal read). The caller must already have proved the pupil is the parent's own child.
     *
     * @return Builder<HomeworkPost>
     */
    public static function postsForStudent(int $studentId): Builder
    {
        return HomeworkPost::query()->where('homework_posts.status', 'active')
            ->whereExists(fn (QueryBuilder $e) => $e->selectRaw('1')->from('student_enrollments')
                ->join('students', 'students.id', '=', 'student_enrollments.student_id')
                ->whereColumn('student_enrollments.class_id', 'homework_posts.class_id')
                ->whereColumn('student_enrollments.academic_year_id', 'homework_posts.academic_year_id')
                ->where('student_enrollments.student_id', $studentId)
                ->where('student_enrollments.status', 'active')->where('students.status', 'active'))
            ->where(fn (Builder $q) => $q
                ->whereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('subjects')->whereColumn('subjects.id', 'homework_posts.subject_id')->where('subjects.is_optional', false))
                ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('student_subjects')
                    ->whereColumn('student_subjects.subject_id', 'homework_posts.subject_id')
                    ->whereColumn('student_subjects.academic_year_id', 'homework_posts.academic_year_id')
                    ->where('student_subjects.student_id', $studentId)));
    }
}
