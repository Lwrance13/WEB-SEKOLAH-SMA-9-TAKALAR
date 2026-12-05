<?php

namespace App\Http\Controllers\Admin;

use App\Support\SiteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class SiteSettingsController
{
    private const MAX_MISSIONS = 20;

    public function edit(Request $request): Response
    {
        $site = config('site');

        return response()->view('admin.site.edit', ['operator' => $request->user(), 'site' => $site], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function update(Request $request): RedirectResponse
    {
        $scheduleLabels = array_keys(config('site.admission_schedule'));
        $statCount = count(config('site.stats'));
        $data = $request->validate([
            'history' => 'nullable|string|max:5000',
            'vision' => 'nullable|string|max:500',
            'missions' => 'nullable|string|max:6000',
            'principal' => 'nullable|string|max:255',
            'npsn' => 'nullable|digits:8',
            'accreditation' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
            'phone' => ['nullable', 'string', 'max:50', 'regex:/^[0-9+()\-\s]+$/'],
            'email' => 'nullable|email:filter|max:254',
            'office_hours' => 'nullable|string|max:255',
            'map_url' => 'nullable|url:http,https|max:500',
            'admission_url' => 'nullable|url:http,https|max:500',
            'admission_requirements' => 'nullable|string|max:5000',
            'admission_schedule' => 'nullable|array:'.implode(',', array_keys($scheduleLabels)),
            'admission_schedule.*' => 'nullable|string|max:255',
            'stats' => "nullable|array|max:{$statCount}",
            'stats.*' => 'nullable|string|max:30',
        ], [
            'phone.regex' => 'Telepon hanya boleh berisi angka, spasi, +, -, dan tanda kurung.',
            'npsn.digits' => 'NPSN terdiri dari 8 angka.',
            'map_url.url' => 'Tautan peta harus diawali https:// atau http://.',
            'admission_url.url' => 'Tautan pendaftaran harus diawali https:// atau http://.',
        ], [
            'history' => 'sejarah singkat', 'vision' => 'visi', 'missions' => 'misi', 'principal' => 'kepala sekolah',
            'accreditation' => 'akreditasi', 'address' => 'alamat', 'phone' => 'telepon', 'office_hours' => 'jam layanan',
            'admission_requirements' => 'persyaratan', 'admission_schedule.*' => 'jadwal', 'stats.*' => 'angka',
        ]);

        $missions = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($data['missions'] ?? '')))));
        if (count($missions) > self::MAX_MISSIONS) {
            return back()->withErrors(['missions' => 'Misi maksimal '.self::MAX_MISSIONS.' butir.'])->withInput();
        }

        $settings = ['missions' => $missions];
        foreach (SiteSettings::TEXT_KEYS as $key) {
            $settings[$key] = $data[$key] ?? null;
        }
        foreach ($scheduleLabels as $i => $label) {
            $settings['admission_schedule'][$label] = $data['admission_schedule'][$i] ?? null;
        }
        for ($i = 0; $i < $statCount; $i++) {
            $settings['stats'][$i] = $data['stats'][$i] ?? null;
        }

        try {
            SiteSettings::save($settings);
        } catch (RuntimeException $e) {
            Log::error('Pengaturan situs gagal disimpan.', ['reason' => $e->getMessage()]);

            return back()->with('error', 'Perubahan belum tersimpan karena server tidak bisa menulis berkas pengaturan. Hubungi Syahlan untuk memeriksa izin folder storage.')->withInput();
        }

        return to_route('admin.situs.edit')->with('success', 'Isi situs publik disimpan dan langsung tampil untuk pengunjung.');
    }
}
