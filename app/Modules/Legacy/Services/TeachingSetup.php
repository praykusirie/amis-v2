<?php

namespace App\Modules\Legacy\Services;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Legacy\Support\Text;
use Illuminate\Support\Facades\DB;

/** Lookups every 13b step needs, loaded once: the current year, classes with their section, subjects by section and name, staff-type users. */
final class TeachingSetup
{
    public AcademicYear $year;

    /** @var array<int, array{section_id: int, section: string, year_group_id: int}> v2 class id => section */
    public array $classes = [];

    /** @var array<string, array{id: int, subject_type: ?string, is_optional: bool, category: ?string}> "sectionId|key" => subject */
    private array $subjects = [];

    /** @var array<int, true> */
    private array $staff = [];

    /** @var array<string, int> section code => id */
    public array $sectionIds = [];

    public function __construct()
    {
        $this->year = StudentWriter::currentYear();
        foreach (DB::table('classes')->join('year_groups', 'year_groups.id', '=', 'classes.year_group_id')->join('sections', 'sections.id', '=', 'year_groups.section_id')
            ->get(['classes.id', 'sections.id as section_id', 'sections.code', 'year_groups.id as year_group_id']) as $c) {
            $this->classes[(int) $c->id] = ['section_id' => (int) $c->section_id, 'section' => (string) $c->code, 'year_group_id' => (int) $c->year_group_id];
            $this->sectionIds[(string) $c->code] = (int) $c->section_id;
        }
        $this->reloadSubjects();
        $this->staff = array_fill_keys(DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', User::class)->where('roles.name', '!=', 'parent')->distinct()->pluck('model_has_roles.model_id')->map(fn ($i) => (int) $i)->all(), true);
    }

    public function reloadSubjects(): void
    {
        $this->subjects = [];
        foreach (DB::table('subjects')->get(['id', 'section_id', 'name', 'subject_type', 'is_optional', 'category']) as $s) {
            $this->subjects[$s->section_id.'|'.self::key($s->name)] = ['id' => (int) $s->id, 'subject_type' => $s->subject_type, 'is_optional' => (bool) $s->is_optional, 'category' => $s->category];
        }
    }

    /** Names match trimmed and case-insensitive. */
    public static function key(string $name): string
    {
        return mb_strtolower(Text::clean($name));
    }

    /** A short token of letters, digits and hyphens for review keys. */
    public static function slug(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', mb_strtolower(Text::clean($name))), '-');
    }

    /** @return array{id: int, subject_type: ?string, is_optional: bool, category: ?string}|null */
    public function subject(int $sectionId, string $name): ?array
    {
        return $this->subjects[$sectionId.'|'.self::key($name)] ?? null;
    }

    public function isStaff(int $userId): bool
    {
        return isset($this->staff[$userId]);
    }

    public function sectionOf(int $classId): ?string
    {
        return $this->classes[$classId]['section'] ?? null;
    }
}
