<?php

namespace App\Modules\Legacy\Services;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Support\Text;

/** v1 and primary class names to v2 classes. "Year 8 C" and "Year 8C" are the same class. */
class ClassMapper
{
    /** Classes the import may create. [USER Q1] stream C under Year 8 and Year 9; never guessed for any other name. */
    private const CREATABLE = ['year8c' => ['Year 8', 'C'], 'year9c' => ['Year 9', 'C']];

    /** @var array<string, SchoolClass> */
    private array $byKey = [];

    public function __construct()
    {
        $this->reload();
    }

    public static function key(string $name): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', Text::clean($name)));
    }

    public function resolve(string $name): ?SchoolClass
    {
        return $this->byKey[self::key($name)] ?? null;
    }

    public function creatable(string $name): bool
    {
        return isset(self::CREATABLE[self::key($name)]);
    }

    public function create(string $name, User $actor): SchoolClass
    {
        [$yearGroupName, $stream] = self::CREATABLE[self::key($name)];
        $yg = YearGroup::where('name', $yearGroupName)->whereHas('section', fn ($q) => $q->where('code', 'lower_secondary'))->firstOrFail();
        $class = SchoolClass::firstOrCreate(['year_group_id' => $yg->id, 'stream' => $stream], ['is_active' => true]);
        AuditService::log($actor, 'class.created', 'class', $class->id, null, ['year_group' => $yearGroupName, 'stream' => $stream]);
        $this->reload();

        return $class;
    }

    /** [CreateMissingSchemeDefaults::DEFAULTS] the entry track a year group gets by default. */
    public static function expectedTrack(SchoolClass $class): ?string
    {
        $yg = $class->yearGroup;
        $section = $yg->section->code;

        return match (true) {
            $section === 'early_years' && $yg->name === 'Nursery' => 'Skill-3',
            $section === 'early_years' => 'Skill-4',
            $section === 'primary' => 'Numeric',
            default => null,
        };
    }

    private function reload(): void
    {
        $this->byKey = [];
        foreach (SchoolClass::with('yearGroup.section')->get() as $c) {
            $this->byKey[self::key($c->display_name)] = $c;
        }
    }
}
