<?php

namespace Tests\Feature\Reporting;

use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Reporting\Support\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeReport;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

class ReportEngineTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        app(ReportRegistry::class)->register(new FakeReport);
        $section = Section::where('code', 'igcse')->value('id');
        foreach (range(1, 60) as $i) {
            Subject::create(['section_id' => $section, 'name' => sprintf('Zed %03d', $i), 'code' => "Z{$i}", 'subject_type' => $i % 2 ? 'Academic' : 'Other', 'is_optional' => false, 'is_active' => true]);
        }
    }

    private function fake(string $query = '', ?string $role = 'admin')
    {
        return $this->actingAs($this->makeUser($role))->get('/reports/results/fake-subjects'.$query);
    }

    public function test_a_definition_and_one_registry_line_give_a_group_card_a_page_and_an_export(): void
    {
        $admin = $this->makeUser('admin');
        $card = collect($this->props($this->actingAs($admin)->get('/reports/results'))['reports'])->firstWhere('key', 'fake-subjects');
        $this->assertSame('Fake subjects', $card['title']);

        $page = $this->actingAs($admin)->get('/reports/results/fake-subjects?search=Zed')->assertOk();
        $this->assertSame(60, $this->props($page)['rows']['total']);

        $csv = $this->actingAs($admin)->post('/reports/results/fake-subjects/exports', ['format' => 'csv'])->assertOk()->streamedContent();
        $this->assertStringContainsString('Zed 001', $csv);
    }

    public function test_unknown_filters_sorts_and_columns_are_dropped_on_a_view_and_refused_on_an_export(): void
    {
        $page = $this->fake('?bogus=1&sort=code&cols=name,nope&kind=Martian')->assertOk();
        $props = $this->props($page);

        $this->assertSame('name', $props['sort']['key']);
        $this->assertSame(['name'], collect($props['columns'])->where('visible', true)->pluck('key')->all());
        $this->assertArrayNotHasKey('kind', (array) $props['explicit']);

        $admin = $this->makeUser('admin');
        foreach (['bogus' => '1', 'sort' => 'code', 'cols' => 'nope', 'kind' => 'Martian'] as $key => $value) {
            $this->actingAs($admin)->postJson('/reports/results/fake-subjects/exports', ['format' => 'csv', $key => $value])->assertStatus(422);
        }
    }

    public function test_paging_is_done_in_the_database_and_clamped_to_100(): void
    {
        $admin = $this->makeUser('admin');
        DB::enableQueryLog();
        $page = $this->actingAs($admin)->get('/reports/results/fake-subjects?search=Zed&per=25&page=2')->assertOk();
        $selects = collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => str_contains($q, 'from `subjects`') && str_contains($q, 'limit'));
        DB::disableQueryLog();

        $this->assertTrue($selects->isNotEmpty());
        $this->assertCount(25, $this->props($page)['rows']['data']);
        $this->assertSame('Zed 026', $this->props($page)['rows']['data'][0]['name']);

        $this->assertSame(100, $this->props($this->actingAs($admin)->get('/reports/results/fake-subjects?search=Zed&per=5000'))['per']);
        $this->assertSame(25, $this->props($this->actingAs($admin)->get('/reports/results/fake-subjects?per=7'))['per']);
    }

    public function test_sorting_uses_only_whitelisted_columns_in_both_directions(): void
    {
        $desc = $this->props($this->fake('?search=Zed&sort=name&dir=desc'));
        $this->assertSame('Zed 060', $desc['rows']['data'][0]['name']);

        $dropped = $this->props($this->fake('?sort=code'));
        $this->assertSame('name', $dropped['sort']['key']);
    }

    public function test_the_url_state_is_echoed_for_chips_and_page_links(): void
    {
        $props = $this->props($this->fake('?kind=Academic&search=Zed&cols=name&sort=name&dir=desc&per=50'));

        $this->assertSame(['kind' => 'Academic', 'search' => 'Zed'], (array) $props['explicit']);
        $query = (array) $props['query'];
        $this->assertSame(['Academic', 'Zed', 'name', 'name', 'desc'], [$query['kind'] ?? null, $query['search'] ?? null, $query['cols'] ?? null, $query['sort'] ?? null, $query['dir'] ?? null]);
        $this->assertStringContainsString('search=Zed', (string) $props['rows']['next_page_url'].json_encode($props['rows']['links']));
        $this->assertSame(30, $props['rows']['total']);
    }

    public function test_a_sensitive_column_is_refused_without_its_permission_and_offered_with_it(): void
    {
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $page = $this->actingAs($head)->get('/reports/results/fake-subjects?cols=name,secret')->assertOk();
        $this->assertNotContains('secret', array_column($this->props($page)['columns'], 'key'));
        $this->assertSame(['name'], collect($this->props($page)['columns'])->where('visible', true)->pluck('key')->all());

        $this->actingAs($head)->postJson('/reports/results/fake-subjects/exports', ['format' => 'csv', 'cols' => 'name,secret'])->assertStatus(403);

        $admin = $this->makeUser('admin');
        $this->assertContains('secret', array_column($this->props($this->actingAs($admin)->get('/reports/results/fake-subjects'))['columns'], 'key'));
        $csv = $this->actingAs($admin)->post('/reports/results/fake-subjects/exports', ['format' => 'csv', 'cols' => 'name,secret'])->assertOk()->streamedContent();
        $this->assertStringContainsString('secret-', $csv);
    }
}
