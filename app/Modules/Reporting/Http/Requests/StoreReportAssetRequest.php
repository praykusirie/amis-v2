<?php

namespace App\Modules\Reporting\Http\Requests;

use App\Modules\Reporting\Models\ReportAsset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shape: the kind and a PNG or JPEG of at most 1 MB. The real image check and the per-kind permission are the action's. */
class StoreReportAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('open', ReportAsset::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in([...ReportAsset::BRANDING_KINDS, ReportAsset::SIGNATURE])],
            'file' => ['required', 'file', 'extensions:png,jpg,jpeg', 'mimetypes:image/png,image/jpeg', 'max:1024'],
        ];
    }
}
