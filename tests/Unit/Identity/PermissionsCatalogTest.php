<?php

namespace Tests\Unit\Identity;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PermissionsCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_pinned_sensitive_and_limited_lists_are_exact(): void
    {
        $this->assertSame(
            ['trash.purge', 'sms.manage', 'roles.manage', 'permissions.user.manage'],
            config('permissions_catalog.pinned'),
        );
        $this->assertSame([
            'accounts.manage', 'parents.manage',
            'sms.send', 'sms.center', 'sms.audit.all',
            'examinations.review', 'examinations.print', 'examinations.edit_copies',
            'users.edit_others', 'sections.manage', 'rollover.manage', 'stream_transfer.manage', 'files.download',
            'staff.manage', 'staff.roles.assign_limited', 'staff.permissions.grant_below', 'staff.sections.assign_below',
            'students.leave.approve',
            'settings.manage',
        ], config('permissions_catalog.sensitive'));
        $this->assertSame(
            ['homeroom_teacher', 'assistant_teacher', 'subject_teacher'],
            config('permissions_catalog.limited_assignable_roles'),
        );
    }

    public function test_every_catalogued_key_is_seeded(): void
    {
        $keys = [...config('permissions_catalog.pinned', []), ...config('permissions_catalog.sensitive', [])];
        $this->assertNotEmpty($keys);

        $this->assertSame([], array_values(array_diff($keys, Permission::pluck('name')->all())));
    }

    public function test_every_seeded_permission_has_exactly_one_label(): void
    {
        $labelled = array_merge(...array_values(array_map('array_keys', config('permissions_catalog.modules'))));

        $this->assertEqualsCanonicalizing(Permission::pluck('name')->all(), $labelled);
    }

    public function test_every_seeded_permission_has_a_short_description_and_no_description_is_orphaned(): void
    {
        $descriptions = config('permissions_catalog.descriptions');

        $this->assertEqualsCanonicalizing(Permission::pluck('name')->all(), array_keys($descriptions));

        foreach ($descriptions as $key => $text) {
            $this->assertNotSame('', trim($text), "Description for {$key} is empty.");
            $this->assertLessThanOrEqual(120, mb_strlen($text), "Description for {$key} is over 120 characters.");
        }
    }

    public function test_every_seeded_permission_has_a_non_empty_label(): void
    {
        $labels = array_merge(...array_values(config('permissions_catalog.modules')));

        foreach (Permission::pluck('name') as $key) {
            $this->assertNotSame('', trim($labels[$key] ?? ''), "Permission {$key} has no label.");
        }
    }

    public function test_new_permissions_have_exact_default_holders(): void
    {
        $holders = fn (string $name) => Permission::findByName($name)->roles->pluck('name')->sort()->values()->all();

        $this->assertSame(['admin', 'super_admin'], $holders('roles.manage'));
        $this->assertSame(['admin', 'super_admin'], $holders('permissions.user.manage'));
        $this->assertSame([
            'admin', 'deputy_lower_secondary', 'deputy_upper_secondary',
            'head_of_primary', 'head_of_secondary', 'super_admin',
        ], $holders('staff.roles.assign_limited'));
        $this->assertSame([
            'admin', 'deputy_lower_secondary', 'deputy_upper_secondary',
            'head_of_primary', 'head_of_secondary', 'super_admin',
        ], $holders('staff.permissions.grant_below'));
        $this->assertSame([
            'admin', 'deputy_lower_secondary', 'deputy_upper_secondary',
            'head_of_primary', 'head_of_secondary', 'super_admin',
        ], $holders('staff.sections.assign_below'));
    }
}
