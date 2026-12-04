<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

final class ResetAccountPasswordRequest extends FormRequest
{
    public function rules(): array
    {
        return ['password' => StoreAccountRequest::passwordRules()];
    }

    public function messages(): array
    {
        return StoreAccountRequest::passwordMessages();
    }

    protected function failedValidation(Validator $validator): never
    {
        $errors = $validator->errors();
        throw new HttpResponseException($this->expectsJson()
            ? response()->json(['message' => $errors->first(), 'errors' => $errors], 422)
            : to_route('admin.akun.password', $this->route('id'))->withErrors($errors));
    }
}
