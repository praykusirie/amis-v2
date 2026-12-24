<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Support\ReportSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Saves the report settings. The audit row names the keys that changed, never the values. */
class SaveReportSettingsAction
{
    /** @param  array<string, string|null>  $values  key => value; keys outside ReportSettings::KEYS are ignored */
    public function execute(array $values, User $actor): int
    {
        Gate::forUser($actor)->authorize('update', Setting::class);

        return DB::transaction(function () use ($values, $actor) {
            $changed = [];
            foreach (ReportSettings::KEYS as $key => $meta) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }
                $value = trim((string) $values[$key]);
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
                AuditService::log($actor, 'report_settings.saved', 'settings', 'reports', null, ['keys' => $changed]);
            }

            return count($changed);
        });
    }
}
