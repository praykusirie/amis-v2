<?php

namespace App\Modules\Examinations\Support;

use App\Models\User;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Models\ExaminationWindow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** The jobs a person may print: exams that were approved and worksheets, in their sections (all for an admin). The queue page and the home cards both ask here. */
final class PrintQueue
{
    /** @return Builder<ExaminationSubmission> */
    public static function query(User $user, string $status): Builder
    {
        return ExaminationSubmission::query()->where('status', $status)
            ->when(! ExamAccess::isAdmin($user), fn (Builder $q) => $q->whereHas('schoolClass.yearGroup', fn (Builder $g) => $g->whereIn('section_id', ExamAccess::sectionIds($user))));
    }

    /** Today in school time, for "past needed-by date". */
    public static function today(): string
    {
        return Carbon::now(ExaminationWindow::TZ)->toDateString();
    }

    /** @return list<array{key: string, label: string, value: string, hint: string, href: string, action: string}> */
    public static function homeCards(User $user): array
    {
        if (! $user->is_active || ! $user->can('examinations.print')) {
            return [];
        }
        $waiting = self::query($user, 'approved')->count();
        $late = self::query($user, 'approved')->where('needed_by', '<', self::today())->count();

        return [
            ['key' => 'to_print', 'label' => 'Waiting to print', 'value' => (string) $waiting,
                'hint' => $waiting === 0 ? 'Nothing is waiting for you.' : 'Exam papers and worksheets, soonest first.', 'href' => '/exams/print', 'action' => 'Open the print queue'],
            ['key' => 'late_print', 'label' => 'Past needed-by date', 'value' => (string) $late,
                'hint' => $late === 0 ? 'Nothing is overdue.' : 'Waiting jobs whose date has passed.', 'href' => '/exams/print', 'action' => 'See them'],
        ];
    }
}
