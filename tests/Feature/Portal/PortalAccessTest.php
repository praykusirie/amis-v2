<?php

namespace Tests\Feature\Portal;

use App\Models\User;
use App\Modules\Assessment\Support\ReleaseHold;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportTemplate;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 7a-2: the parent portal shows a guardian ONLY their own children; every other id is a 404, and no page carries marks, comments or contact data. */
class PortalAccessTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const ROUTES = ['portal.child', 'portal.child.reports', 'portal.child.results', 'portal.child.photo'];

    /** Keys no portal page prop may ever contain. */
    private const FORBIDDEN = ['marks', 'mark_value', 'comment', 'comments', 'payload', 'phone', 'phone_e164', 'email', 'date_of_birth', 'dob', 'address', 'admission_number', 'notes'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
        $this->seed(ReportingSeeder::class);
    }

    /** @param  list<Student>  $children */
    private function parentOf(array $children, string $role = 'parent'): User
    {
        $user = $this->makeUser($role);
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        foreach ($children as $child) {
            DB::table('guardian_student')->insert(['guardian_id' => $guardian->id, 'student_id' => $child->id]);
        }

        return $user;
    }

    private function child(string $year = 'Year 10'): Student
    {
        return $this->enrolStudent($this->classOf($year));
    }

    private function card(Student $s, string $state = 'published'): ReportCard
    {
        $card = ReportCard::factory()->{$state}()->create([
            'template_id' => ReportTemplate::where('key', 'secondary')->value('id'), 'student_id' => $s->id, 'level_term_id' => $this->term->id, 'version' => 1,
            'payload' => ['comment' => ['text' => 'Canary Zuberi Mwangi']],
        ]);
        $card->update(['pdf_path' => "report-cards/{$card->uuid}.pdf"]);
        Storage::disk('private')->put($card->pdf_path, '%PDF-1.4 fake');

        return $card->fresh();
    }

    private function ids(array $props, string $key): array
    {
        return array_column($props[$key], 'id');
    }

    public function test_a_parent_sees_only_their_own_children_on_every_page(): void
    {
        [$mine, $other] = [$this->child(), $this->child()];
        $parent = $this->parentOf([$mine]);
        $this->parentOf([$other]);

        $page = $this->actingAs($parent)->get(route('portal.home'))->assertOk()->viewData('page')['props'];
        $this->assertSame([$mine->id], $this->ids($page, 'children'));

        foreach (self::ROUTES as $name) {
            $this->actingAs($parent)->get(route($name, $other->id))->assertNotFound();
        }
        foreach (['abc', '0', '-1', '99999999', '1.5'] as $bad) {
            $this->actingAs($parent)->get("/portal/children/{$bad}")->assertNotFound();
        }
        $this->actingAs($parent)->get(route('portal.child', $mine->id))->assertOk();
    }

    public function test_a_bad_child_id_never_falls_back_to_the_first_child(): void
    {
        $mine = $this->child();
        $parent = $this->parentOf([$mine]);

        $this->actingAs($parent)->get('/portal/children/'.($mine->id + 1000))->assertNotFound();
        $this->actingAs($parent)->get('/portal/children/'.($mine->id + 1000).'/report-cards')->assertNotFound();
    }

    public function test_a_removed_link_and_a_left_pupil_are_404(): void
    {
        [$a, $b] = [$this->child(), $this->child()];
        $parent = $this->parentOf([$a, $b]);
        $this->actingAs($parent)->get(route('portal.child', $a->id))->assertOk();

        DB::table('guardian_student')->where('student_id', $a->id)->delete();
        $b->update(['status' => 'left', 'left_at' => now()]);

        $this->actingAs($parent)->get(route('portal.child', $a->id))->assertNotFound();
        $this->actingAs($parent)->get(route('portal.child', $b->id))->assertNotFound();
        $this->assertSame([], $this->actingAs($parent)->get(route('portal.home'))->viewData('page')['props']['children']);
    }

    public function test_two_children_in_two_sections_are_both_listed_with_their_own_class_and_section(): void
    {
        [$igcse, $lower] = [$this->child('Year 10'), $this->child('Year 7')];
        $parent = $this->parentOf([$igcse, $lower]);

        $children = collect($this->actingAs($parent)->get(route('portal.home'))->viewData('page')['props']['children'])->keyBy('id');

        $this->assertCount(2, $children);
        $this->assertNotSame($children[$igcse->id]['section'], $children[$lower->id]['section']);
        $this->assertNotNull($children[$igcse->id]['class']);
    }

    public function test_published_cards_show_and_a_held_card_is_neither_listed_nor_flagged(): void
    {
        [$free, $held] = [$this->child(), $this->child()];
        $parent = $this->parentOf([$free, $held]);
        $this->card($free);
        $this->card($held);
        $this->card($this->child(), 'draft');
        $heldId = $held->id;
        $this->app->bind(ReleaseHold::class, fn () => new class($heldId) extends ReleaseHold
        {
            public function __construct(private int $heldId) {}

            public function heldStudentIds(int $levelTermId, array $studentIds): array
            {
                return array_values(array_intersect([$this->heldId], $studentIds));
            }
        });

        $home = $this->actingAs($parent)->get(route('portal.home'))->viewData('page')['props'];
        $page = $this->actingAs($parent)->get(route('portal.child.reports', $held->id))->assertOk()->viewData('page');
        $this->assertSame([], $page['props']['cards'], 'the held card is simply not listed');
        $keys = $this->allKeys([$home['children'], $page['props']['cards'], $page['props']['child']]);
        $this->assertSame([], array_values(array_intersect(['held', 'hold', 'on_hold', 'fee', 'fees', 'balance'], $keys)), 'the page must not hint at a hold');
        $this->assertSame(0, collect($home['children'])->firstWhere('id', $held->id)['cards']);
        $this->assertCount(1, $this->actingAs($parent)->get(route('portal.child.reports', $free->id))->viewData('page')['props']['cards']);
    }

    public function test_no_page_prop_carries_marks_comments_or_contact_data(): void
    {
        $mine = $this->child();
        $parent = $this->parentOf([$mine]);
        $this->card($mine);

        foreach (['portal.home' => [], 'portal.child' => [$mine->id], 'portal.child.reports' => [$mine->id], 'portal.child.results' => [$mine->id]] as $name => $args) {
            $props = $this->actingAs($parent)->get(route($name, $args))->assertOk()->viewData('page')['props'];
            $own = array_intersect_key($props, array_flip(['child', 'children', 'cards', 'terms', 'switcher']));
            $keys = $this->allKeys($own);
            $this->assertSame([], array_values(array_intersect(self::FORBIDDEN, $keys)), "{$name} props");
            $this->assertStringNotContainsString('Canary', json_encode($own), $name);
        }
    }

    /** @return list<string> */
    private function allKeys(array $data): array
    {
        $keys = [];
        $walk = function (array $a) use (&$keys, &$walk): void {
            foreach ($a as $k => $v) {
                if (is_string($k)) {
                    $keys[] = strtolower($k);
                }
                if (is_array($v)) {
                    $walk($v);
                }
            }
        };
        $walk($data);

        return $keys;
    }

    public function test_the_photo_is_served_to_the_guardian_only_with_private_headers(): void
    {
        [$mine, $other] = [$this->child(), $this->child()];
        $parent = $this->parentOf([$mine]);
        foreach ([$mine, $other] as $s) {
            $s->update(['photo_path' => "photos/{$s->id}.jpg"]);
            Storage::disk('private')->put("photos/{$s->id}.jpg", 'jpegbytes');
        }

        $res = $this->actingAs($parent)->get(route('portal.child.photo', $mine->id))->assertOk();
        $this->assertTrue($res->headers->hasCacheControlDirective('private') && $res->headers->hasCacheControlDirective('no-store'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->actingAs($parent)->get(route('portal.child.photo', $other->id))->assertNotFound();
        $mine->update(['photo_path' => null]);
        $this->actingAs($parent)->get(route('portal.child.photo', $mine->id))->assertNotFound();
    }

    public function test_every_portal_response_is_private_and_never_stored(): void
    {
        $mine = $this->child();
        $mine->update(['photo_path' => 'photos/x.jpg']);
        Storage::disk('private')->put('photos/x.jpg', 'jpegbytes');
        $parent = $this->parentOf([$mine]);

        foreach (['portal.home' => [], 'portal.child' => [$mine->id], 'portal.child.reports' => [$mine->id], 'portal.child.results' => [$mine->id], 'portal.child.photo' => [$mine->id]] as $name => $args) {
            $this->actingAs($parent)->get(route($name, $args))->assertOk()->assertHeader('Cache-Control', 'no-store, private'); // Symfony orders the directives alphabetically
        }
    }

    public function test_a_staff_member_who_is_also_a_guardian_sees_only_their_linked_children_and_keeps_the_staff_layout(): void
    {
        [$mine, $other] = [$this->child(), $this->child()];
        $teacher = $this->parentOf([$mine], 'subject_teacher');

        $this->assertFalse($teacher->isPortalOnly());
        $this->actingAs($teacher)->get(route('portal.child', $mine->id))->assertOk();
        $this->actingAs($teacher)->get(route('portal.child', $other->id))->assertNotFound();
        $this->actingAs($teacher)->get(route('dashboard'))->assertOk();
    }

    public function test_staff_who_are_not_guardians_cannot_open_a_child_portal_page_even_a_super_admin(): void
    {
        $mine = $this->child();
        $this->parentOf([$mine]);

        foreach (['super_admin', 'admin', 'head_of_secondary'] as $role) {
            $this->actingAs($this->makeUser($role))->get(route('portal.child', $mine->id))->assertNotFound();
            $this->actingAs($this->makeUser($role))->get(route('portal.child.photo', $mine->id))->assertNotFound();
        }
    }

    public function test_a_parent_only_account_lands_on_the_portal_and_staff_pages_stay_refused(): void
    {
        $parent = $this->parentOf([$this->child()]);

        foreach (['/', '/dashboard', route('dashboard')] as $url) {
            $this->actingAs($parent)->get($url)->assertRedirect(route('portal.home'));
        }
        $this->actingAs($parent)->get(route('students.index'))->assertForbidden();
        $this->actingAs($parent)->get(route('portal.home'))->assertOk();
    }

    public function test_the_family_overview_costs_the_same_queries_for_one_child_or_five(): void
    {
        $one = $this->parentOf([$this->child()]);
        $many = $this->parentOf(array_map(fn () => $this->child(), range(1, 5)));
        $count = function (User $u): int {
            $this->actingAs($u)->get(route('portal.home'));
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($u)->get(route('portal.home'))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->assertSame($count($one), $count($many));
    }

    public function test_no_portal_controller_reads_snapshots_cards_or_attendance_directly(): void
    {
        $files = array_map(fn (\SplFileInfo $f) => $f->getPathname(), array_filter(iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app/Modules/Portal'), \FilesystemIterator::SKIP_DOTS))), fn (\SplFileInfo $f) => $f->getExtension() === 'php'));
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $code = file_get_contents($file);
            foreach (['result_snapshots', 'report_cards', 'daily_attendance', 'ResultSnapshot::', 'ReportCard::', 'DailyAttendance::'] as $needle) {
                $this->assertStringNotContainsString($needle, $code, basename($file)." must read {$needle} only through its service");
            }
        }
    }
}
