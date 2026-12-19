<?php

namespace App\Console\Commands;

use App\Modules\Legacy\Steps\PrimaryAssignmentsStep;
use App\Modules\Legacy\Steps\PrimaryGuardiansStep;
use App\Modules\Legacy\Steps\PrimaryHomeroomStep;
use App\Modules\Legacy\Steps\PrimaryStaffStep;
use App\Modules\Legacy\Steps\PrimaryStructureStep;
use App\Modules\Legacy\Steps\PrimaryStudentsStep;
use App\Modules\Legacy\Steps\PrimarySubjectsStep;
use App\Modules\Legacy\Steps\PrimaryTerm1MarksStep;
use App\Modules\Legacy\Steps\PrimaryTerm1RatingsStep;
use App\Modules\Legacy\Steps\PrimaryTerm1TransfersStep;
use App\Modules\Legacy\Steps\SectionsStep;
use App\Modules\Legacy\Steps\Term1FreezeStep;
use App\Modules\Legacy\Steps\Term1LinksStep;
use App\Modules\Legacy\Steps\Term1ParityStep;
use App\Modules\Legacy\Steps\Term1StateStep;
use App\Modules\Legacy\Steps\TermLinksStep;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\XlsxTabs;

class LegacyImportPrimaryCommand extends LegacyImportCommand
{
    protected $signature = 'legacy:import-primary
        {--file= : path to the primary workbook (.xlsx)}
        {--step= : structure,staff,students,guardians,subjects,assignments,homeroom,sections,termlinks,term1-links,term1-transfers,term1-marks,term1-ratings,term1-parity,term1-freeze,term1-state (comma list, run in this order)}
        {--actor= : email of the active super_admin in the target}
        {--confirm-target= : the exact target database name}
        {--apply : write (default is a dry run)}
        {--review-dir= : folder outside the repo for review and summary files}
        {--sign-off= : the signed review file (staff step)}
        {--activate : staff step: let accounts that were active in the source be active (default: all imported accounts start inactive)}
        {--chunk=200 : rows per transaction}';

    protected $description = 'Import the primary workbook (Apps Script backend) into v2 (dry run by default)';

    protected function source(): string
    {
        return 'primary';
    }

    protected function steps(): array
    {
        return ['structure' => PrimaryStructureStep::class, 'staff' => PrimaryStaffStep::class,
            'students' => PrimaryStudentsStep::class, 'guardians' => PrimaryGuardiansStep::class,
            'subjects' => PrimarySubjectsStep::class, 'assignments' => PrimaryAssignmentsStep::class, 'homeroom' => PrimaryHomeroomStep::class, 'sections' => SectionsStep::class, 'termlinks' => TermLinksStep::class,
            'term1-links' => Term1LinksStep::class, 'term1-transfers' => PrimaryTerm1TransfersStep::class, 'term1-marks' => PrimaryTerm1MarksStep::class,
            'term1-ratings' => PrimaryTerm1RatingsStep::class, 'term1-parity' => Term1ParityStep::class, 'term1-freeze' => Term1FreezeStep::class, 'term1-state' => Term1StateStep::class];
    }

    protected function sheet(): ?XlsxTabs
    {
        $path = (string) $this->option('file');
        if ($path === '') {
            throw new LegacyRefused('FILE_MISSING');
        }

        return new XlsxTabs($path);
    }
}
