<?php

namespace App\Modules\Identity\Factories;

use App\Models\User;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Illuminate\Database\Eloquent\Factories\Factory;
use Spatie\Permission\Models\Permission;

/**
 * @extends Factory<UserPermissionRevoke>
 */
class UserPermissionRevokeFactory extends Factory
{
    protected $model = UserPermissionRevoke::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'permission_id' => fn () => Permission::create(['name' => fake()->unique()->word()])->id,
            'revoked_by' => null,
        ];
    }
}
