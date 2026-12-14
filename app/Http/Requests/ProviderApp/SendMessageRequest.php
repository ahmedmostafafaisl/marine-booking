<?php

namespace App\Http\Requests\ProviderApp;

use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['text' => is_string($this->input('text')) ? trim($this->input('text')) : $this->input('text')]);
    }

    public function rules(): array
    {
        return ['text' => ['required', 'string', 'max:2000']];
    }
}
