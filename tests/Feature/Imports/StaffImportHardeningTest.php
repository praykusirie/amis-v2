<?php

namespace Tests\Feature\Imports;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Section;
use App\Modules\Imports\Jobs\CommitStaffImportJob;
use App\Modules\Imports\Jobs\CommitStudentImportJob;
use App\Modules\Imports\Jobs\CommitTeachingLoadImportJob;
use App\Modules\Imports\Jobs\ValidateStaffImportJob;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Review round on staff import: own row, password and reason, shared field rules, plain refusals, uploader-only commits. */
class StaffImportHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'Reason long enough to pass';

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('private');
        Queue::fake();
        Notification::fake();
    }

    private function staff(string $role): User
    {
        $factory = in_array($role, ['super_admin', 'admin'], true)
            ? User::factory()->withConfirmedTwoFactor()
            : User::factory();
        $user = $factory->create();
        $user->assignRole($role);

        return $user;
    }

    /** @param  array<string, mixed>  $options */
    private function import(User $actor, array $options = [], string $type = 'staff', string $status = 'uploaded'): Import
    {
        return Import::factory()->create([
            'type' => $type,
            'user_id' => $actor->id,
            'stored_path' => 'imports/staff.csv',
            'status' => $status,
            'options' => $options + ['send_now' => false, 'update_roles' => false],
        ]);
    }

    /** @param  array<string, mixed>  $payload */
    private function updateRow(Import $import, User $target, array $payload = []): ImportRow
    {
        return ImportRow::create([
            'import_id' => $import->id,
            'row_number' => 2,
            'payload' => $payload + [
                'email' => $target->email,
                'full_name' => 'Renamed By Import',
                'phone' => '0700000000',
                'existing_user_id' => $target->id,
                'roles' => [],
            ],
            'status' => 'update',
            'messages' => [],
        ]);
    }

    private function commit(Import $import, User $actor): void
    {
        (new CommitStaffImportJob($import->id, $actor->id))->handle();
    }

    private function preview(User $actor, string $csv): Import
    {
        $import = $this->import($actor);
        Storage::disk('private')->put('imports/staff.csv', $csv);
        (new ValidateStaffImportJob($import->id, $actor->id))->handle();

        return $import;
    }

    /** @param  array<string, mixed>  $extra */
    private function upload(string $csv, array $extra = []): TestResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'stf_');
        file_put_contents($path, $csv);

        return $this->post(route('imports.staff.store'), ['file' => new UploadedFile($path, 'staff.csv', 'text/csv', null, true)] + $extra);
    }

    private function messages(ImportRow $row): string
    {
        return collect($row->fresh()->messages)->pluck('text')->implode(' | ');
    }

    // ── Migration ─────────────────────────────────────────────────────────────

    public function test_the_import_row_status_column_keeps_every_value_and_attribute(): void
    {
        $column = DB::selectOne("SHOW COLUMNS FROM import_rows WHERE Field = 'status'");

        $this->assertSame("enum('new','update','duplicate','skipped','error','committed','updated')", $column->Type);
        $this->assertSame('NO', $column->Null);
        $this->assertSame('new', $column->Default);

        $import = $this->import($this->staff('admin'));

        foreach (['new', 'update', 'duplicate', 'skipped', 'error', 'committed', 'updated'] as $i => $status) {
            ImportRow::create(['import_id' => $import->id, 'row_number' => $i + 1, 'payload' => [], 'status' => $status]);
        }

        $this->assertSame(7, $import->rows()->count());
    }

    // ── Own row ───────────────────────────────────────────────────────────────

    public function test_the_uploaders_own_row_is_refused_at_preview_and_commit(): void
    {
        $admin = $this->staff('admin');

        $import = $this->preview($admin, "full_name,email\nRenamed By Import,{$admin->email}\n");
        $this->assertSame('error', $import->rows()->sole()->status);
        $this->assertStringContainsString('your own account', $this->messages($import->rows()->sole()));

        $crafted = $this->import($admin);
        $row = $this->updateRow($crafted, $admin);
        $this->commit($crafted, $admin);

        $this->assertSame('error', $row->fresh()->status);
        $this->assertStringContainsString('your own account', $this->messages($row));
        $this->assertSame($admin->name, $admin->fresh()->name);
    }

    // ── Password and reason at upload ─────────────────────────────────────────

    public function test_applying_role_changes_needs_a_password_and_a_reason_at_upload(): void
    {
        $this->actingAs($this->staff('admin'));
        $csv = "full_name,email\nSomeone,someone@example.com\n";
        $body = ['update_roles' => true];

        $this->upload($csv, $body)->assertSessionHasErrors('reason');
        $this->upload($csv, $body + ['reason' => 'too short'])->assertSessionHasErrors('reason');
        $this->assertSame(0, Import::count());
        $this->assertSame([], Storage::disk('private')->files('imports'));

        $this->upload($csv, $body + ['reason' => self::REASON])->assertRedirect(route('password.confirm'));
        $this->assertSame(0, Import::count());
        $this->assertSame([], Storage::disk('private')->files('imports'));
        Queue::assertNothingPushed();

        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->upload($csv, $body + ['reason' => self::REASON])->assertSessionHasNoErrors();

        $this->assertSame(self::REASON, Import::sole()->options['reason']);
        Queue::assertPushed(ValidateStaffImportJob::class, 1);
    }

    public function test_a_file_that_changes_sections_of_existing_staff_needs_a_password_and_a_reason(): void
    {
        $this->actingAs($this->staff('admin'));
        $existing = $this->staff('subject_teacher');

        $this->upload("full_name,email,sections\nX,{$existing->email},primary\n")->assertSessionHasErrors('reason');

        $this->upload("full_name,email,sections\nX,{$existing->email},primary\n", ['reason' => self::REASON])
            ->assertRedirect(route('password.confirm'));
        $this->assertSame(0, Import::count());

        // Sections on a brand-new account are not a change of anyone's sections.
        $this->upload("full_name,email,sections\nNew Person,new.person@example.com,primary\n")->assertSessionHasNoErrors();
        Queue::assertPushed(ValidateStaffImportJob::class, 1);
    }

    public function test_the_upload_reason_is_in_every_audit_row_of_an_update(): void
    {
        $admin = $this->staff('admin');
        $target = $this->staff('subject_teacher');
        $import = $this->import($admin, ['update_roles' => true, 'reason' => self::REASON]);
        $this->updateRow($import, $target, ['roles' => ['homeroom_teacher'], 'section_ids' => [Section::where('code', 'primary')->value('id')]]);

        $this->commit($import, $admin);

        $this->assertTrue($target->fresh()->hasRole('homeroom_teacher'));

        foreach (['staff.updated_via_import', 'role.assigned', 'section.assigned'] as $action) {
            $this->assertSame(self::REASON, AuditEvent::where('action', $action)->where('entity_id', (string) $target->id)->sole()->after_json['reason'], $action);
        }
    }

    // ── Same field rules as the staff edit form ───────────────────────────────

    /** @return array<string, array{0: string, 1: string}> */
    public static function badFields(): array
    {
        return [
            'phone too long' => ['phone', str_repeat('7', 31)],
            'unknown employment type' => ['employment_type', 'casual'],
            'job title too long' => ['job_title', str_repeat('t', 256)],
            'department too long' => ['department', str_repeat('d', 256)],
        ];
    }

    #[DataProvider('badFields')]
    public function test_the_edit_form_and_the_import_refuse_the_same_bad_values(string $field, string $value): void
    {
        $admin = $this->staff('admin');
        $target = $this->staff('subject_teacher');

        $this->actingAs($admin)
            ->patch(route('staff.update', $target), ['name' => $target->name, 'email' => $target->email, $field => $value])
            ->assertSessionHasErrors($field);

        $import = $this->import($admin);
        $row = $this->updateRow($import, $target, [$field => $value]);
        $this->commit($import, $admin);

        $this->assertSame('error', $row->fresh()->status);
        $this->assertStringContainsString($field === 'employment_type' ? 'employment type' : str_replace('_', ' ', $field), $this->messages($row));
        $this->assertSame($target->name, $target->fresh()->name);
    }

    #[DataProvider('badFields')]
    public function test_the_preview_marks_rows_with_bad_values_as_errors(string $field, string $value): void
    {
        $admin = $this->staff('admin');
        $target = $this->staff('subject_teacher');
        $canonical = ['phone' => 'phone', 'employment_type' => 'employment_type', 'job_title' => 'job_title', 'department' => 'department'][$field];

        $import = $this->preview($admin, "full_name,email,{$canonical}\nRenamed,{$target->email},{$value}\nNew Person,new.person@example.com,{$value}\n");

        $this->assertSame(['error', 'error'], $import->rows()->orderBy('row_number')->pluck('status')->all());
    }

    // ── Refusals are plain ────────────────────────────────────────────────────

    public function test_our_own_refusal_is_shown_and_library_text_is_not(): void
    {
        $admin = $this->staff('admin');
        $target = $this->staff('subject_teacher');
        $import = $this->import($admin, ['update_roles' => true, 'reason' => self::REASON]);
        $row = $this->updateRow($import, $target, ['roles' => ['no_such_role']]);
        Log::spy();

        $this->commit($import, $admin);

        $this->assertSame('error', $row->fresh()->status);
        $this->assertStringNotContainsString('no_such_role', $this->messages($row));
        $this->assertStringNotContainsString('no role named', $this->messages($row));
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => str_contains(json_encode($context), 'no_such_role'));
    }

    // ── Only the uploader commits ─────────────────────────────────────────────

    public function test_only_the_uploader_can_commit_student_and_teaching_load_imports(): void
    {
        $uploader = $this->staff('admin');

        foreach (['students' => CommitStudentImportJob::class, 'teaching_load' => CommitTeachingLoadImportJob::class] as $type => $job) {
            $import = $this->import($uploader, [], $type, 'ready');
            ImportRow::create(['import_id' => $import->id, 'row_number' => 1, 'payload' => [], 'status' => 'new']);

            foreach ([$this->staff('admin'), $this->staff('super_admin')] as $other) {
                $this->actingAs($other)->post(route('imports.commit', $import))->assertForbidden();
            }

            Queue::assertNotPushed($job);

            $this->actingAs($uploader)->post(route('imports.commit', $import))->assertSessionHasNoErrors();
            Queue::assertPushed($job, 1);
        }
    }
}
