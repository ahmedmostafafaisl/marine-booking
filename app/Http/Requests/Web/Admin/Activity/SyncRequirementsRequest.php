<?php

namespace App\Http\Requests\Web\Admin\Activity;

use App\Support\Bilingual;
use Illuminate\Foundation\Http\FormRequest;

class SyncRequirementsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('activities.update');
    }

    /** The form always shows a few empty rows; a row with no text (in either language) is simply not a requirement. */
    protected function prepareForValidation(): void
    {
        $rows = collect((array) $this->input('requirements', []))
            ->filter(fn ($row) => is_array($row) && (trim((string) ($row['text'] ?? '')) !== '' || trim((string) ($row['text_ar'] ?? '')) !== ''))
            ->values()
            ->all();

        $this->merge(['requirements' => $rows]);
    }

    public function rules(): array
    {
        return [
            'requirements' => ['present', 'array', 'max:30'],
            ...Bilingual::required('text', 'text_ar', 255, 'requirements.*.'),
            'requirements.*.is_mandatory' => ['nullable', 'boolean'],
        ];
    }

    public function payload(): array
    {
        return collect($this->validated()['requirements'] ?? [])
            ->map(fn ($row) => ['text' => $row['text'] ?? null, 'text_ar' => $row['text_ar'] ?? null, 'is_mandatory' => (bool) ($row['is_mandatory'] ?? false)])
            ->all();
    }
}
