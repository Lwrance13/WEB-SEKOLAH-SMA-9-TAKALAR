<?php

namespace Tests\Feature;

use Tests\TestCase;

final class ApplicationSmokeTest extends TestCase
{
    public function test_laravel_serves_the_health_check_and_school_profile_without_preview_fixtures(): void
    {
        $this->get('/up')->assertOk()->assertSeeText('Application up');
        $this->get('/profil')->assertOk()->assertViewIs('public.profile')
            ->assertSeeText('Profil sekolah')->assertDontSeeText('Pratinjau Blade dengan data demo');

        $previewDirectory = str_replace('\\', '/', base_path('tools')).'/';
        self::assertSame([], array_values(array_filter(get_included_files(), static fn (string $file): bool =>
            str_starts_with(str_replace('\\', '/', $file), $previewDirectory)
        )), 'Aplikasi utama tidak boleh memuat kode renderer atau fixture pratinjau.');
    }
}