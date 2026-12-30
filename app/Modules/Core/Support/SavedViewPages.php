<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;

/**
 * The lists that can keep saved views, and which filter keys each one may store.
 * Anything outside this list is dropped, so a saved view can never carry more than a list's own filters.
 */
final class SavedViewPages
{
    public const MAX_PER_PAGE = 10;

    /** @var array<string, list<string>> */
    private const FILTER_KEYS = [
        'students' => ['search', 'section_id', 'class_id', 'status', 'sort', 'dir'],
        'staff' => ['search', 'role', 'active', 'section_id', 'sort', 'dir'],
        'classes' => ['q', 'section_id', 'status'],
    ];

    /** @return list<string> */
    public static function pages(): array
    {
        return array_keys(self::FILTER_KEYS);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, string>
     */
    public static function clean(string $page, array $filters): array
    {
        $allowed = self::FILTER_KEYS[$page] ?? [];

        return collect($filters)
            ->only($allowed)
            ->filter(fn ($value) => is_string($value) && trim($value) !== '' && mb_strlen($value) <= 100)
            ->map(fn (string $value) => trim($value))
            ->all();
    }

    /** May this person use saved views on this list? Same door as the list itself. */
    public static function mayUse(User $user, string $page): bool
    {
        return match ($page) {
            'students' => $user->can('viewAny', Student::class),
            'staff' => $user->can('viewAny', User::class) || $user->can('viewLimitedAny', User::class),
            'classes' => $user->can('viewAny', SchoolClass::class),
            default => false,
        };
    }
}
