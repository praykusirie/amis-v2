<?php

namespace Tests\Feature\Assessment;

use App\Modules\Assessment\Actions\StoreSchemeVersionAction;
use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Assessment\Models\SchemeSubjectYearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class SchemeVersionCopyTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
    }

    public function test_a_new_cpa_version_carries_the_criteria_and_offered_year_groups_forward(): void
    {
        $scheme = $this->schemeNamed('Primary CPA');
        $old = $scheme->versions()->orderByDesc('version')->firstOrFail();

        $new = app(StoreSchemeVersionAction::class)->execute($scheme, ['rating_scale_id' => $old->rating_scale_id], $this->makeUser('admin'));

        $this->assertSame($old->version + 1, $new->version);
        $names = fn ($id) => SchemeCpaCriterion::where('scheme_version_id', $id)->orderBy('subject_id')->orderBy('sort')->get(['subject_id', 'name', 'description', 'sort'])->map->only(['subject_id', 'name', 'description', 'sort'])->all();
        $this->assertCount(9, $names($new->id));
        $this->assertSame($names($old->id), $names($new->id));
        $pairs = fn ($id) => SchemeSubjectYearGroup::where('scheme_version_id', $id)->get()->map(fn ($r) => "{$r->subject_id}:{$r->year_group_id}")->sort()->values()->all();
        $this->assertSame($pairs($old->id), $pairs($new->id));
        $this->assertCount(16, $pairs($new->id));
        // The old version is untouched.
        $this->assertCount(9, $names($old->id));
    }

    public function test_the_copy_is_not_made_for_numeric_schemes(): void
    {
        $scheme = $this->schemeNamed('Primary Numeric');
        $old = $scheme->versions()->orderByDesc('version')->firstOrFail();

        $new = app(StoreSchemeVersionAction::class)->execute($scheme, [
            'grade_scale_id' => $old->grade_scale_id, 'missing_policy' => 'skip',
            'components' => [['key' => 'monthly', 'label' => 'Monthly', 'opens_window' => 'monthly']], 'report_subject_ids' => [],
        ], $this->makeUser('admin'));

        $this->assertSame(0, SchemeCpaCriterion::where('scheme_version_id', $new->id)->count());
    }
}
