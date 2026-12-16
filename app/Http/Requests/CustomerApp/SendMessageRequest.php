<?php

namespace App\Http\Requests\CustomerApp;

use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $text = $this->input('text');
        $this->merge(['text' => is_string($text) && trim($text) !== '' ? trim($text) : null]);
    }

    /** A message is a text, files, or both: up to `chat.attachments.max_per_message` pictures / documents, each up to `max_kilobytes`. Sent as multipart/form-data (`attachments[]`); a plain JSON text still works. */
    public function rules(): array
    {
        $types = implode(',', [...config('chat.attachments.images'), ...config('chat.attachments.files')]);

        return [
            'text' => ['nullable', 'string', 'max:2000', 'required_without:attachments'],
            'attachments' => ['sometimes', 'array', 'max:'.config('chat.attachments.max_per_message')],
            'attachments.*' => ['file', 'max:'.config('chat.attachments.max_kilobytes'), 'mimes:'.$types],
        ];
    }

    /** @return array<int, \Illuminate\Http\UploadedFile> */
    public function attachmentFiles(): array
    {
        return array_values((array) $this->file('attachments', []));
    }
}
