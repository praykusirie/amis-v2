<?php

namespace Tests\Feature\Imports;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Imports\Jobs\CommitStaffImportJob;
use App\Modules\Imports\Jobs\ValidateStaffImportJob;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Staff import may not do what the staff screens refuse. */
class StaffImportAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private const PROTECTED = ['admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'];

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

    private function staff(string $role, ?string $email = null): User
    {
        $factory = in_array($role, ['super_admin', 'admin'], true)
            ? User::factory()->withConfirmedTwoFactor()
            : User::factory();
        $user = $factory->create($email ? ['email' => $email] : []);
        $user->assignRole($role);

        return $user;
    }

    /** A teacher who was given staff.manage directly. */
    private function delegate(): User
    {
        $user = $this->staff('subject_teacher');
        $user->givePermissionTo('staff.manage');

        return $user;
    }

    private function import(User $actor, bool $updateRoles = false): Import
    {
        return Import::factory()->create([
            'type' => 'staff',
            'user_id' => $actor->id,
            'stored_path' => 'imports/staff.csv',
            'options' => ['send_now' => false, 'update_roles' => $updateRoles],
        ]);
    }

    /** A preview row as it looked before something changed. */
    private function updateRow(Import $import, User $target, array $roles = []): ImportRow
    {
        return ImportRow::create([
            'import_id' => $import->id,
            'row_number' => 2,
            'payload' => [
                'email' => $target->email,
                'full_name' => 'Renamed By Import',
                'phone' => '0700000000',
                'existing_user_id' => $target->id,
                'roles' => $roles,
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

    private function upload(string $csv): TestResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'stf_');
        file_put_contents($path, $csv);

        return $this->post(route('imports.staff.store'), ['file' => new UploadedFile($path, 'staff.csv', 'text/csv', null, true)]);
    }

    private function assertRefused(ImportRow $row, User $target): void
    {
        $this->assertSame('error', $row->fresh()->status);
        $this->assertStringContainsString('may not edit', collect($row->fresh()->messages)->pluck('text')->implode(' '));
        $this->assertSame($target->name, $target->fresh()->name);
    }

    public function test_preview_refuses_rows_for_admins_and_leaders_from_a_delegate(): void
    {
        $actor = $this->delegate();
        $targets = array_map(fn (string $role) => $this->staff($role), self::PROTECTED);
        $teacher = $this->staff('subject_teacher');
        $csv = "full_name,email\n";

        foreach ([...$targets, $teacher] as $user) {
            $csv .= "Renamed By Import,{$user->email}\n";
        }

        $import = $this->preview($actor, $csv);

        foreach ($targets as $target) {
            $this->assertRefused($import->rows()->get()->firstWhere('payload.email', strtolower($target->email)), $target);
        }

        $this->assertSame('update', $import->rows()->get()->firstWhere('payload.email', strtolower($teacher->email))->status);

        $this->commit($import, $actor);

        foreach ($targets as $target) {
            $this->assertSame($target->name, $target->fresh()->name);
        }

        $this->assertSame('Renamed By Import', $teacher->fresh()->name);
        $this->assertSame(1, $import->rows()->where('status', 'updated')->count());
        $this->assertSame(1, $import->fresh()->totals['updated']);
    }

    public function test_preview_refuses_a_super_admin_row_even_for_a_super_admin(): void
    {
        $actor = $this->staff('super_admin');
        $target = $this->staff('super_admin', 'Head.Office@example.com');

        $import = $this->preview($actor, "full_name,email\nRenamed By Import,head.office@example.com\n");

        $this->assertRefused($import->rows()->sole(), $target);
    }

    public function test_commit_refuses_a_super_admin_row_even_for_a_super_admin(): void
    {
        $actor = $this->staff('super_admin');
        $target = $this->staff('super_admin');
        $import = $this->import($actor);
        $row = $this->updateRow($import, $target);

        $this->commit($import, $actor);

        $this->assertRefused($row, $target);
    }

    public function test_commit_refuses_a_target_promoted_after_the_preview(): void
    {
        $actor = $this->delegate();
        $target = $this->staff('subject_teacher');
        $import = $this->preview($actor, "full_name,email,phone\nRenamed By Import,{$target->email},0700000000\n");
        $target->assignRole('head_of_primary');

        $this->commit($import, $actor);

        $this->assertRefused($import->rows()->sole(), $target);
        $this->assertNull($target->fresh()->staffProfile?->phone);
    }

    public function test_creating_an_admin_on_the_form_requires_password_confirmation(): void
    {
        // Only a super_admin gives the admin role (delegated roles, P1).
        $this->actingAs($this->staff('super_admin'));
        $body = ['name' => 'New Admin', 'email' => 'new.admin@example.com', 'role' => 'admin'];

        $this->post(route('staff.store'), $body)->assertRedirect(route('password.confirm'));
        $this->assertDatabaseMissing('users', ['email' => 'new.admin@example.com']);

        $this->post(route('staff.store'), ['name' => 'New Teacher', 'email' => 'new.teacher@example.com', 'role' => 'subject_teacher'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'new.teacher@example.com']);

        $this->withSession(['auth.password_confirmed_at' => time()])->post(route('staff.store'), $body)->assertSessionHasNoErrors();
        $this->assertTrue(User::where('email', 'new.admin@example.com')->sole()->hasRole('admin'));
    }

    public function test_uploading_a_file_that_creates_an_admin_requires_password_confirmation(): void
    {
        $this->actingAs($this->staff('admin'));
        $files = [
            "full_name,email,role\nNew Admin,new.admin@example.com,\"subject_teacher admin\"\n",
            "FullName,SchoolEmail,IsAdmin\nNew Admin,new.admin@example.com,TRUE\n",
        ];

        foreach ($files as $csv) {
            $this->upload($csv)->assertRedirect(route('password.confirm'));
        }

        $this->assertSame(0, Import::count());
        $this->assertSame([], Storage::disk('private')->files('imports'));
        Queue::assertNothingPushed();

        $this->withSession(['auth.password_confirmed_at' => time()]);

        foreach ($files as $csv) {
            $this->upload($csv)->assertSessionHasNoErrors();
        }

        Queue::assertPushed(ValidateStaffImportJob::class, 2);
    }

    public function test_uploading_a_file_without_admin_rows_needs_no_password(): void
    {
        $this->actingAs($this->staff('admin'));

        $this->upload("full_name,email,role\nNew Teacher,new.teacher@example.com,subject_teacher\n")->assertSessionHasNoErrors();

        Queue::assertPushed(ValidateStaffImportJob::class, 1);
    }

    public function test_an_admin_cannot_add_themself_as_class_staff(): void
    {
        $admin = $this->staff('admin');
        $class = SchoolClass::factory()->create([
            'year_group_id' => YearGroup::factory()->create(['section_id' => Section::where('code', 'primary')->value('id')])->id,
        ]);

        $this->actingAs($admin)
            ->post(route('class-staff.store', $class), ['user_id' => $admin->id, 'role' => 'assistant'])
            ->assertForbidden(); // F4: a refusal is a 403

        $this->assertSame(['admin'], $admin->fresh()->getRoleNames()->all());
        $this->assertSame(0, ClassStaff::count());
    }

    public function test_an_admin_cannot_change_their_own_role_through_import(): void
    {
        $admin = $this->staff('admin');
        $import = $this->import($admin, updateRoles: true);
        $row = $this->updateRow($import, $admin, ['subject_teacher']);

        $this->commit($import, $admin);

        $this->assertSame('error', $row->fresh()->status);
        $this->assertStringContainsString('your own account', collect($row->fresh()->messages)->pluck('text')->implode(' '));
        $this->assertSame(['admin'], $admin->fresh()->getRoleNames()->all());
        $this->assertSame($admin->name, $admin->fresh()->name);
    }

    public function test_only_the_uploader_can_commit_a_staff_import(): void
    {
        $uploader = $this->staff('admin');
        $import = $this->import($uploader);
        $this->updateRow($import, $this->staff('subject_teacher'));
        $import->update(['status' => 'ready']);

        foreach ([$this->staff('admin'), $this->staff('super_admin')] as $other) {
            $this->actingAs($other)->post(route('imports.commit', $import))->assertForbidden();
        }

        Queue::assertNothingPushed();

        $this->actingAs($uploader)->post(route('imports.commit', $import))->assertSessionHasNoErrors();
        Queue::assertPushed(CommitStaffImportJob::class, 1);
    }

    public function test_an_import_update_is_audited_with_before_and_after(): void
    {
        $actor = $this->staff('admin');
        $target = $this->staff('subject_teacher');
        $import = $this->import($actor);
        $this->updateRow($import, $target);

        $this->commit($import, $actor);

        $audit = AuditEvent::where('action', 'staff.updated_via_import')->sole();
        $this->assertSame(['name' => $target->name, 'phone' => null], $audit->before_json);
        $this->assertSame(['name' => 'Renamed By Import', 'phone' => '0700000000'], $audit->after_json);
    }
}
