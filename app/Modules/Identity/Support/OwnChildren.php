<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use Illuminate\Support\Facades\DB;

/**
 * The ONE answer to "which children are mine": the pupils linked to a guardian record that belongs to this user (guardian_student joined to
 * guardians.user_id), still active. Never the role name, never "the first child". Memoised on the request, so a page asks once.
 */
final class OwnChildren
{
    /** @param  array<int, array{id: int, name: string, class: ?string, section: ?string, has_photo: bool}>  $children  keyed by pupil id */
    private function __construct(private readonly array $children) {}

    public static function forUser(User $user): self
    {
        $request = request();
        $key = 'own_children.'.$user->id;
        if ($request->attributes->has($key)) {
            return $request->attributes->get($key);
        }

        $rows = DB::table('guardian_student as gs')
            ->join('guardians as g', 'g.id', '=', 'gs.guardian_id')
            ->join('students as s', 's.id', '=', 'gs.student_id')
            ->leftJoin('student_enrollments as e', fn ($j) => $j->on('e.student_id', '=', 's.id')->where('e.status', 'active'))
            ->where('g.user_id', $user->id)->where('s.status', 'active')
            ->distinct()->orderBy('s.first_name')->orderBy('s.last_name')->orderBy('s.id')
            ->get(['s.id', 's.first_name', 's.last_name', 's.photo_path', 'e.class_id']);

        $classes = SchoolClass::with('yearGroup.section')->whereIn('id', $rows->pluck('class_id')->filter()->unique()->all())->get()->keyBy('id');
        $children = [];
        foreach ($rows as $r) {
            $class = $classes[$r->class_id] ?? null;
            $children[(int) $r->id] ??= [
                'id' => (int) $r->id, 'name' => trim("{$r->first_name} {$r->last_name}"),
                'class' => $class?->display_name, 'section' => $class?->yearGroup?->section?->name,
                'has_photo' => $r->photo_path !== null && $r->photo_path !== '',
            ];
        }

        $own = new self($children);
        $request->attributes->set($key, $own);

        return $own;
    }

    public function has(int $studentId): bool
    {
        return isset($this->children[$studentId]);
    }

    /** @return array{id: int, name: string, class: ?string, section: ?string, has_photo: bool}|null */
    public function find(int|string $studentId): ?array
    {
        return is_numeric($studentId) ? ($this->children[(int) $studentId] ?? null) : null;
    }

    /** @return list<array{id: int, name: string, class: ?string, section: ?string, has_photo: bool}> */
    public function all(): array
    {
        return array_values($this->children);
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_keys($this->children);
    }
}
