<?php

namespace App\Modules\Homework\Policies;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Homework\Models\HomeworkPost;
use App\Modules\Homework\Support\HomeworkAccess;

/** Every answer comes from HomeworkAccess. Post abilities take the class, subject and academic year; the others take the post. */
class HomeworkPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('planning.view');
    }

    public function post(User $user, SchoolClass $class, Subject $subject, int $academicYearId): bool
    {
        return HomeworkAccess::for($user, $academicYearId)->canPost($class, $subject);
    }

    public function view(User $user, HomeworkPost $post): bool
    {
        $post->loadMissing('schoolClass.yearGroup.section', 'subject');

        return HomeworkAccess::for($user, $post->academic_year_id)->canView($post);
    }

    public function update(User $user, HomeworkPost $post): bool
    {
        $post->loadMissing('schoolClass.yearGroup.section', 'subject');

        return HomeworkAccess::for($user, $post->academic_year_id)->canEdit($post);
    }

    public function withdraw(User $user, HomeworkPost $post): bool
    {
        $post->loadMissing('schoolClass.yearGroup.section', 'subject');

        return HomeworkAccess::for($user, $post->academic_year_id)->canWithdraw($post);
    }

    public function download(User $user, HomeworkPost $post): bool
    {
        $post->loadMissing('schoolClass.yearGroup.section', 'subject');

        return HomeworkAccess::for($user, $post->academic_year_id)->canDownload($post);
    }
}
