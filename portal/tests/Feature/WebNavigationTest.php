<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class WebNavigationTest extends TestCase
{
    public function test_public_navigation_and_not_found_page_use_the_school_layout(): void
    {
        foreach (['/profil', '/kontak', '/penerimaan'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee(route('admin.login'))
                ->assertSee(route('teacher.login'))
                ->assertDontSee('Pratinjau Blade dengan data demo');
        }

        $this->get('/halaman-tidak-terdaftar')->assertNotFound()
            ->assertSeeText('Halaman tidak ditemukan')
            ->assertSeeText('Halaman tidak tersedia atau kontennya belum dipublikasikan.')
            ->assertSee(route('public.pengumuman'));
    }

    public static function panels(): array
    {
        return [
            'operator' => ['/admin/publikasi', 'admin.login', 'Masuk operator'],
            'guru' => ['/guru/kelas', 'teacher.login', 'Masuk guru'],
        ];
    }

    #[DataProvider('panels')]
    public function test_guest_is_sent_to_the_correct_login(string $panel, string $login, string $heading): void
    {
        $this->get($panel)->assertRedirectToRoute($login);
        $this->getJson($panel)->assertUnauthorized();
        $this->get(route($login))->assertOk()->assertViewIs($login)
            ->assertSee($heading)->assertSee(route($login.'.store'))
            ->assertSee('name="_token"', false);
        $this->assertGuest();
    }
}