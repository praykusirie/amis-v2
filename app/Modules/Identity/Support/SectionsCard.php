<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Services\RoleLadder;

/**
 * What the "Sections" card on a staff profile needs, decided on the server with the same rules AssignSectionAction enforces:
 * which sections the viewer may tick, which cannot be taken away (a manager only) and why, or the one-line note that says why
 * there is no card. The screen only shows these words; the Action still decides on every request.
 */
final class SectionsCard
{
    public const OUTSIDE_OWN = 'You can only give the sections you look after.';

    public const SECONDARY_ONLY = 'Heads and deputies of secondary cannot work in primary or early years.';

    public const PRIMARY_ONLY = 'A head of primary cannot work in secondary sections.';

    public const NOTE_OTHER_SECTIONS = 'Only an admin changes the sections of someone who also works in sections you do not look after.';

    /** @return array{sectionsCard: array<string, mixed>|null, sectionsNote: string|null} */
    public static function forViewer(User $actor, User $target): array
    {
        if ($actor->can('changeSections', $target)) {
            return ['sectionsCard' => self::card($actor, $target), 'sectionsNote' => null];
        }

        return ['sectionsCard' => null, 'sectionsNote' => self::note($actor, $target)];
    }

    /** @return array<string, mixed> */
    private static function card(User $actor, User $target): array
    {
        $admin = $actor->hasAnyRole(['super_admin', 'admin']);
        $sections = Section::query()->orderBy('id')->get(['id', 'name', 'code']);
        $own = $actor->sections()->pluck('sections.id')->map(fn ($id) => (int) $id)->all();
        $held = $target->sections()->pluck('sections.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $counts = SectionAssignments::counts($target);

        $disabled = [];
        $warnings = [];
        $locked = [];

        foreach ($sections as $section) {
            $id = (int) $section->id;

            if (! $admin && ! in_array($id, $own, true)) {
                $disabled[$id] = self::OUTSIDE_OWN;
            } elseif ($reason = self::restriction($target, $section)) {
                $disabled[$id] = $reason;
            }

            if (in_array($id, $held, true)) {
                $text = SectionAssignments::blockedText($target->name, $section->name, $counts[$id] ?? 0);

                if ($text !== null) {
                    $admin ? $warnings[$id] = $text : $locked[$id] = $text;
                }
            }
        }

        return [
            'sections' => $sections->map(fn (Section $s) => ['id' => (int) $s->id, 'name' => $s->name])->values()->all(),
            'held' => $held,
            'disabled' => (object) $disabled,
            'locked' => (object) $locked,
            'warnings' => (object) $warnings,
            'canEmpty' => $admin,
            'version' => app(EffectivePermissionService::class)->sectionsVersion($target),
        ];
    }

    private static function restriction(User $target, Section $section): ?string
    {
        if ($target->hasAnyRole(['head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary']) && in_array($section->code, ['early_years', 'primary'], true)) {
            return self::SECONDARY_ONLY;
        }

        if ($target->hasRole('head_of_primary') && in_array($section->code, ['lower_secondary', 'igcse', 'a_level'], true)) {
            return self::PRIMARY_ONLY;
        }

        return null;
    }

    /** Why a manager who would otherwise manage this person gets no card. Null for everyone else. */
    private static function note(User $actor, User $target): ?string
    {
        if ($actor->id === $target->id || $actor->hasAnyRole(['super_admin', 'admin']) || ! $actor->can('staff.sections.assign_below')) {
            return null;
        }

        $ladder = app(RoleLadder::class);

        if ($target->hasAnyRole(['super_admin', 'admin']) || $ladder->rankOfUser($actor) <= $ladder->rankOfUser($target)) {
            return null;
        }

        // A person with no section never opens for a manager at all (the limited profile needs shared sections), so there is nothing to explain.
        return $target->sections()->exists() ? self::NOTE_OTHER_SECTIONS : null;
    }
}
