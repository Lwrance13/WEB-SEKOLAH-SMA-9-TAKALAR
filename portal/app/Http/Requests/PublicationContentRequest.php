<?php

namespace App\Http\Requests;

use App\Models\Publication;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class PublicationContentRequest extends FormRequest
{
    public function validationData(): array
    {
        return $this->getInputSource()->all();
    }

    public function rules(): array
    {
        return [
            'title' => ['bail', 'required', 'string', 'max:160'],
            'body' => ['bail', 'required', 'string'],
            'event_date' => ['exclude_unless:type,event', 'bail', 'required', 'string', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'location' => ['exclude_unless:type,event', 'bail', 'nullable', 'string', 'max:160'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Judul wajib diisi.',
            'title.string' => 'Judul harus berupa teks.',
            'title.max' => 'Judul maksimal 160 karakter.',
            'body.required' => 'Isi konten wajib diisi.',
            'body.string' => 'Isi konten harus berupa teks.',
            'event_date.required' => 'Tanggal kegiatan wajib diisi untuk agenda.',
            'event_date.string' => 'Tanggal kegiatan tidak valid.',
            'event_date.date_format' => 'Masukkan tanggal kegiatan yang valid dengan format tahun-bulan-hari.',
            'event_date.after_or_equal' => 'Tahun kegiatan minimal 1000.',
            'location.string' => 'Lokasi harus berupa teks.',
            'location.max' => 'Lokasi maksimal 160 karakter.',
        ];
    }

    public function safeOldInput(): array
    {
        $input = $this->validationData();
        $fields = array_intersect_key($input, $this->rules());
        if (($input['type'] ?? null) !== Publication::TYPE_EVENT) {
            unset($fields['event_date'], $fields['location']);
        }

        return array_filter($fields, static fn ($value) => $value === null || is_string($value));
    }

    protected function failedValidation(Validator $validator): never
    {
        $errors = $validator->errors();
        throw new HttpResponseException($this->expectsJson()
            ? response()->json(['message' => $errors->first(), 'errors' => $errors], 422)
            : redirect()->to($this->getRedirectUrl())->withErrors($errors)->withInput($this->safeOldInput()));
    }
}