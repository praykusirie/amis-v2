<?php

namespace App\Modules\Reporting\Http\Requests;

use App\Modules\Reporting\Support\ReportRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Export needs the report ability and files.download (the policy), before anything else is looked at. */
class StoreReportExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $def = app(ReportRegistry::class)->find((string) $this->route('group'), (string) $this->route('report'));
        abort_if($def === null, 404);

        return Gate::forUser($this->user())->allows('export', $def);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['format' => ['required', 'in:csv,xlsx,pdf']];
    }
}
