<?php

namespace App\Http\Requests;

use App\Models\Publication;

final class UpdatePublicationRequest extends PublicationContentRequest
{
    protected function prepareForValidation(): void
    {
        // Jenis di database menentukan aturan Agenda; type tidak termasuk bidang yang dapat diedit.
        $item = Publication::query()->findOrFail($this->route('id'), ['type']);
        $this->merge(['type' => $item->type]);
    }

    protected function getRedirectUrl(): string
    {
        return route('admin.publikasi.edit', $this->route('id'));
    }
}