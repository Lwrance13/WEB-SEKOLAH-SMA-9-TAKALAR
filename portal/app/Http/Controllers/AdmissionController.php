<?php

namespace App\Http\Controllers;

use App\Models\SchoolApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AdmissionController
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'bail|required|string|max:100', 'previous_school' => 'bail|required|string|max:150',
            'email' => 'bail|required|string|max:254|email:filter',
        ], ['required' => ':attribute wajib diisi.', 'string' => ':attribute harus berupa teks.',
            'max' => ':attribute terlalu panjang.', 'email.email' => 'Masukkan alamat email yang valid.'],
            ['name' => 'Nama calon siswa', 'previous_school' => 'Asal sekolah', 'email' => 'Email kontak']);

        $code = implode('-', str_split(strtoupper(bin2hex(random_bytes(16))), 8));
        $application = new SchoolApplication($data);
        $application->code_hash = SchoolApplication::codeHash($code);
        $application->saveOrFail();

        return to_route('public.penerimaan.receipt')->with('admission_code', $code);
    }

    public function receipt(Request $request): View|RedirectResponse
    {
        $code = $request->session()->pull('admission_code');
        return $code === null ? to_route('public.penerimaan.status') : view('public.admissions.receipt', compact('code'));
    }

    public function lookup(Request $request): View
    {
        // Baca hanya body POST. Jangan taruh kode pribadi di URL, log atau old input.
        $code = $request->post('code');
        $status = null;
        if (is_string($code) && preg_match('/\A(?:[a-f0-9]{32}|[a-f0-9]{8}(?:-[a-f0-9]{8}){3})\z/i', trim($code))) {
            $status = SchoolApplication::where('code_hash', SchoolApplication::codeHash($code))->value('status');
        }
        return view('public.admissions.status', ['checked' => true, 'label' => SchoolApplication::LABELS[$status] ?? null]);
    }
}