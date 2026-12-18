<?php

namespace App\Http\Requests\Provider\Activity;

use App\Support\Bilingual;
use Illuminate\Foundation\Http\FormRequest;

class SyncActivityOptionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'options' => ['present', 'array'],
            ...Bilingual::required('name', 'name_ar', 255, 'options.*.'),
            ...Bilingual::optional('description', 'description_ar', null, 'options.*.'),
            'options.*.extra_price' => ['nullable', 'numeric', 'min:0'],
            'options.*.is_required' => ['boolean'],
            'options.*.max_quantity' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
