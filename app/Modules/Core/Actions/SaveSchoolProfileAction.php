<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditService;
use App\Modules\Core\Support\SchoolProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Saves the school profile. The audit row names the keys that changed, never the values. */
class SaveSchoolProfileAction
{
    /**
     * @param  array<string, string|null>  $values  field => value; fields outside SchoolProfile::KEYS are ignored
     * @return int how many settings changed
     */
    public function execute(array $values, User $actor): int
    {
        Gate::forUser($actor)->authorize('update', Setting::class);

        return DB::transaction(function () use ($values, $actor) {
            $changed = [];
            foreach (SchoolProfile::KEYS as $field => $key) {
                if (! array_key_exists($field, $values)) {
                    continue;
                }
                $value = trim((string) $values[$field]);
                $row = Setting::where('key', $key)->lockForUpdate()->first();
                if ($row === null) {
                    Setting::create(['key' => $key, 'value' => $value, 'updated_by' => $actor->id]);
                } elseif ((string) $row->value !== $value) {
                    $row->update(['value' => $value, 'updated_by' => $actor->id]);
                } else {
                    continue;
                }
                $changed[] = $key;
            }
            if ($changed !== []) {
                AuditService::log($actor, 'school_profile.saved', 'settings', 'school', null, ['keys' => $changed]);
            }

            return count($changed);
        });
    }
}
