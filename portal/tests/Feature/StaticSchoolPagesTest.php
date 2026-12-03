<?php

namespace Tests\Feature;

use Tests\TestCase;

final class StaticSchoolPagesTest extends TestCase
{
    public function test_unconfirmed_profile_contact_and_admissions_data_stay_pending(): void
    {
        config([
            'site.history' => null, 'site.principal' => null,
            'site.address' => null, 'site.phone' => null, 'site.email' => null, 'site.map_url' => null,
            'site.admission_url' => null, 'site.admission_requirements' => null,
            'site.admission_schedule' => ['Pendaftaran' => null],
        ]);

        $this->get(route('public.profil'))->assertOk()->assertViewIs('public.profile')
            ->assertSeeText('Sejarah singkat menunggu konfirmasi dari pihak sekolah.')
            ->assertSeeText('Kepala sekolah menunggu konfirmasi dari pihak sekolah.');
        $this->get(route('public.kontak'))->assertOk()->assertViewIs('public.contact')
            ->assertSeeText('Alamat lengkap menunggu konfirmasi.')
            ->assertSeeText('Telepon resmi menunggu konfirmasi sekolah.')
            ->assertSeeText('Surel resmi menunggu konfirmasi sekolah.')->assertDontSeeText('Lihat peta sekolah');
        $this->get(route('public.penerimaan'))->assertOk()->assertViewIs('public.admissions')
            ->assertSeeText('Menunggu jadwal resmi')->assertSeeText('Belum tersedia')
            ->assertSeeText('Daftar persyaratan dan dokumen akan dicantumkan setelah ditetapkan sekolah.')
            ->assertDontSeeText('Buka pendaftaran');
        $this->assertGuest('web');
    }

    public function test_static_pages_read_their_values_and_links_from_site_config(): void
    {
        // Nilai fiktif ini hanya berlaku selama tes, bukan data sekolah atau tautan produksi.
        config([
            'site.vision' => 'Visi uji', 'site.missions' => ['Misi uji pertama', 'Misi uji kedua'],
            'site.email' => 'kontak@example.test', 'site.map_url' => 'https://example.test/peta',
            'site.admission_url' => 'https://example.test/daftar', 'site.admission_schedule' => ['Pendaftaran' => 'Jadwal uji'],
            'site.admission_requirements' => 'Persyaratan uji',
        ]);

        $this->get(route('public.profil'))->assertOk()->assertSeeTextInOrder(['Visi uji', 'Misi uji pertama', 'Misi uji kedua']);
        $this->get(route('public.kontak'))->assertOk()->assertSeeText('kontak@example.test')->assertSee('href="https://example.test/peta"', false);
        $this->get(route('public.penerimaan'))->assertOk()->assertSeeText('Jadwal uji')->assertSeeText('Persyaratan uji')
            ->assertSee('href="https://example.test/daftar"', false)->assertDontSeeText('Belum tersedia');
    }
}