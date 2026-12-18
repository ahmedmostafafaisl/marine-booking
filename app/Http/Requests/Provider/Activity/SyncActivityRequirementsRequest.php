<?php

namespace App\Http\Requests\Provider\Activity;

use App\Support\Bilingual;
use Illuminate\Foundation\Http\FormRequest;

class SyncActivityRequirementsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'requirements' => ['present', 'array'],
            ...Bilingual::required('text', 'text_ar', 255, 'requirements.*.'),
            'requirements.*.is_mandatory' => ['boolean'],
        ];
    }
}
