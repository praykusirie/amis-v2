<?php

namespace Database\Seeders;

use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\GradeScale;
use Illuminate\Database\Seeder;

/**
 * FAKE rules for tests and local development only: one obviously fake sentence per band of every grade scale.
 * Not part of DatabaseSeeder; the school's real wording is entered by an administrator or imported later.
 * Create-if-missing, so a rerun never overwrites a rule someone edited.
 */
class FakeCommentRulesSeeder extends Seeder
{
    public const TEXT = '[FAKE] {name} achieved {grade} in {subject}.';

    public function run(): void
    {
        foreach (GradeScale::with('bands')->get() as $scale) {
            foreach ($scale->bands as $band) {
                CommentRule::firstOrCreate(
                    ['grade_scale_id' => $scale->id, 'grade_label' => $band->label],
                    ['template_text' => self::TEXT, 'is_active' => true],
                );
            }
        }
    }
}
