<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Top-bar search over students, staff and classes. Each group follows the rules of its own list page:
 * students and classes stay inside the viewer's sections, limited staff viewers see only their own sections
 * and never search by email. Results carry a name, one detail line and a link, nothing more.
 */
class GlobalSearchAction
{
    public const MIN_LENGTH = 2;

    public const PER_GROUP = 5;

    /**
     * @return array{students: list<array<string, mixed>>, staff: list<array<string, mixed>>, classes: list<array<string, mixed>>}
     */
    public function execute(User $user, string $query, bool $students, bool $staff, bool $staffFull, bool $classes): array
    {
        $words = $this->words($query);

        if ($words === []) {
            return ['students' => [], 'staff' => [], 'classes' => []];
        }

        return [
            'students' => $students ? $this->students($user, $words) : [],
            'staff' => $staff ? $this->staff($user, $words, $staffFull) : [],
            'classes' => $classes ? $this->classes($user, $words) : [],
        ];
    }

    /**
     * Up to four search words, each escaped so % and _ are matched literally.
     *
     * @return list<string>
     */
    private function words(string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query) < self::MIN_LENGTH) {
            return [];
        }

        return collect(preg_split('/\s+/', $query) ?: [])
            ->filter(fn (string $w) => $w !== '')
            ->take(4)
            ->map(fn (string $w) => '%'.addcslashes($w, '%_\\').'%')
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $words
     * @return list<array<string, mixed>>
     */
    private function students(User $user, array $words): array
    {
        $query = Student::with('activeEnrollment.schoolClass.yearGroup')->visibleTo($user)->select('students.*');
        foreach ($words as $like) {
            $query->where(fn (Builder $q) => $q
                ->where('students.first_name', 'like', $like)
                ->orWhere('students.last_name', 'like', $like)
                ->orWhere('students.admission_number', 'like', $like));
        }

        return $query->orderBy('students.last_name')->orderBy('students.first_name')->limit(self::PER_GROUP)->get()
            ->map(fn (Student $s) => [
                'id' => $s->id,
                'name' => trim($s->first_name.' '.$s->last_name),
                'has_photo' => filled($s->photo_path),
                'detail' => trim($s->admission_number.' · '.($s->activeEnrollment === null ? 'Not enrolled' : $s->activeEnrollment->schoolClass->display_name), ' ·'),
                'href' => route('students.show', $s, false),
            ])->all();
    }

    /**
     * @param  list<string>  $words
     * @return list<array<string, mixed>>
     */
    private function staff(User $user, array $words, bool $full): array
    {
        $query = User::with('roles')->withHasPhoto();

        if (! $full) {
            $sectionIds = $user->sections()->pluck('sections.id');
            $query->whereHas('sections', fn (Builder $q) => $q->whereIn('sections.id', $sectionIds));
        }

        if (! $user->hasRole('super_admin')) {
            $query->withoutRole('super_admin');
        }

        foreach ($words as $like) {
            // A limited viewer must not probe email addresses they cannot see.
            $query->where(function (Builder $q) use ($like, $full) {
                $q->where('name', 'like', $like);
                if ($full) {
                    $q->orWhere('email', 'like', $like);
                }
            });
        }

        return $query->orderBy('name')->limit(self::PER_GROUP)->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'has_photo' => (bool) $u->has_photo,
                'detail' => ($role = $u->roles->pluck('name')->first()) === null ? 'Staff' : Str::headline((string) $role),
                'href' => route('staff.show', $u, false),
            ])->all();
    }

    /**
     * @param  list<string>  $words
     * @return list<array<string, mixed>>
     */
    private function classes(User $user, array $words): array
    {
        $query = SchoolClass::with('yearGroup.section');

        if (! $user->hasRole(['super_admin', 'admin'])) {
            $sectionIds = $user->scopedSections()->pluck('sections.id');
            $query->whereIn('year_group_id', YearGroup::whereIn('section_id', $sectionIds)->select('id'));
        }

        foreach ($words as $like) {
            $query->where(fn (Builder $q) => $q
                ->where('stream', 'like', $like)
                ->orWhereHas('yearGroup', fn (Builder $y) => $y->where('name', 'like', $like)));
        }

        return $query->orderBy('year_group_id')->orderBy('stream')->limit(self::PER_GROUP)->get()
            ->map(fn (SchoolClass $c) => [
                'id' => $c->id,
                'name' => $c->display_name,
                'detail' => $c->yearGroup->section->name,
                'href' => route('classes.show', $c, false),
            ])->all();
    }
}
