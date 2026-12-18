<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use Illuminate\Support\Facades\Artisan;

/**
 * [13b B6] Makes the term links the current terms need by running the existing, re-runnable assessment:create-term-links.
 * A dry run only says it would run. For primary, the assessment period in the Config tab is shown as information when it is one of
 * a short list of known values; this step never sets it.
 */
class TermLinksStep
{
    private const PERIODS = ['mid', 'end', 'midterm', 'mid-term', 'endterm', 'end-term', 'mid term', 'end term'];

    public function run(ImportContext $c): void
    {
        $r = $c->report;
        if ($c->source === 'primary' && $c->sheet !== null) {
            foreach ($c->sheet->rows('Config') as $row) {
                $key = (string) ($row['Key'] ?? '');
                $value = mb_strtolower(trim((string) ($row['Value'] ?? '')));
                if (preg_match('/period/i', $key) === 1) {
                    $r->line('config period '.(in_array($value, self::PERIODS, true) ? "value {$value}" : 'value not one of the known values').' (information only, never set here)');
                }
            }
        }
        if (! $c->apply) {
            $r->line('term links: would run assessment:create-term-links (safe to re-run)');

            return;
        }
        if (Artisan::call('assessment:create-term-links') !== 0) {
            throw new LegacyRefused('TERM_LINKS_FAILED');
        }
        foreach (preg_split('/\R/', trim(Artisan::output())) ?: [] as $line) {
            if (preg_match('/^(\d+ default\(s\) created\.|[A-Za-z_ ]{1,30}: \d+ link\(s\) created\.)$/', $line) === 1) {
                $r->line('term links: '.$line);
            }
        }
    }
}
