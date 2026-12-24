<?php

namespace Tests\Feature\Reporting;

use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Setting;
use App\Modules\Reporting\Actions\StoreReportAssetAction;
use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportTemplate;
use App\Modules\Reporting\Support\ReportSettings;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 4b1: the five layouts, the report settings, and the image uploads (R6, R9, R11, R16, R18). */
class ReportBrandingTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    /** A real 1x1 PNG and JPEG, so the tests need no GD. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private const JPEG = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->seed(ReportingSeeder::class);
        Storage::fake('private');
    }

    private function png(string $name = 'a.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG));
    }

    private function upload($user, string $kind, UploadedFile $file)
    {
        return $this->actingAs($user)->post('/reports/branding/assets', ['kind' => $kind, 'file' => $file]);
    }

    public function test_the_seeder_makes_the_five_layouts_and_only_secondary_prints_attendance(): void
    {
        $templates = ReportTemplate::orderBy('id')->get()->keyBy('key');
        $this->assertSame(['ey_skill3', 'ey_skill4', 'primary_y1_2', 'primary_y3_6', 'secondary'], $templates->keys()->all());
        $this->assertSame(ReportTemplate::KEYS, $templates->keys()->all());
        foreach ($templates as $key => $t) {
            $this->assertSame($key === 'secondary', $t->printsAttendance(), $key);
            $this->assertFalse($t->config['prints_overall_average'], $key);
        }
        $this->assertSame(['Mathematics', 'English', 'Science', 'French', 'Computing', 'Global Perspectives', 'Swahili'], $templates['primary_y1_2']->config['subject_order']);
        $this->assertSame(['Art', 'PE'], $templates['primary_y1_2']->config['cpa_subjects']);
        $this->assertSame(['Music', 'Art', 'PE'], $templates['primary_y3_6']->config['cpa_subjects']);
        $this->assertSame(20, $templates['ey_skill3']->config['skills']);
        $this->assertSame(23, $templates['ey_skill4']->config['skills']);
        $this->assertSame(['lower_secondary', 'igcse', 'a_level'], $templates['secondary']->config['section_codes']);
    }

    public function test_settings_are_seeded_once_and_a_rerun_keeps_a_changed_value(): void
    {
        $this->assertSame('Ms. Priya', ReportSettings::get('reports.primary_head_name'));
        $this->assertSame('Mr. Swaibu', ReportSettings::get('reports.secondary_head_name'));
        $this->assertSame('Truth Above All', ReportSettings::get('reports.school_motto'));

        Setting::where('key', 'reports.primary_head_name')->update(['value' => 'Mrs. New']);
        $this->seed(ReportingSeeder::class);
        $this->assertSame('Mrs. New', ReportSettings::get('reports.primary_head_name'));
        $this->assertSame(1, Setting::where('key', 'reports.primary_head_name')->count());
    }

    public function test_a_changed_layout_config_raises_the_version_and_an_unchanged_one_does_not(): void
    {
        $this->seed(ReportingSeeder::class);
        $this->assertSame(1, ReportTemplate::where('key', 'secondary')->value('version'));

        $row = ReportTemplate::where('key', 'secondary')->first();
        $row->update(['config' => [...$row->config, 'min_font_px' => 7]]);
        $this->seed(ReportingSeeder::class);
        $this->assertSame(2, ReportTemplate::where('key', 'secondary')->value('version'));
        $this->assertSame(9, ReportTemplate::where('key', 'secondary')->first()->config['min_font_px']);
    }

    public function test_the_page_and_the_settings_follow_the_permissions(): void
    {
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $teacher = $this->makeUser('homeroom_teacher', 'primary');
        $subject = $this->makeUser('subject_teacher', 'igcse');

        $this->actingAs($head)->get('/reports/branding')->assertOk()->assertInertia(fn ($p) => $p->where('can_manage', true)->has('slots.logo')->has('templates', 5));
        $this->actingAs($teacher)->get('/reports/branding')->assertOk()->assertInertia(fn ($p) => $p->where('can_manage', false)->where('settings', null)->where('slots', []));
        $this->actingAs($subject)->get('/reports/branding')->assertForbidden();

        $body = ['settings' => ['reports_school_name' => 'S', 'reports_primary_head_name' => 'Ms. A', 'reports_secondary_head_name' => 'Mr. B', 'reports_school_motto' => 'M']];
        $this->actingAs($teacher)->put('/reports/branding/settings', $body)->assertForbidden();
        $this->actingAs($head)->put('/reports/branding/settings', $body)->assertRedirect();
        $this->assertSame('Mr. B', ReportSettings::get('reports.secondary_head_name'));
        $this->actingAs($head)->put('/reports/branding/settings', ['settings' => ['reports_school_name' => '']])->assertSessionHasErrors('settings.reports_school_name');
    }

    public function test_settings_audit_names_keys_and_never_values(): void
    {
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $this->actingAs($head)->put('/reports/branding/settings', ['settings' => [
            'reports_school_name' => 'Arusha Meru International School', 'reports_primary_head_name' => 'Ms. Secretname',
            'reports_secondary_head_name' => 'Mr. Swaibu', 'reports_school_motto' => 'Truth Above All',
        ]])->assertRedirect();

        $log = AuditEvent::where('action', 'report_settings.saved')->firstOrFail();
        $this->assertSame(['reports.primary_head_name'], $log->after_json['keys']);
        $this->assertStringNotContainsString('Secretname', json_encode($log->toArray()));
    }

    public function test_a_head_stores_a_png_privately_under_a_generated_name_with_its_sha256(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');
        $this->upload($head, 'stamp', $this->png('Signature of Ms Real.png'))->assertRedirect()->assertSessionHasNoErrors();

        $asset = ReportAsset::where('slot', 'stamp')->firstOrFail();
        $this->assertSame(hash('sha256', base64_decode(self::PNG)), $asset->sha256);
        $this->assertMatchesRegularExpression('#^report-assets/[0-9a-f-]{36}\.png$#', $asset->path);
        Storage::disk('private')->assertExists($asset->path);
        $this->assertSame([1, 1, 'image/png'], [$asset->width, $asset->height, $asset->mime]);
        $this->assertStringNotContainsString('Real', json_encode(AuditEvent::where('action', 'report_asset.saved')->firstOrFail()->toArray()));
    }

    public function test_replacing_an_image_keeps_one_row_and_removes_the_old_file(): void
    {
        $head = $this->makeUser('admin');
        $this->upload($head, 'logo', $this->png());
        $first = ReportAsset::where('slot', 'logo')->firstOrFail();
        $this->upload($head, 'logo', UploadedFile::fake()->createWithContent('b.jpg', base64_decode(self::JPEG)));

        $this->assertSame(1, ReportAsset::where('slot', 'logo')->count());
        $second = ReportAsset::where('slot', 'logo')->firstOrFail();
        $this->assertNotSame($first->sha256, $second->sha256);
        $this->assertSame('image/jpeg', $second->mime);
        Storage::disk('private')->assertMissing($first->path);
        Storage::disk('private')->assertExists($second->path);
    }

    public function test_svg_and_fake_images_are_refused_whatever_their_name(): void
    {
        $head = $this->makeUser('admin');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>';
        foreach (['x.svg', 'x.png', 'x.jpg'] as $name) {
            $this->upload($head, 'logo', UploadedFile::fake()->createWithContent($name, $svg))->assertSessionHasErrors('file');
        }
        $this->upload($head, 'logo', UploadedFile::fake()->createWithContent('x.png', '<?php echo 1;'))->assertSessionHasErrors('file');
        $this->upload($head, 'logo', UploadedFile::fake()->createWithContent('x.gif', base64_decode('R0lGODlhAQABAAAAACw=')))->assertSessionHasErrors('file');
        $this->assertSame(0, ReportAsset::count());
    }

    public function test_the_action_itself_refuses_svg_and_a_gif_even_if_the_request_layer_is_bypassed(): void
    {
        $head = $this->makeUser('admin');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>';
        foreach ([UploadedFile::fake()->createWithContent('x.png', $svg), UploadedFile::fake()->createWithContent('x.png', base64_decode('R0lGODlhAQABAAAAACw='))] as $file) {
            try {
                app(StoreReportAssetAction::class)->execute($head, 'logo', $file);
                $this->fail('A non PNG or JPEG file was accepted.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('file', $e->errors());
            }
        }
        $this->assertSame(0, ReportAsset::count());
    }

    public function test_an_image_over_1_mb_is_refused(): void
    {
        $head = $this->makeUser('admin');
        $big = UploadedFile::fake()->createWithContent('big.png', base64_decode(self::PNG).str_repeat('0', 1048577));
        $this->upload($head, 'logo', $big)->assertSessionHasErrors('file');
        $this->assertSame(0, ReportAsset::count());
    }

    public function test_branding_kinds_need_the_manage_permission_but_a_signature_is_the_users_own(): void
    {
        $teacher = $this->makeUser('homeroom_teacher', 'primary');
        $this->upload($teacher, 'logo', $this->png())->assertForbidden();
        $this->upload($teacher, 'primary_head_signature', $this->png())->assertForbidden();
        $this->upload($teacher, 'signature', $this->png())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($teacher->id, ReportAsset::where('slot', 'signature:'.$teacher->id)->firstOrFail()->owner_user_id);

        $subject = $this->makeUser('subject_teacher', 'igcse');
        $this->upload($subject, 'signature', $this->png())->assertForbidden();
        $this->upload($subject, 'nonsense', $this->png())->assertForbidden();
    }

    public function test_an_image_is_served_only_to_those_allowed_to_see_it(): void
    {
        $teacher = $this->makeUser('homeroom_teacher', 'primary');
        $other = $this->makeUser('homeroom_teacher', 'primary');
        $head = $this->makeUser('head_of_primary', 'primary');
        $subject = $this->makeUser('subject_teacher', 'igcse');
        $this->upload($teacher, 'signature', $this->png());
        $this->upload($head, 'stamp', $this->png());
        $sig = ReportAsset::where('kind', 'signature')->firstOrFail();
        $stamp = ReportAsset::where('kind', 'stamp')->firstOrFail();

        $this->actingAs($teacher)->get("/reports/branding/assets/{$sig->id}")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($head)->get("/reports/branding/assets/{$sig->id}")->assertOk();
        $this->actingAs($other)->get("/reports/branding/assets/{$sig->id}")->assertForbidden();
        $this->actingAs($other)->get("/reports/branding/assets/{$stamp->id}")->assertOk();
        $this->actingAs($subject)->get("/reports/branding/assets/{$stamp->id}")->assertForbidden();
        auth()->logout();
        $this->get("/reports/branding/assets/{$stamp->id}")->assertRedirect();
    }

    public function test_deleting_removes_the_row_and_file_and_only_for_those_allowed(): void
    {
        $teacher = $this->makeUser('homeroom_teacher', 'primary');
        $head = $this->makeUser('head_of_primary', 'primary');
        $this->upload($teacher, 'signature', $this->png());
        $this->upload($head, 'stamp', $this->png());
        $sig = ReportAsset::where('kind', 'signature')->firstOrFail();
        $stamp = ReportAsset::where('kind', 'stamp')->firstOrFail();

        $this->actingAs($teacher)->delete("/reports/branding/assets/{$stamp->id}")->assertForbidden();
        $this->actingAs($head)->delete("/reports/branding/assets/{$sig->id}")->assertForbidden();
        $this->actingAs($teacher)->delete("/reports/branding/assets/{$sig->id}")->assertRedirect();
        $this->actingAs($head)->delete("/reports/branding/assets/{$stamp->id}")->assertRedirect();
        $this->assertSame(0, ReportAsset::count());
        Storage::disk('private')->assertMissing($stamp->path);
    }
}
