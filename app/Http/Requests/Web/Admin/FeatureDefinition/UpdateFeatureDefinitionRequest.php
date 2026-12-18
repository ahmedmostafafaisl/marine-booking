<?php

namespace App\Http\Requests\Web\Admin\FeatureDefinition;

use App\Support\Bilingual;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFeatureDefinitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('feature_definitions.update');
    }

    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            ...Bilingual::required('label', 'label_ar'),
            'key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/'],
            'type' => ['required', Rule::in(['text', 'number', 'boolean', 'select', 'multi_select'])],
            // "key|Label" per line. A list needs options in English, in Arabic, or in both (Arabic lines are matched by key).
            'options' => [Rule::requiredIf(fn () => in_array($this->input('type'), ['select', 'multi_select'], true) && blank($this->input('options_ar'))), 'nullable', 'string'],
            'options_ar' => [Rule::requiredIf(fn () => in_array($this->input('type'), ['select', 'multi_select'], true) && blank($this->input('options'))), 'nullable', 'string'],
            'is_required' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }

    public function payload(): array
    {
        return [
            'category_id' => (int) $this->input('category_id'),
            'label' => $this->input('label'),
            'label_ar' => $this->input('label_ar'),
            'key' => $this->input('key'),
            'type' => $this->input('type'),
            'options_raw' => $this->input('options'),
            'options_ar_raw' => $this->input('options_ar'),
            'is_required' => $this->boolean('is_required'),
            'sort_order' => (int) $this->input('sort_order', 0),
            'status' => $this->input('status'),
        ];
    }
}
