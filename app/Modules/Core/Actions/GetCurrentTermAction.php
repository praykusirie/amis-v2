<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use InvalidArgumentException;

class GetCurrentTermAction
{
    /** @var array<string, list<string>> */
    private const LEVEL_SECTIONS = [
        'primary' => ['early_years', 'primary'],
        'secondary' => ['lower_secondary', 'igcse', 'a_level'],
    ];

    /**
     * Returns the current LevelTerm for the given level.
     *
     * When $level is null the user's section membership determines the level
     * unambiguously; throws when the user belongs to both levels or neither.
     */
    public function execute(?string $level, User $actor): LevelTerm
    {
        $resolvedLevel = $this->resolveLevel($level, $actor);

        $pointer = CurrentLevelTerm::with(['levelTerm.term.academicYear'])
            ->where('level', $resolvedLevel)
            ->first();

        if (! $pointer) {
            throw new InvalidArgumentException("No current term is set for the {$resolvedLevel} level.");
        }

        return $pointer->levelTerm;
    }

    private function resolveLevel(?string $level, User $actor): string
    {
        if ($level !== null) {
            if (! array_key_exists($level, self::LEVEL_SECTIONS)) {
                throw new InvalidArgumentException("Invalid level '{$level}'. Must be 'primary' or 'secondary'.");
            }

            return $level;
        }

        $userSections = $actor->sections()->pluck('sections.code')->all();

        $matchedLevels = [];

        foreach (self::LEVEL_SECTIONS as $lvl => $codes) {
            foreach ($codes as $code) {
                if (in_array($code, $userSections, true)) {
                    $matchedLevels[] = $lvl;
                    break;
                }
            }
        }

        $matchedLevels = array_unique($matchedLevels);

        if (count($matchedLevels) > 1) {
            throw new InvalidArgumentException(
                'User belongs to both primary and secondary sections. Specify a level explicitly.'
            );
        }

        if (count($matchedLevels) === 0) {
            throw new InvalidArgumentException(
                'Could not determine level from user sections. Specify a level explicitly.'
            );
        }

        return $matchedLevels[0];
    }
}
