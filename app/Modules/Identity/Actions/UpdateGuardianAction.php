<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Services\GuardianMatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UpdateGuardianAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Guardian $guardian, array $data, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $guardian);

        $phone = isset($data['phone']) ? trim($data['phone']) : null;
        $email = isset($data['email']) ? GuardianMatcher::normaliseEmail($data['email']) : null;

        $before = $guardian->toArray();

        DB::transaction(function () use ($guardian, $data, $actor, $phone, $email, $before): void {
            $guardian->update([
                'full_name' => $data['full_name'],
                'phone' => $phone,
                'phone_e164' => $phone ? GuardianMatcher::normalisePhone($phone) : null,
                'whatsapp' => $data['whatsapp'] ?? null,
                'email' => $email,
                'preferred_channel' => $data['preferred_channel'],
                'receive_reports' => $data['receive_reports'] ?? $guardian->receive_reports,
                'is_primary' => $data['is_primary'] ?? $guardian->is_primary,
                'address' => $data['address'] ?? null,
                'occupation' => $data['occupation'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            AuditService::log($actor, 'update', 'guardian', $guardian->id, $before, $guardian->fresh()->toArray());
        });
    }
}
