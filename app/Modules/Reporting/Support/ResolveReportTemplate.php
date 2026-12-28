<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Reporting\Models\ReportTemplate;

/** Which of the five layouts a pupil's card uses: by section, and for Early Years and primary by year group. */
class ResolveReportTemplate
{
    public static function for(string $sectionCode, string $yearGroupName): ReportTemplate
    {
        foreach (ReportTemplate::where('is_active', true)->orderBy('id')->get() as $template) {
            $c = $template->config;
            if (in_array($sectionCode, $c['section_codes'] ?? [], true) && (($c['year_groups'] ?? null) === null || in_array($yearGroupName, $c['year_groups'], true))) {
                return $template;
            }
        }

        throw new CardException('no_template');
    }
}
