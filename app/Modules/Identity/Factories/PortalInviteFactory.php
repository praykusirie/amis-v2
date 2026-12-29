<?php

namespace App\Modules\Identity\Factories;

use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\PortalInvite;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PortalInvite>
 */
class PortalInviteFactory extends Factory
{
    protected $model = PortalInvite::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'guardian_id' => Guardian::factory(),
            'channel' => 'code',
            'email_snapshot' => null,
            'phone_snapshot' => null,
            'token_hash' => PortalInvite::hashSecret(Str::random(16)),
            'expires_at' => now()->addDay(),
            'attempts' => 0,
        ];
    }
}
