<?php

namespace Tests\Feature\Portal;

use App\Models\User;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Homework\Support\HomeworkTargets;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Portal\Support\PortalHomework;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\HomeworkWorld;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 7b: the portal homework tab and file download. Own children only, withdrawn posts gone, nothing about the author or the stored file reaches the page. */
class PortalHomeworkTest extends TestCase
{
    use HomeworkWorld;
    use MarksWorld;
    use RefreshDatabase;

    private const TEACHER = 'Canary Teacher Name';

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
    }

    /** @param  list<Student>  $children */
    private function parentOf(array $children): User
    {
        $user = $this->makeUser('parent');
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        foreach ($children as $child) {
            DB::table('guardian_student')->insert(['guardian_id' => $guardian->id, 'student_id' => $child->id]);
        }

        return $user;
    }

    private function teacher(): User
    {
        $teacher = $this->makeUser('subject_teacher');
        $teacher->update(['name' => self::TEACHER]);

        return $teacher;
    }

    public function test_a_parent_sees_the_posts_for_their_childs_class_ordered_by_due_date_with_worksheets_last(): void
    {
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics', 'igcse');
        $child = $this->enrolStudent($class);
        $teacher = $this->teacher();
        $this->postFor($class, $physics, $teacher, ['title' => 'Later', 'due_date' => '2099-03-01']);
        $this->postFor($class, $physics, $teacher, ['title' => 'Sheet', 'kind' => 'worksheet', 'due_date' => null]);
        $this->postFor($class, $physics, $teacher, ['title' => 'Sooner', 'due_date' => '2099-02-01']);

        $page = $this->actingAs($this->parentOf([$child]))->get(route('portal.child.homework', $child->id))->assertOk()->viewData('page');

        $this->assertSame('portal/homework', $page['component']);
        $this->assertSame(['Sooner', 'Later', 'Sheet'], array_column($page['props']['posts'], 'title'));
        $this->assertSame('Physics', $page['props']['posts'][0]['subject']);
    }

    public function test_another_familys_child_a_removed_link_a_left_pupil_and_bad_ids_are_404_for_the_tab_and_the_file(): void
    {
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics', 'igcse');
        [$mine, $other, $gone] = [$this->enrolStudent($class), $this->enrolStudent($class), $this->enrolStudent($class, 'left')];
        $gone->update(['status' => 'left']);
        $post = $this->postFor($class, $physics, $this->teacher());
        $file = $this->attach($post);
        $parent = $this->parentOf([$mine, $gone]);
        $path = fn (int|string $id) => "/portal/children/{$id}/homework";

        foreach ([$other->id, $gone->id, 999999, 'abc', '0', '-1', '1.5'] as $id) {
            $this->actingAs($parent)->get($path($id))->assertNotFound();
            $this->actingAs($parent)->get($path($id)."/{$post->uuid}/files/{$file->uuid}")->assertNotFound();
        }
        DB::table('guardian_student')->where('student_id', $mine->id)->delete();
        $this->actingAs($parent)->get($path($mine->id))->assertNotFound();
        $this->actingAs($parent)->get($path($mine->id)."/{$post->uuid}/files/{$file->uuid}")->assertNotFound();
    }

    public function test_posts_for_another_class_and_a_withdrawn_post_do_not_show(): void
    {
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics', 'igcse');
        $child = $this->enrolStudent($class);
        $teacher = $this->teacher();
        $this->postFor($class, $physics, $teacher, ['title' => 'Mine']);
        $this->postFor($this->classOf('Year 11'), $physics, $teacher, ['title' => 'Other class']);
        $this->postFor($class, $physics, $teacher, ['title' => 'Gone', 'status' => 'withdrawn', 'withdrawn_by' => $teacher->id, 'withdrawn_at' => now(), 'withdraw_reason' => 'Posted in the wrong class']);

        $posts = $this->actingAs($this->parentOf([$child]))->get(route('portal.child.homework', $child->id))->viewData('page')['props']['posts'];

        $this->assertSame(['Mine'], array_column($posts, 'title'));
    }

    public function test_an_optional_subject_reaches_only_enrolled_pupils(): void
    {
        $class = $this->classOf('Year 10');
        $french = $this->makeSubject('French', 'igcse', optional: true);
        [$in, $out] = [$this->enrolStudent($class), $this->enrolStudent($class)];
        StudentSubject::create(['student_id' => $in->id, 'subject_id' => $french->id, 'class_id' => $class->id, 'academic_year_id' => $this->year->id]);
        $this->postFor($class, $french, $this->teacher(), ['title' => 'Bonjour']);

        $enrolled = $this->actingAs($this->parentOf([$in]))->get(route('portal.child.homework', $in->id))->viewData('page')['props']['posts'];
        $not = $this->actingAs($this->parentOf([$out]))->get(route('portal.child.homework', $out->id))->assertOk()->viewData('page')['props']['posts'];

        $this->assertSame(['Bonjour'], array_column($enrolled, 'title'));
        $this->assertSame([], $not);
    }

    public function test_a_child_with_no_posts_gets_an_empty_list_for_the_empty_state(): void
    {
        $child = $this->enrolStudent($this->classOf('Year 10'));

        $this->actingAs($this->parentOf([$child]))->get(route('portal.child.homework', $child->id))->assertOk()->viewData('page')['props']['posts'] === [] ? $this->addToAssertionCount(1) : $this->fail('posts should be empty');
    }

    public function test_due_states_are_overdue_before_today_and_soon_within_two_days(): void
    {
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics', 'igcse');
        $child = $this->enrolStudent($class);
        $teacher = $this->teacher();
        $today = Carbon::now(PortalHomework::TZ);
        foreach ([['Past', $today->copy()->subDay()], ['Today', $today->copy()], ['Soon', $today->copy()->addDays(2)], ['Far', $today->copy()->addDays(3)]] as [$title, $due]) {
            $this->postFor($class, $physics, $teacher, ['title' => $title, 'due_date' => $due->toDateString()]);
        }

        $posts = $this->actingAs($this->parentOf([$child]))->get(route('portal.child.homework', $child->id))->viewData('page')['props']['posts'];

        $this->assertSame(['Past' => 'overdue', 'Today' => 'soon', 'Soon' => 'soon', 'Far' => 'open'], array_column($posts, 'state', 'title'));
    }

    public function test_no_author_path_hash_mime_or_reason_reaches_the_props_or_the_html_and_a_detached_file_is_not_listed(): void
    {
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics', 'igcse');
        $child = $this->enrolStudent($class);
        $post = $this->postFor($class, $physics, $this->teacher(), ['withdraw_reason' => 'Canary reason text']);
        $file = $this->attach($post);
        $gone = $this->attach($post);
        $gone->update(['detached_at' => now()]);

        $response = $this->actingAs($this->parentOf([$child]))->get(route('portal.child.homework', $child->id))->assertOk();
        $props = $response->viewData('page')['props']['posts'];

        $this->assertSame([$file->uuid], array_column($props[0]['files'], 'uuid'));
        $this->assertEqualsCanonicalizing(['uuid', 'kind', 'title', 'instructions', 'subject', 'due_date', 'state', 'updated_on', 'files'], array_keys($props[0]));
        $this->assertEqualsCanonicalizing(['uuid', 'name', 'ext', 'size'], array_keys($props[0]['files'][0]));
        foreach ([self::TEACHER, 'Canary reason text', $file->stored_path, $file->sha256, 'application/pdf', 'posted_by', 'stored_path'] as $needle) {
            $response->assertDontSee($needle, false);
        }
    }

    public function test_a_file_downloads_with_safe_headers_and_an_audit_row_of_ids_only(): void
    {
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics', 'igcse');
        $child = $this->enrolStudent($class);
        $post = $this->postFor($class, $physics, $this->teacher());
        $file = $this->attach($post, "%PDF-1.4\n%%EOF\n");
        $parent = $this->parentOf([$child]);

        $response = $this->actingAs($parent)->get(route('portal.child.homework.file', [$child->id, $post->uuid, $file->uuid]))->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $cache = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cache);
        $this->assertStringContainsString('private', $cache);
        $row = DB::table('audit_events')->where('action', 'homework.portal_downloaded')->first();
        $this->assertNotNull($row);
        $this->assertSame($parent->id, (int) $row->actor_id);
        $this->assertSame($file->id, (int) $row->entity_id);
        $this->assertSame(['child_id' => $child->id, 'post_id' => $post->id], json_decode($row->after_json, true));
        $this->assertStringNotContainsString($file->display_name, (string) $row->after_json);
    }

    public function test_a_mismatched_pair_a_detached_file_a_withdrawn_post_and_a_post_for_another_class_are_404_for_the_file(): void
    {
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics', 'igcse');
        $child = $this->enrolStudent($class);
        $teacher = $this->teacher();
        $post = $this->postFor($class, $physics, $teacher);
        $file = $this->attach($post);
        $otherPost = $this->postFor($class, $physics, $teacher);
        $otherFile = $this->attach($otherPost);
        $detached = $this->attach($post);
        $detached->update(['detached_at' => now()]);
        $withdrawn = $this->postFor($class, $physics, $teacher, ['status' => 'withdrawn']);
        $withdrawnFile = $this->attach($withdrawn);
        $foreign = $this->postFor($this->classOf('Year 11'), $physics, $teacher);
        $foreignFile = $this->attach($foreign);
        $parent = $this->parentOf([$child]);
        $url = fn ($p, $f) => route('portal.child.homework.file', [$child->id, $p->uuid, $f->uuid]);

        $this->actingAs($parent)->get($url($post, $file))->assertOk();
        foreach ([[$post, $otherFile], [$otherPost, $file], [$post, $detached], [$withdrawn, $withdrawnFile], [$foreign, $foreignFile]] as [$p, $f]) {
            $this->actingAs($parent)->get($url($p, $f))->assertNotFound();
        }
        $this->actingAs($parent)->get("/portal/children/{$child->id}/homework/not-a-uuid/files/{$file->uuid}")->assertNotFound();
        $this->assertSame(1, DB::table('audit_events')->where('action', 'homework.portal_downloaded')->count());
    }

    public function test_the_download_is_throttled_to_thirty_a_minute(): void
    {
        $class = $this->classOf('Year 10');
        $child = $this->enrolStudent($class);
        $post = $this->postFor($class, $this->makeSubject('Physics', 'igcse'), $this->teacher());
        $file = $this->attach($post);
        $parent = $this->parentOf([$child]);
        $url = route('portal.child.homework.file', [$child->id, $post->uuid, $file->uuid]);

        foreach (range(1, 30) as $i) {
            $this->actingAs($parent)->get($url)->assertOk();
        }

        $this->actingAs($parent)->get($url)->assertStatus(429);
    }

    public function test_the_portal_reader_and_the_staff_target_rule_agree(): void
    {
        $class = $this->classOf('Year 10');
        $french = $this->makeSubject('French', 'igcse', optional: true);
        [$in, $out] = [$this->enrolStudent($class), $this->enrolStudent($class)];
        StudentSubject::create(['student_id' => $in->id, 'subject_id' => $french->id, 'class_id' => $class->id, 'academic_year_id' => $this->year->id]);
        $post = $this->postFor($class, $french, $this->teacher());

        foreach ([$in, $out] as $child) {
            $seen = array_column(app(PortalHomework::class)->forChild($child->id), 'uuid');
            $this->assertSame(HomeworkTargets::reaches($post, $child->id), in_array($post->uuid, $seen, true));
        }
    }

    public function test_the_overview_shows_open_items_and_the_next_due_date_from_real_counts(): void
    {
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics', 'igcse');
        $child = $this->enrolStudent($class);
        $teacher = $this->teacher();
        $parent = $this->parentOf([$child]);
        $summary = fn () => $this->actingAs($parent)->get(route('portal.child', $child->id))->assertOk()->viewData('page')['props']['homework'];

        $this->assertSame(['open' => 0, 'next_due' => null], $summary());

        $this->postFor($class, $physics, $teacher, ['due_date' => '2099-05-02']);
        $this->postFor($class, $physics, $teacher, ['due_date' => '2099-04-01']);
        $this->postFor($class, $physics, $teacher, ['due_date' => '2001-01-01']);

        $this->assertSame(['open' => 2, 'next_due' => '2099-04-01'], $summary());
    }

    public function test_the_query_count_does_not_grow_with_the_posts_files_or_children(): void
    {
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics', 'igcse');
        $child = $this->enrolStudent($class);
        $teacher = $this->teacher();
        $parent = $this->parentOf([$child]);
        $this->attach($this->postFor($class, $physics, $teacher));
        $count = function () use ($child, $parent): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($parent)->get(route('portal.child.homework', $child->id))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $this->actingAs($parent)->get(route('portal.child.homework', $child->id));
        $few = $count();

        foreach (range(1, 6) as $i) {
            $this->attach($this->postFor($class, $physics, $teacher));
        }
        $this->parentOf([$this->enrolStudent($class)]);

        $this->assertSame($few, $count());
    }

    public function test_a_staff_member_who_is_also_a_guardian_reads_only_their_linked_childs_homework_and_keeps_the_staff_layout(): void
    {
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics', 'igcse');
        [$mine, $other] = [$this->enrolStudent($class), $this->enrolStudent($class)];
        $post = $this->postFor($class, $physics, $this->teacher(), ['title' => 'Shared']);
        $file = $this->attach($post);
        $staff = $this->makeUser('subject_teacher');
        $guardian = Guardian::factory()->create(['user_id' => $staff->id]);
        DB::table('guardian_student')->insert(['guardian_id' => $guardian->id, 'student_id' => $mine->id]);

        $this->actingAs($staff)->get(route('portal.child.homework', $mine->id))->assertOk();
        $this->actingAs($staff)->get(route('portal.child.homework.file', [$mine->id, $post->uuid, $file->uuid]))->assertOk();
        $this->actingAs($staff)->get(route('portal.child.homework', $other->id))->assertNotFound();
        $this->actingAs($staff)->get(route('portal.child.homework.file', [$other->id, $post->uuid, $file->uuid]))->assertNotFound();
        $this->actingAs($staff)->get(route('dashboard'))->assertOk();
    }

    public function test_a_parent_only_account_is_refused_on_every_staff_homework_route(): void
    {
        $class = $this->classOf('Year 10');
        $child = $this->enrolStudent($class);
        $post = $this->postFor($class, $this->makeSubject('Physics', 'igcse'), $this->teacher());
        $file = $this->attach($post);
        $parent = $this->parentOf([$child]);

        $this->actingAs($parent)->get(route('homework.index'))->assertForbidden();
        $this->actingAs($parent)->get(route('homework.create'))->assertForbidden();
        $this->actingAs($parent)->get(route('homework.show', $post))->assertForbidden();
        $this->actingAs($parent)->get(route('homework.edit', $post))->assertForbidden();
        $this->actingAs($parent)->get(route('homework.attachments.download', [$post, $file->uuid]))->assertForbidden();
    }

    public function test_the_portal_reads_homework_only_through_the_reader(): void
    {
        $offenders = [];
        foreach (glob(app_path('Modules/Portal/Http/Controllers/*.php')) ?: [] as $path) {
            if (preg_match('/HomeworkPost|HomeworkAttachment|homework_posts|homework_attachments|HomeworkTargets/', (string) file_get_contents($path))) {
                $offenders[] = basename($path);
            }
        }

        $this->assertSame([], $offenders);
    }
}
