<?php

namespace App\Console\Commands;

use App\Modules\Legacy\Steps\SectionsStep;
use App\Modules\Legacy\Steps\Term1AliasStep;
use App\Modules\Legacy\Steps\Term1FreezeStep;
use App\Modules\Legacy\Steps\Term1LinksStep;
use App\Modules\Legacy\Steps\Term1OptionalStep;
use App\Modules\Legacy\Steps\Term1ParityStep;
use App\Modules\Legacy\Steps\Term1StateStep;
use App\Modules\Legacy\Steps\TermLinksStep;
use App\Modules\Legacy\Steps\V1AssignmentsStep;
use App\Modules\Legacy\Steps\V1CommentRulesStep;
use App\Modules\Legacy\Steps\V1GuardiansStep;
use App\Modules\Legacy\Steps\V1HomeroomStep;
use App\Modules\Legacy\Steps\V1OptionalStep;
use App\Modules\Legacy\Steps\V1StaffStep;
use App\Modules\Legacy\Steps\V1StructureStep;
use App\Modules\Legacy\Steps\V1StudentsStep;
use App\Modules\Legacy\Steps\V1SubjectsStep;
use App\Modules\Legacy\Steps\V1Term1MarksStep;
use App\Modules\Legacy\Steps\V1TermsStep;

class LegacyImportV1Command extends LegacyImportCommand
{
    protected $signature = 'legacy:import-v1
        {--step= : structure,terms,staff,students,guardians,subjects,assignments,homeroom,optional,sections,termlinks,term1-links,term1-alias,term1-optional,term1-marks,term1-parity,term1-freeze,term1-state,comment-rules (comma list, run in this order)}
        {--actor= : email of the active super_admin in the target}
        {--confirm-target= : the exact target database name}
        {--apply : write (default is a dry run)}
        {--review-dir= : folder outside the repo for review and summary files}
        {--sign-off= : the signed review file (staff step)}
        {--activate : staff step: let accounts that were active in the source be active (default: all imported accounts start inactive)}
        {--chunk=200 : rows per transaction}';

    protected $description = 'Import v1 structure, people and students from the read-only legacy connection (dry run by default)';

    protected function source(): string
    {
        return 'v1';
    }

    protected function steps(): array
    {
        return ['structure' => V1StructureStep::class, 'terms' => V1TermsStep::class, 'staff' => V1StaffStep::class,
            'students' => V1StudentsStep::class, 'guardians' => V1GuardiansStep::class,
            'subjects' => V1SubjectsStep::class, 'assignments' => V1AssignmentsStep::class, 'homeroom' => V1HomeroomStep::class, 'sections' => SectionsStep::class, 'termlinks' => TermLinksStep::class, 'optional' => V1OptionalStep::class,
            'term1-links' => Term1LinksStep::class, 'term1-alias' => Term1AliasStep::class, 'term1-optional' => Term1OptionalStep::class, 'term1-marks' => V1Term1MarksStep::class,
            'term1-parity' => Term1ParityStep::class, 'term1-freeze' => Term1FreezeStep::class, 'term1-state' => Term1StateStep::class, 'comment-rules' => V1CommentRulesStep::class];
    }
}
