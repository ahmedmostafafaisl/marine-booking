<?php

namespace App\Http\Requests\Device;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Change a registered device: send the new `fcm_token` when Firebase rotates it, and/or the `platform`. At least one of them. */
class UpdateDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fcm_token' => ['sometimes', 'string', 'max:4096'],
            'platform' => ['sometimes', 'string', Rule::in(['ios', 'android', 'web'])],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if (! $this->has('fcm_token') && ! $this->has('platform')) {
                $v->errors()->add('fcm_token', 'Send fcm_token and/or platform to update.');
            }
        });
    }
}
