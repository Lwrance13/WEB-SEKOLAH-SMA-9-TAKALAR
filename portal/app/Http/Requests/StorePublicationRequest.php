<?php

namespace App\Http\Requests;

use App\Models\Publication;
use Illuminate\Validation\Rule;

final class StorePublicationRequest extends PublicationContentRequest
{
    protected $redirectRoute = 'admin.publikasi.create';

    public function rules(): array
    {
        return parent::rules() + [
            'type' => ['bail', 'required', 'string', Rule::in(array_keys(config('admin.types')))],
            'status' => ['bail', 'required', 'string', Rule::in([Publication::STATUS_DRAFT, Publication::STATUS_PUBLISHED])],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'type.required' => 'Pilih jenis konten.',
            'type.string' => 'Jenis konten tidak valid.',
            'type.in' => 'Jenis konten tidak valid.',
            'status.required' => 'Pilih Simpan draf atau Terbitkan.',
            'status.string' => 'Status publikasi tidak valid.',
            'status.in' => 'Status publikasi tidak valid.',
        ];
    }
}