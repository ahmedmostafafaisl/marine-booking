<?php

namespace App\Http\Requests\Provider\Activity;

use App\Support\Bilingual;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncActivityInclusionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'inclusions' => ['present', 'array'],
            'inclusions.*.type' => ['required', Rule::in(['included', 'excluded'])],
            ...Bilingual::required('description', 'description_ar', 255, 'inclusions.*.'),
        ];
    }
}
