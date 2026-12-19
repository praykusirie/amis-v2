<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Services\CreateMissingSchemeDefaults;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\Term1Scope;

/**
 * [13c R6] The scheme links of the two Term 1 level terms, through the existing re-runnable ResolveTermScheme.
 * It refuses year groups that already hold marks without a link (named by year group, never guessed).
 * The link is locked later, by the first imported cell, as a first mark save would.
 */
class Term1LinksStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $scope = new Term1Scope;
        foreach ($scope->levelTerms as $level => $lt) {
            $r->count('links', 'LINKS_EXISTING_'.strtoupper($level), LevelTermScheme::where('level_term_id', $lt->id)->count());
        }
        if (! $c->apply) {
            $r->line('term1 links: would create the missing scheme defaults and the missing links of both Term 1 level terms (safe to re-run)');

            return;
        }
        $made = app(CreateMissingSchemeDefaults::class)->execute('legacy import');
        $r->count('links', 'DEFAULTS_CREATED', $made['created']);
        foreach ($scope->levelTerms as $level => $lt) {
            $result = app(ResolveTermScheme::class)->createForTerm($lt, 'legacy import');
            $r->count('links', 'LINKS_CREATED_'.strtoupper($level), $result['created']);
            foreach ($result['missing'] as $name) {
                $r->count('links', 'NO_DEFAULT_SCHEME', 1, 'yg:'.preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($name)));
            }
            foreach ($result['marked'] as $name) {
                $r->count('links', 'HAS_MARKS_NO_LINK', 1, 'yg:'.preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($name)));
            }
        }
    }
}
