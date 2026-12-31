<?php

namespace App\Modules\Examinations\Support;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Examinations\Models\ExaminationExcuseRequest;
use App\Modules\Examinations\Models\ExaminationWindow;
use Illuminate\Support\Collection;

/** What the exam forms may offer a person: their class and subject pairs, and the windows they can send to or ask about. */
final class ExamOptions
{
    /** @return Collection<int, array{key: string, class_id: int, subject_id: int, section_id: int, label: string}> */
    public static function pairs(User $user): Collection
    {
        $pair = fn (SchoolClass $c, Subject $s) => [
            'key' => "{$c->id}:{$s->id}", 'class_id' => $c->id, 'subject_id' => $s->id, 'section_id' => (int) $c->yearGroup->section_id, 'label' => "{$c->display_name}, {$s->name}",
        ];
        if (ExamAccess::isAdmin($user)) {
            $subjects = Subject::where('is_active', true)->get()->groupBy('section_id');

            return SchoolClass::with('yearGroup')->where('is_active', true)->get()->flatMap(fn (SchoolClass $c) => $subjects->get($c->yearGroup->section_id, collect())->map(fn (Subject $s) => $pair($c, $s)))
                ->sortBy('label')->values();
        }

        return TeacherAssignment::where('user_id', $user->id)->whereHas('academicYear', fn ($q) => $q->where('is_current', true))
            ->with(['schoolClass.yearGroup', 'subject'])->get()->filter(fn (TeacherAssignment $a) => $a->subject->is_active && $a->schoolClass->is_active)
            ->map(fn (TeacherAssignment $a) => $pair($a->schoolClass, $a->subject))->sortBy('label')->values();
    }

    /** @return Collection<int, covariant array<string, mixed>> windows taking papers now, for the sections this person teaches */
    public static function openWindows(User $user): Collection
    {
        return ExaminationWindow::whereIn('section_id', self::pairs($user)->pluck('section_id')->unique())
            ->where('academic_year_id', ExamAccess::currentYearId())->where('status', 'open')->where('opens_at', '<=', now())->where('closes_at', '>', now())
            ->with('section:id,name')->orderBy('closes_at')->get()->map(fn (ExaminationWindow $w) => self::window($w) + ['only' => null])->values();
    }

    /** @return Collection<int, covariant array<string, mixed>> closed windows an approved, unused excuse lets this person send to, with the pairs it covers */
    public static function excusedWindows(User $user): Collection
    {
        return ExaminationExcuseRequest::where('teacher_id', $user->id)->where('status', 'approved')->whereNull('used_at')
            ->where('academic_year_id', ExamAccess::currentYearId())->with('window.section:id,name')->get()
            ->filter(fn (ExaminationExcuseRequest $e) => $e->window->state() === 'closed')->groupBy('window_id')
            ->map(fn (Collection $group) => self::window($group->first()->window) + [
                'only' => $group->map(fn (ExaminationExcuseRequest $e) => "{$e->class_id}:{$e->subject_id}")->values()->all(),
            ])->values();
    }

    /** @return Collection<int, covariant array<string, mixed>> closed windows of this year that an excuse can be asked for */
    public static function closedWindows(User $user): Collection
    {
        return ExaminationWindow::whereIn('section_id', self::pairs($user)->pluck('section_id')->unique())
            ->whereHas('term.academicYear', fn ($q) => $q->where('is_current', true))
            ->where(fn ($q) => $q->where('status', 'closed')->orWhere('closes_at', '<=', now()))
            ->with('section:id,name')->latest('closes_at')->get()->map(fn (ExaminationWindow $w) => self::window($w) + ['only' => null])->values();
    }

    /** @return array{id: int, title: string, section_id: int, section: string, closes: string, countdown: string} */
    private static function window(ExaminationWindow $w): array
    {
        return [
            'id' => $w->id, 'title' => $w->title, 'section_id' => $w->section_id, 'section' => $w->section->name,
            'closes' => $w->closes_at->copy()->setTimezone(ExaminationWindow::TZ)->format('d M Y H:i'), 'countdown' => $w->countdown(),
        ];
    }
}
