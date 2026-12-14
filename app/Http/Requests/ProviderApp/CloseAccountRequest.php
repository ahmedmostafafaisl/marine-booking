<?php

namespace App\Http\Requests\ProviderApp;

use Illuminate\Foundation\Http\FormRequest;

/** Closing the provider account is not undone by the provider, so it has to be asked for in so many words. */
class CloseAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'confirm' => ['required', 'accepted'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
