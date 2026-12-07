<?php

namespace App\Http\Controllers\Admin;

use App\Models\SchoolApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AdmissionReviewController
{
    public function index(Request $request): View
    {
        return view('admin.admissions.index', ['operator' => $request->user(), 'applications' => SchoolApplication::query()
            ->orderByDesc('id')->paginate(20, ['id', 'name', 'previous_school', 'status'])]);
    }

    public function show(Request $request, string $id): View
    {
        return view('admin.admissions.show', ['operator' => $request->user(), 'application' => SchoolApplication::findOrFail($id)]);
    }

    public function decide(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate(['status' => 'required|string|in:accepted,declined'], ['status.*' => 'Pilih satu keputusan yang tersedia.']);
        $application = SchoolApplication::findOrFail($id);
        // Hanya satu keputusan dapat menang walaupun dua petugas membuka formulir yang sama.
        $changed = SchoolApplication::whereKey($application->getKey())->where('status', 'pending')->update([
            'status' => $data['status'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
        ]);
        $back = to_route('admin.pendaftaran.show', $id);
        return $changed ? $back->with('success', 'Keputusan tersimpan. Calon siswa bisa mengecek hasil dengan kode pribadi.')
            : $back->with('error', 'Sudah ada keputusan untuk pendaftaran ini. Tidak ada perubahan yang disimpan.');
    }
}