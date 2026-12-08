<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Exceptions\GuardianMatchException;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Services\GuardianMatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StoreGuardianAction
{
    /**
     * @param  array<string, mixed>  $data
     *
     * @throws GuardianMatchException when a duplicate is found and confirm_match_id is absent
     */
    public function execute(array $data, User $actor): Guardian
    {
        Gate::forUser($actor)->authorize('create', Guardian::class);

        // Duplicate detection: skip when staff explicitly confirmed the match
        if (empty($data['confirm_match_id'])) {
            $matches = GuardianMatcher::findMatches(
                $data['phone'] ?? null,
                $data['email'] ?? null,
            );

            if ($matches->isNotEmpty()) {
                $match = $matches->first();
                throw new GuardianMatchException(
                    $match->id,
                    $match->full_name,
                    $match->phone_e164,
                    $match->email,
                );
            }
        }

        $phone = isset($data['phone']) ? trim($data['phone']) : null;
        $email = isset($data['email']) ? GuardianMatcher::normaliseEmail($data['email']) : null;

        return DB::transaction(function () use ($data, $actor, $phone, $email): Guardian {
            $guardian = Guardian::create([
                'full_name' => $data['full_name'],
                'phone' => $phone,
                'phone_e164' => $phone ? GuardianMatcher::normalisePhone($phone) : null,
                'whatsapp' => $data['whatsapp'] ?? null,
                'email' => $email,
                'preferred_channel' => $data['preferred_channel'],
                'receive_reports' => $data['receive_reports'] ?? true,
                'is_primary' => $data['is_primary'] ?? false,
                'address' => $data['address'] ?? null,
                'occupation' => $data['occupation'] ?? null,
                'notes' => $data['notes'] ?? null,
                'user_id' => null,
                'created_by' => $actor->id,
            ]);

            AuditService::log($actor, 'create', 'guardian', $guardian->id, null, $guardian->toArray());

            return $guardian;
        });
    }
}
