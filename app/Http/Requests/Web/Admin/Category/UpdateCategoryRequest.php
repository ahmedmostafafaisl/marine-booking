<?php

namespace App\Http\Requests\Web\Admin\Category;

use App\Support\Bilingual;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('categories.update');
    }

    public function rules(): array
    {
        return [
            // English, Arabic, or both: at least one name.
            ...Bilingual::required('name', 'name_ar'),
            ...Bilingual::optional('description', 'description_ar'),
            'image' => ['nullable', 'image', 'max:2048'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function payload(): array
    {
        return $this->only(['name', 'name_ar', 'description', 'description_ar', 'status', 'sort_order']);
    }
}
