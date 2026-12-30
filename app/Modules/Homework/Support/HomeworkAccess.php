<?php

namespace App\Modules\Homework\Support;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Homework\Models\HomeworkPost;
use App\Modules\Planning\Support\PlanningAccess;

/**
 * Who may post, see, edit, withdraw and download homework. Built on PlanningAccess so planning and homework answer the same way:
 * post = assigned teacher (homeroom only for assigned subjects), head of the level, admin; never an assistant or a deputy.
 * Withdraw = the author, or a leader in scope (admin, head of the level, deputy inside the band).
 */
final class HomeworkAccess
{
    private function __construct(private readonly User $user, private readonly PlanningAccess $planning) {}

    public static function for(User $user, int $academicYearId): self
    {
        return new self($user, PlanningAccess::for($user, $academicYearId));
    }

    public function canPost(SchoolClass $class, Subject $subject): bool
    {
        return $this->planning->canWrite($class, $subject);
    }

    public function canView(HomeworkPost $post): bool
    {
        return $this->isAuthor($post) && $this->user->can('planning.view') || $this->planning->canView($post->schoolClass, $post->subject);
    }

    public function canEdit(HomeworkPost $post): bool
    {
        return $this->isAuthor($post) && $this->planning->canWrite($post->schoolClass, $post->subject);
    }

    public function canWithdraw(HomeworkPost $post): bool
    {
        return $this->canEdit($post) || $this->planning->canDecide($post->schoolClass);
    }

    /** A withdrawn post's files stay available to its author and the leaders in scope, as evidence. */
    public function canDownload(HomeworkPost $post): bool
    {
        if ($post->status === 'withdrawn') {
            return $this->isAuthor($post) && $this->user->can('planning.view') || $this->planning->canDecide($post->schoolClass);
        }

        return $this->canView($post);
    }

    private function isAuthor(HomeworkPost $post): bool
    {
        return $post->posted_by === $this->user->id;
    }
}
