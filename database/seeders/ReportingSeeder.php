<?php

namespace Database\Seeders;

use App\Modules\Core\Models\Setting;
use App\Modules\Reporting\Models\ReportTemplate;
use App\Modules\Reporting\Support\ReportSettings;
use Illuminate\Database\Seeder;

/**
 * The five card layouts and the initial report settings.
 * Settings are created only when missing, so a head's change survives a re-run.
 * Template config is code, not an admin choice: a changed config is written back and the version rises, which makes older cards stale.
 */
class ReportingSeeder extends Seeder
{
    private const PRIMARY_SUBJECTS = ['Mathematics', 'English', 'Science', 'French', 'Computing', 'Global Perspectives', 'Swahili'];

    /** @return array<string, array{name: string, view: string, config: array<string, mixed>}> */
    public static function templates(): array
    {
        $base = ['prints_attendance' => false, 'prints_overall_average' => false, 'signatory' => 'primary_head'];

        return [
            'ey_skill3' => ['name' => 'Early Years Skill-3 (Nursery)', 'view' => 'reports.cards.ey_skill3', 'config' => $base + [
                'section_codes' => ['early_years'], 'year_groups' => ['Nursery'], 'rating' => 'skill3', 'skills' => 20, 'skill_groups' => 5,
                'header' => ['name', 'term', 'academic_year', 'class'], 'comment_label' => "Teacher's Overall Remarks",
            ]],
            'ey_skill4' => ['name' => 'Early Years Skill-4 (Junior and Senior)', 'view' => 'reports.cards.ey_skill4', 'config' => $base + [
                'section_codes' => ['early_years'], 'year_groups' => ['Junior', 'Senior'], 'rating' => 'skill4', 'skills' => 23, 'skill_groups' => null,
                'scale_box' => [['Exceeding Expectations', '85-100'], ['Meeting Expectations', '70-84'], ['Developing', '50-69'], ['Emerging', 'below 50']],
                'header' => ['name', 'term', 'academic_year', 'class'], 'comment_label' => "Teacher's Overall Remarks",
            ]],
            'primary_y1_2' => ['name' => 'Primary Year 1-2', 'view' => 'reports.cards.primary_y1_2', 'config' => $base + [
                'section_codes' => ['primary'], 'year_groups' => ['Year 1', 'Year 2'], 'subject_order' => self::PRIMARY_SUBJECTS,
                'columns' => ['Monthly', 'Mid-Term', 'End-Term', 'Average'], 'cpa_subjects' => ['Art', 'PE'],
                'header' => ['name', 'dob', 'gender', 'year', 'register_teacher', 'term', 'academic_year'], 'comment_label' => 'Overall progress',
            ]],
            'primary_y3_6' => ['name' => 'Primary Year 3-6', 'view' => 'reports.cards.primary_y3_6', 'config' => $base + [
                'section_codes' => ['primary'], 'year_groups' => ['Year 3', 'Year 4', 'Year 5', 'Year 6'], 'subject_order' => self::PRIMARY_SUBJECTS,
                'columns' => ['Monthly', 'Mid-Term', 'End-Term', 'Average'], 'cpa_subjects' => ['Music', 'Art', 'PE'],
                'header' => ['name', 'dob', 'gender', 'year', 'register_teacher', 'term', 'academic_year'], 'comment_label' => 'Overall progress',
            ]],
            'secondary' => ['name' => 'Secondary (Lower Secondary, IGCSE, A-Level)', 'view' => 'reports.cards.secondary', 'config' => [
                'section_codes' => ['lower_secondary', 'igcse', 'a_level'], 'year_groups' => null,
                'prints_attendance' => true, 'prints_overall_average' => false, 'signatory' => 'secondary_head',
                'header' => ['name', 'year', 'gender', 'days_of_school', 'days_absent', 'homeroom_teacher', 'term', 'academic_year'],
                'part_labels' => ['classwork' => 'Class Work', 'midterm' => 'MidTerm', 'endterm' => 'EndTerm'], 'comment_label' => 'Overall progress Comment',
                'footer' => '{section} Progress Report', 'min_font_px' => 9,
            ]],
        ];
    }

    public function run(): void
    {
        foreach (self::templates() as $key => $t) {
            $row = ReportTemplate::where('key', $key)->first();
            if ($row === null) {
                ReportTemplate::create(['key' => $key, 'name' => $t['name'], 'view' => $t['view'], 'config' => $t['config'], 'version' => 1, 'is_active' => true]);
            } elseif ($row->config != $t['config'] || $row->view !== $t['view'] || $row->name !== $t['name']) {
                $row->update(['name' => $t['name'], 'view' => $t['view'], 'config' => $t['config'], 'version' => $row->version + 1]);
            }
        }

        foreach (ReportSettings::KEYS as $key => [$label, $initial]) {
            Setting::firstOrCreate(['key' => $key], ['value' => $initial]);
        }
    }
}
