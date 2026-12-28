<?php

namespace App\Modules\Core\Http\Requests;

use App\Modules\Core\Models\SavedView;
use App\Modules\Core\Support\SavedViewPages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSavedViewRequest extends FormRequest
{
    public function authorize(): bool
    {
        $page = $this->input('page');

        return $this->user() !== null
            && is_string($page)
            && in_array($page, SavedViewPages::pages(), true)
            && SavedViewPages::mayUse($this->user(), $page);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'page' => ['required', 'string', Rule::in(SavedViewPages::pages())],
            'name' => [
                'required', 'string', 'max:60',
                Rule::unique('saved_views', 'name')
                    ->where('user_id', $this->user()?->id)
                    ->where('page', (string) $this->input('page')),
            ],
            'filters' => ['required', 'array'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.unique' => 'You already have a view with this name.'];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $count = SavedView::where('user_id', $this->user()->id)->where('page', $this->input('page'))->count();
                if ($count >= SavedViewPages::MAX_PER_PAGE) {
                    $validator->errors()->add('name', 'You can keep up to '.SavedViewPages::MAX_PER_PAGE.' saved views on this list. Delete one first.');
                }
            },
        ];
    }
}
