<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class StoreAccountRequest extends FormRequest
{
    public const ROLES = ['operator', 'setup', 'teacher'];

    protected $redirectRoute = 'admin.akun.create';

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge(['email' => Str::lower(trim($email))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'max:254', 'email:filter', Rule::unique('users', 'email')],
            'password' => self::passwordRules(),
            'roles' => ['bail', 'required', 'array', 'min:1'],
            'roles.*' => ['string', 'distinct', Rule::in(self::ROLES)],
        ];
    }

    /** Batas byte dan aturan sandi mengikuti operator:create dan attendance:account. */
    public static function passwordRules(): array
    {
        return ['bail', 'required', 'string', 'min:12', 'confirmed', static function (string $attribute, mixed $value, Closure $fail): void {
            if (strlen($value) > 72 || trim($value) === '' || str_contains($value, "\0")) {
                $fail('Kata sandi maksimal 72 byte dan tidak boleh hanya spasi.');
            }
        }];
    }

    public static function passwordMessages(): array
    {
        return [
            'password.required' => 'Kata sandi wajib diisi.',
            'password.string' => 'Format kata sandi tidak valid.',
            'password.min' => 'Kata sandi minimal 12 karakter.',
            'password.confirmed' => 'Ulangi kata sandi dengan isi yang sama.',
        ];
    }

    public function messages(): array
    {
        return self::passwordMessages() + [
            'name.required' => 'Nama wajib diisi.',
            'name.string' => 'Nama harus berupa teks.',
            'name.max' => 'Nama maksimal 255 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.string' => 'Format email tidak valid.',
            'email.max' => 'Email maksimal 254 karakter.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah dipakai akun lain.',
            'roles.required' => 'Pilih minimal satu peran.',
            'roles.array' => 'Peran tidak valid.',
            'roles.min' => 'Pilih minimal satu peran.',
            'roles.*.string' => 'Peran tidak valid.',
            'roles.*.distinct' => 'Peran tidak valid.',
            'roles.*.in' => 'Peran tidak valid.',
        ];
    }

    /** Isian yang aman dikembalikan ke form; sandi tidak pernah ikut. */
    public function safeOldInput(): array
    {
        $old = array_filter($this->only('name', 'email'), 'is_string');
        $roles = $this->input('roles');
        if (is_array($roles)) {
            $old['roles'] = array_values(array_intersect(self::ROLES, array_filter($roles, 'is_string')));
        }

        return $old;
    }

    protected function failedValidation(Validator $validator): never
    {
        $errors = $validator->errors();
        throw new HttpResponseException($this->expectsJson()
            ? response()->json(['message' => $errors->first(), 'errors' => $errors], 422)
            : redirect()->to($this->getRedirectUrl())->withErrors($errors)->withInput($this->safeOldInput()));
    }
}
