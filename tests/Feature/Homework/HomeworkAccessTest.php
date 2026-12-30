<?php

namespace Tests\Feature\Homework;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Homework\Models\HomeworkPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\HomeworkWorld;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 8b: who may post, see, edit, withdraw and download, asked as each role for other classes, subjects, sections, bands and files by uuid. */
class HomeworkAccessTest extends TestCase
{
    use HomeworkWorld;
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $y10;

    private SchoolClass $y8;

    private SchoolClass $y3;

    private Subject $physics;

    private Subject $maths;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
        [$this->y10, $this->y8, $this->y3] = [$this->classOf('Year 10'), $this->classOf('Year 8'), $this->classOf('Year 3')];
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->maths = $this->makeSubject('Mathematics', 'igcse');
        $this->teacher = $this->makeUser('subject_teacher');
        $this->assignTeacher($this->teacher, $this->y10, $this->physics);
    }

    private function body(SchoolClass $c, Subject $s): array
    {
        return ['class_id' => $c->id, 'subject_id' => $s->id, 'kind' => 'worksheet', 'title' => 'T'];
    }

    public function test_a_teacher_posts_only_for_their_own_pair(): void
    {
        $this->actingAs($this->teacher)->post(route('homework.store'), $this->body($this->y10, $this->physics))->assertSessionHasNoErrors();
        foreach ([[$this->y10, $this->maths], [$this->y8, $this->physics], [$this->y3, $this->physics]] as [$c, $s]) {
            $this->actingAs($this->teacher)->post(route('homework.store'), $this->body($c, $s))->assertForbidden();
        }
        $this->assertSame(1, HomeworkPost::count());
    }

    public function test_assistants_parents_and_deputies_never_post(): void
    {
        $assistant = $this->makeUser('assistant_teacher');
        $this->assignTeacher($assistant, $this->y3, $eng = $this->makeSubject('English', 'primary'));
        $deputy = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        foreach ([[$assistant, $this->y3, $eng], [$this->makeUser('parent'), $this->y10, $this->physics], [$deputy, $this->y8, $this->makeSubject('Science', 'lower_secondary')]] as [$u, $c, $s]) {
            $this->actingAs($u)->post(route('homework.store'), $this->body($c, $s))->assertForbidden();
            $this->actingAs($u)->get(route('homework.create'))->assertForbidden();
        }
        $this->assertSame(0, HomeworkPost::count());
        $this->actingAs($assistant)->get(route('homework.index'))->assertForbidden();
    }

    public function test_a_homeroom_teacher_posts_only_for_subjects_assigned_to_them(): void
    {
        $h = $this->makeUser('homeroom_teacher');
        $this->assignTeacher($h, $this->y8, $eng = $this->makeSubject('English', 'lower_secondary'));

        $this->actingAs($h)->post(route('homework.store'), $this->body($this->y8, $this->makeSubject('Science', 'lower_secondary')))->assertForbidden();
        $this->actingAs($h)->post(route('homework.store'), $this->body($this->y8, $eng))->assertSessionHasNoErrors();
    }

    public function test_a_head_posts_in_their_level_only(): void
    {
        $hs = $this->makeUser('head_of_secondary', 'igcse');
        $this->actingAs($hs)->post(route('homework.store'), $this->body($this->y10, $this->maths))->assertSessionHasNoErrors();
        $this->actingAs($hs)->post(route('homework.store'), $this->body($this->y3, $this->makeSubject('English', 'primary')))->assertForbidden();
    }

    public function test_a_subject_from_another_section_is_refused_for_the_class(): void
    {
        $head = $this->makeUser('admin');
        $this->actingAs($head)->post(route('homework.store'), $this->body($this->y10, $this->makeSubject('English', 'primary')))->assertSessionHasErrors('form');
        $this->assertSame(0, HomeworkPost::count());
    }

    public function test_only_the_author_edits_a_colleague_on_the_same_pair_can_only_view(): void
    {
        $post = $this->postFor($this->y10, $this->physics, $this->teacher);
        $peer = $this->makeUser('subject_teacher');
        $this->assignTeacher($peer, $this->y10, $this->physics);
        $stranger = $this->makeUser('subject_teacher');
        $this->assignTeacher($stranger, $this->y10, $this->maths);

        $this->actingAs($peer)->get(route('homework.show', $post))->assertOk();
        $this->actingAs($peer)->get(route('homework.edit', $post))->assertForbidden();
        $this->actingAs($peer)->post(route('homework.update', $post), ['_method' => 'PUT', 'version' => 1, 'kind' => 'worksheet', 'title' => 'Hijack'])->assertForbidden();
        $this->actingAs($stranger)->get(route('homework.show', $post))->assertForbidden();
        $this->assertNotSame('Hijack', $post->fresh()->title);
    }

    public function test_withdraw_needs_ten_characters_keeps_the_files_and_audits_only_the_length(): void
    {
        $post = $this->postFor($this->y10, $this->physics, $this->teacher);
        $att = $this->attach($post);

        $this->actingAs($this->teacher)->post(route('homework.withdraw', $post), ['reason' => 'short'])->assertSessionHasErrors('reason');
        $this->actingAs($this->teacher)->post(route('homework.withdraw', $post), ['reason' => 'Wrong worksheet attached'])->assertSessionHasNoErrors();

        $this->assertSame('withdrawn', $post->fresh()->status);
        Storage::disk('private')->assertExists($att->stored_path);
        $row = DB::table('audit_events')->where('action', 'homework.withdrawn')->first();
        $this->assertSame(['reason_length' => 24], json_decode($row->after_json, true));
        $this->assertStringNotContainsString('Wrong worksheet', json_encode($row));
        $this->actingAs($this->teacher)->post(route('homework.withdraw', $post), ['reason' => 'Wrong worksheet attached'])->assertSessionHasErrors('reason');
    }

    public function test_leaders_withdraw_in_scope_but_not_outside_it_and_a_teacher_cannot_withdraw_others(): void
    {
        $sci = $this->makeSubject('Science', 'lower_secondary');
        $in = $this->postFor($this->y8, $sci, $this->teacher);
        $out = $this->postFor($this->y10, $this->physics, $this->teacher);
        $deputy = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $peer = $this->makeUser('subject_teacher');
        $this->assignTeacher($peer, $this->y10, $this->physics);
        $reason = ['reason' => 'Posted to the wrong class'];

        $this->actingAs($deputy)->post(route('homework.withdraw', $out), $reason)->assertForbidden();
        $this->actingAs($peer)->post(route('homework.withdraw', $out), $reason)->assertForbidden();
        $this->actingAs($deputy)->post(route('homework.withdraw', $in), $reason)->assertSessionHasNoErrors();
        $this->actingAs($this->makeUser('head_of_secondary', 'igcse'))->post(route('homework.withdraw', $out), $reason)->assertSessionHasNoErrors();
        $this->assertSame(['withdrawn', 'withdrawn'], [$in->fresh()->status, $out->fresh()->status]);
    }

    public function test_a_download_has_the_safe_headers_the_verified_type_and_an_id_only_audit_row(): void
    {
        $post = $this->postFor($this->y10, $this->physics, $this->teacher);
        $att = $this->attach($post);

        $r = $this->actingAs($this->teacher)->get(route('homework.attachments.download', [$post, $att->uuid]))->assertOk();
        $this->assertStringContainsString('attachment', $r->headers->get('Content-Disposition'));
        $this->assertSame(['application/pdf', 'nosniff'], [$r->headers->get('Content-Type'), $r->headers->get('X-Content-Type-Options')]);
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $log = DB::table('audit_events')->where('action', 'homework.downloaded')->first();
        $this->assertSame([(string) $att->id, 'homework_attachment'], [$log->entity_id, $log->entity_type]);
        $this->assertSame(['post_id' => $post->id], json_decode($log->after_json, true));
    }

    public function test_a_mismatched_pair_a_detached_file_and_an_outsider_get_nothing(): void
    {
        $post = $this->postFor($this->y10, $this->physics, $this->teacher);
        $mine = $this->attach($post);
        $other = $this->postFor($this->y10, $this->maths, $this->makeUser('subject_teacher'));
        $theirs = $this->attach($other);
        $gone = $this->attach($post);
        $gone->update(['detached_at' => now()]);
        $outsider = $this->makeUser('subject_teacher');
        $this->assignTeacher($outsider, $this->y10, $this->maths);

        $this->actingAs($this->teacher)->get(route('homework.attachments.download', [$post, $theirs->uuid]))->assertNotFound();
        $this->actingAs($this->teacher)->get(route('homework.attachments.download', [$post, $gone->uuid]))->assertNotFound();
        $this->actingAs($this->teacher)->get(route('homework.attachments.download', [$post, fake()->uuid()]))->assertNotFound();
        $this->actingAs($outsider)->get(route('homework.attachments.download', [$post, $mine->uuid]))->assertForbidden();
        $this->actingAs($this->teacher)->get("/homework/{$post->uuid}/files/../../../../.env")->assertNotFound();
        $this->assertSame(0, DB::table('audit_events')->where('action', 'homework.downloaded')->count());
    }

    public function test_a_withdrawn_posts_files_stay_available_to_the_author_and_leaders_only(): void
    {
        $post = $this->postFor($this->y10, $this->physics, $this->teacher, ['status' => 'withdrawn']);
        $att = $this->attach($post);
        $peer = $this->makeUser('subject_teacher');
        $this->assignTeacher($peer, $this->y10, $this->physics);
        $url = route('homework.attachments.download', [$post, $att->uuid]);

        $this->actingAs($this->teacher)->get($url)->assertOk();
        $this->actingAs($this->makeUser('head_of_secondary', 'igcse'))->get($url)->assertOk();
        $this->actingAs($peer)->get($url)->assertForbidden();
        $this->assertSame(2, DB::table('audit_events')->where('action', 'homework.downloaded')->count());
    }

    public function test_overdue_is_display_only_and_changes_no_access(): void
    {
        $post = $this->postFor($this->y10, $this->physics, $this->teacher, ['due_date' => now()->subDays(9)->toDateString()]);
        $att = $this->attach($post);

        $rows = $this->actingAs($this->teacher)->get(route('homework.index'))->assertOk()->viewData('page')['props']['posts']['data'];
        $this->assertSame('overdue', $rows[0]['due_state']);
        $this->actingAs($this->teacher)->get(route('homework.attachments.download', [$post, $att->uuid]))->assertOk();
    }

    public function test_the_list_shows_only_posts_the_viewer_may_open(): void
    {
        $mine = $this->postFor($this->y10, $this->physics, $this->teacher);
        $this->postFor($this->y10, $this->maths, $this->makeUser('subject_teacher'));
        $this->postFor($this->y3, $this->makeSubject('English', 'primary'), $this->makeUser('subject_teacher'));

        $uuids = collect($this->actingAs($this->teacher)->get(route('homework.index'))->viewData('page')['props']['posts']['data'])->pluck('uuid')->all();
        $this->assertSame([$mine->uuid], $uuids);
    }

    public function test_a_parent_only_account_and_a_bad_uuid_get_nothing(): void
    {
        $post = $this->postFor($this->y10, $this->physics, $this->teacher);
        $att = $this->attach($post);
        $parent = $this->makeUser('parent');

        foreach ([route('homework.index'), route('homework.show', $post), route('homework.attachments.download', [$post, $att->uuid])] as $url) {
            $this->actingAs($parent)->get($url)->assertForbidden();
        }
        $this->actingAs($this->teacher)->get('/homework/not-a-uuid')->assertNotFound();
    }
}
