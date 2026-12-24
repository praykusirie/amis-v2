<?php

namespace App\Modules\Reporting\Http\Requests;

use App\Modules\Core\Models\Setting;
use App\Modules\Reporting\Support\ReportSettings;
use Illuminate\Foundation\Http\FormRequest;

/** Shape only: every setting is plain text (printed escaped). */
class SaveReportSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Setting::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [];
        foreach (array_keys(ReportSettings::KEYS) as $key) {
            // Dots in a key would nest in validation, so the form posts each as settings[<key>] with the key's dots kept by the wildcard.
            $rules['settings.'.str_replace('.', '_', $key)] = ['required', 'string', 'max:120'];
        }

        return $rules;
    }

    /** @return array<string, string> key => value */
    public function settings(): array
    {
        $out = [];
        foreach (array_keys(ReportSettings::KEYS) as $key) {
            $out[$key] = (string) $this->validated('settings.'.str_replace('.', '_', $key));
        }

        return $out;
    }
}
