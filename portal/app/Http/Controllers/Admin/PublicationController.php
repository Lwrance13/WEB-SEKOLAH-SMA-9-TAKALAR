<?php

namespace App\Http\Controllers\Admin;

use App\Actions\CreatePublication;
use App\Http\Requests\StorePublicationRequest;
use App\Http\Requests\UpdatePublicationRequest;
use App\Models\Publication;
use App\Support\PublicationSearch;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PublicationController
{
    public function index(Request $request): Response
    {
        $selectedType = $this->selectedType($request);
        $selectedStatus = $request->query('status') ?? '';
        abort_unless(in_array($selectedStatus, ['', Publication::STATUS_DRAFT, Publication::STATUS_PUBLISHED], true), 422, 'Status tidak valid.');

        $keyword = PublicationSearch::keyword($request);
        $query = Publication::query()->matchingKeyword($keyword);
        if ($selectedType !== '') {
            $query->where('type', $selectedType);
        }
        if ($selectedStatus !== '') {
            $query->where('status', $selectedStatus);
        }
        $daftar = $query->orderByDesc('updated_at')->orderByDesc('id')->paginate(15)->withQueryString();

        return $this->page($request, 'admin.publications.index', compact('daftar', 'selectedType', 'selectedStatus', 'keyword'));
    }

    public function create(Request $request): Response
    {
        return $this->page($request, 'admin.publications.form', [
            'selectedType' => $this->selectedType($request, Publication::TYPE_ANNOUNCEMENT),
        ]);
    }

    public function store(StorePublicationRequest $request, CreatePublication $create): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        try {
            $saved = $create->handle($request->user(), $data);
        } catch (QueryException $error) {
            // Jangan menulis SQL atau isi draf ke log.
            Log::error('Publikasi gagal disimpan.', ['sqlstate' => $error->getCode()]);
            $saved = false;
        }

        if (!$saved) {
            $message = 'Konten belum disimpan. Silakan coba lagi.';

            return $request->expectsJson() ? response()->json(['message' => $message], 503)
                : to_route('admin.publikasi.create')->with('error', $message)->withInput($request->safeOldInput());
        }

        $label = config('admin.types')[$data['type']]['label'];
        $message = $data['status'] === Publication::STATUS_DRAFT ? "$label disimpan sebagai draf." : "$label diterbitkan.";

        return to_route('admin.publikasi.index')->with('success', $message);
    }

    public function edit(Request $request, string $id): Response
    {
        return $this->page($request, 'admin.publications.form', ['item' => Publication::findOrFail($id)]);
    }

    public function update(UpdatePublicationRequest $request, string $id): RedirectResponse|JsonResponse
    {
        $content = $request->validated();

        return $this->change($request, $id, static fn (Publication $item) => $item->fill($content), 'Perubahan konten disimpan.');
    }

    public function publish(Request $request, string $id): RedirectResponse|JsonResponse
    {
        return $this->change($request, $id, static function (Publication $item): void {
            if ($item->status === Publication::STATUS_DRAFT) {
                $item->status = Publication::STATUS_PUBLISHED;
                $item->published_at = now();
            }
        }, 'Konten berstatus terbit.');
    }

    public function unpublish(Request $request, string $id): RedirectResponse|JsonResponse
    {
        return $this->change($request, $id, static function (Publication $item): void {
            if ($item->status === Publication::STATUS_PUBLISHED) {
                $item->status = Publication::STATUS_DRAFT;
                $item->published_at = null;
            }
        }, 'Konten berstatus draf.');
    }

    private function change(Request $request, string $id, Closure $apply, string $message): RedirectResponse|JsonResponse
    {
        try {
            $saved = DB::transaction(static function () use ($id, $apply): bool {
                // Baca keadaan terbaru di bawah kunci yang sama dengan penulis lain sebelum mengubahnya.
                $item = Publication::query()->lockForUpdate()->findOrFail($id);
                $apply($item);

                return !$item->isDirty() || $item->save();
            }, 3);
        } catch (QueryException $error) {
            Log::error('Perubahan publikasi gagal disimpan.', ['sqlstate' => $error->getCode()]);
            $saved = false;
        }

        if (!$saved) {
            $error = 'Perubahan belum disimpan. Silakan coba lagi.';

            return $request->expectsJson() ? response()->json(['message' => $error], 503)
                : to_route('admin.publikasi.edit', $id)->with('error', $error)
                    ->withInput($request instanceof UpdatePublicationRequest ? $request->safeOldInput() : []);
        }

        return to_route('admin.publikasi.edit', $id)->with('success', $message);
    }

    public function confirmDelete(Request $request, string $id): Response
    {
        return $this->page($request, 'admin.publications.delete', ['item' => Publication::findOrFail($id)]);
    }

    public function destroy(Request $request, string $id): RedirectResponse|JsonResponse
    {
        try {
            $deleted = DB::transaction(static fn () => Publication::query()
                ->lockForUpdate()->findOrFail($id)->delete(), 3);
        } catch (QueryException $error) {
            Log::error('Publikasi gagal dihapus.', ['sqlstate' => $error->getCode()]);
            $deleted = false;
        }

        if (!$deleted) {
            $message = 'Konten belum dihapus. Silakan coba lagi.';

            return $request->expectsJson() ? response()->json(['message' => $message], 503)
                : to_route('admin.publikasi.confirm-delete', $id)->with('error', $message);
        }

        return to_route('admin.publikasi.index')->with('success', 'Konten dihapus.');
    }

    private function selectedType(Request $request, string $default = ''): string
    {
        $type = $request->query('type');
        if ($type === null || $type === '') {
            return $default;
        }
        abort_unless(is_string($type) && array_key_exists($type, config('admin.types')), 422, 'Jenis konten tidak valid.');

        return $type;
    }

    private function page(Request $request, string $view, array $data): Response
    {
        $data['operator'] = $request->user();

        return response()->view($view, $data, 200, ['Cache-Control' => 'private, no-store']);
    }
}