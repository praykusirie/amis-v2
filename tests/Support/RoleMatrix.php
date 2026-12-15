<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Core\Models\Section;
use Database\Seeders\SectionSeeder;
use Illuminate\Support\Facades\DB;

/** Users and sections for the role-change matrix: one actor per leader role and one target per target kind. */
final class RoleMatrix
{
    public const ACTORS = ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'];

    public const KINDS = ['teacher_in', 'teacher_out', 'teacher_partial', 'teacher_sectionless', 'self', 'admin', 'super_admin', 'leader', 'parent_only'];

    public const ACTOR_SECTIONS = [
        'super_admin' => [], 'admin' => [],
        'head_of_primary' => ['early_years', 'primary'],
        'head_of_secondary' => ['lower_secondary', 'igcse', 'a_level'],
        'deputy_lower_secondary' => ['lower_secondary'],
        'deputy_upper_secondary' => ['igcse', 'a_level'],
    ];

    public const TARGET_SECTIONS = [
        'super_admin' => ['in' => ['primary'], 'out' => ['lower_secondary'], 'partial' => ['primary', 'lower_secondary']],
        'admin' => ['in' => ['primary'], 'out' => ['lower_secondary'], 'partial' => ['primary', 'lower_secondary']],
        'head_of_primary' => ['in' => ['primary'], 'out' => ['lower_secondary'], 'partial' => ['primary', 'lower_secondary']],
        'head_of_secondary' => ['in' => ['igcse'], 'out' => ['primary'], 'partial' => ['igcse', 'primary']],
        'deputy_lower_secondary' => ['in' => ['lower_secondary'], 'out' => ['igcse'], 'partial' => ['lower_secondary', 'igcse']],
        'deputy_upper_secondary' => ['in' => ['a_level'], 'out' => ['lower_secondary'], 'partial' => ['a_level', 'lower_secondary']],
    ];

    /**
     * Merged cells. For a head or deputy actor, a role outside limited_assignable_roles is refused by one rule
     * ("role is not assignable by a limited holder") on every target kind. teacher_in is the only kind where that rule alone decides,
     * so it stays, with leader, parent_only and self (the escalation case) as spot checks. On the other six kinds the refusal is decided again by the section,
     * self, admin/super_admin-target rules, and those are pinned by the three limited roles' own cells for the same actor.
     */
    public static function merged(string $actor, string $role, string $kind): bool
    {
        return in_array($actor, ['head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'], true)
            && ! in_array($role, ['homeroom_teacher', 'assistant_teacher', 'subject_teacher'], true)
            && ! in_array($kind, ['teacher_in', 'leader', 'parent_only', 'self'], true);
    }

    /** Runs $fn inside a savepoint that is always rolled back, even when $fn throws. */
    public static function atomic(callable $fn): mixed
    {
        DB::beginTransaction();
        try {
            return $fn();
        } finally {
            DB::rollBack();
        }
    }

    /** F7: the code lets super_admin and admin put a staff role on a parent-only account; the fixture (PROPOSED, Q8) says deny. */
    public static function knownDivergence(string $action, string $actor, string $role, string $kind): bool
    {
        return $kind === 'parent_only' && $action === 'assign' && in_array($actor, ['super_admin', 'admin'], true)
            && ! in_array($role, ['parent', 'exam_reviewer'], true) && ! ($actor === 'admin' && $role === 'super_admin');
    }

    /** A user holding only $role (admins get confirmed two-factor, as the middleware demands). */
    public static function plain(string $role, bool $twoFactor = false): User
    {
        $factory = $twoFactor || in_array($role, ['super_admin', 'admin'], true) ? User::factory()->withConfirmedTwoFactor() : User::factory();
        $user = $factory->create();
        $user->assignRole($role);

        return $user;
    }

    /** @return int[] */
    public static function sectionIds(array $codes): array
    {
        return Section::whereIn('code', $codes)->pluck('id')->all();
    }

    public static function actor(string $role): User
    {
        (new SectionSeeder)->run();
        $factory = in_array($role, ['super_admin', 'admin'], true) ? User::factory()->withConfirmedTwoFactor() : User::factory();
        $actor = $factory->create();
        $actor->assignRole($role);
        $actor->sections()->sync(self::sectionIds(self::ACTOR_SECTIONS[$role]));

        return $actor;
    }

    /** @return array<string, int> target user ids by kind (self is the actor) */
    public static function targets(string $actorRole, User $actor): array
    {
        $in = self::TARGET_SECTIONS[$actorRole];
        $make = function (string $role, array $codes): int {
            $u = User::factory()->create();
            $u->assignRole($role);
            $u->sections()->sync(self::sectionIds($codes));

            return $u->id;
        };

        return [
            'teacher_in' => $make('subject_teacher', $in['in']),
            'teacher_out' => $make('subject_teacher', $in['out']),
            'teacher_partial' => $make('subject_teacher', $in['partial']),
            'teacher_sectionless' => $make('subject_teacher', []),
            'self' => $actor->id,
            'admin' => $make('admin', $in['in']),
            'super_admin' => $make('super_admin', $in['in']),
            'leader' => $make('deputy_lower_secondary', $in['in']),
            'parent_only' => $make('parent', []),
        ];
    }
}
