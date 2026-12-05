<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AdminSiteSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private User $operator;
    private string $settingsPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->settingsPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'site-settings-'.bin2hex(random_bytes(6)).'.json';
        config(['site.settings_path' => $this->settingsPath]);

        $this->operator = new User(['name' => 'Operator uji situs', 'email' => 'situs-'.bin2hex(random_bytes(6)).'@example.test', 'password' => 'sandi-operator-uji']);
        $this->operator->is_operator = true;
        $this->operator->saveOrFail();
    }

    protected function tearDown(): void
    {
        @unlink($this->settingsPath);

        parent::tearDown();
    }

    private function payload(array $override = []): array
    {
        return $override + [
            'history' => 'Sejarah demo SMA Negeri 9 Takalar.',
            'vision' => 'Visi demo sekolah',
            'missions' => "Misi demo pertama\n\n  Misi demo kedua  ",
            'principal' => 'Kepala Sekolah Demo',
            'npsn' => '40312345',
            'accreditation' => 'A',
            'address' => 'Jalan Demo No. 9, Takalar',
            'phone' => '(0418) 123-456',
            'email' => 'demo@sman9takalar.test',
            'office_hours' => 'Senin-Jumat, 07.30-15.00 WITA',
            'map_url' => 'https://maps.example.test/sman9',
            'admission_url' => 'https://spmb.example.test/daftar',
            'admission_requirements' => 'Syarat demo pendaftaran',
            'admission_schedule' => ['1-10 Juni demo', '11-15 Juni demo', '20 Juni demo', '21-25 Juni demo'],
            'stats' => ['812', '54', '11', '24', '15'],
        ];
    }

    private function teacher(): User
    {
        $teacher = User::create(['name' => 'Guru uji situs', 'email' => 'guru-situs-'.bin2hex(random_bytes(6)).'@example.test', 'password' => 'sandi-guru-uji']);
        DB::table('user_permissions')->insert(['user_id' => $teacher->id, 'permission' => 'manage-attendance']);

        return $teacher;
    }

    public function test_operator_saves_public_site_content_and_visitors_see_it(): void
    {
        $this->actingAs($this->operator, 'web')->get(route('admin.situs.edit'))->assertOk()->assertSee('Situs publik');

        $this->put(route('admin.situs.update'), $this->payload())
            ->assertRedirectToRoute('admin.situs.edit')
            ->assertSessionHas('success');

        $saved = json_decode(file_get_contents($this->settingsPath), true);
        $this->assertSame(['Misi demo pertama', 'Misi demo kedua'], $saved['missions']);
        $this->assertSame('1-10 Juni demo', $saved['admission_schedule']['Pendaftaran']);

        auth('web')->logout();
        $this->get(route('public.profil'))->assertOk()->assertSee('Visi demo sekolah')->assertSee('Misi demo kedua')->assertSee('40312345')->assertSee('Kepala Sekolah Demo');
        $this->get(route('public.kontak'))->assertOk()->assertSee('Jalan Demo No. 9, Takalar')->assertSee('demo@sman9takalar.test');
        $this->get(route('public.penerimaan'))->assertOk()->assertSee('11-15 Juni demo')->assertSee('https://spmb.example.test/daftar');
        $this->get(route('public.home'))->assertOk()->assertSee('812');
    }

    public function test_saved_settings_are_applied_on_the_next_boot(): void
    {
        file_put_contents($this->settingsPath, json_encode(['vision' => 'Visi dari berkas', 'stats' => [1 => '77']]));

        SiteSettings::apply();

        $this->assertSame('Visi dari berkas', config('site.vision'));
        $this->assertSame('77', config('site.stats.1.value'));
        $this->assertSame('Guru', config('site.stats.1.label'));
    }

    public function test_invalid_input_is_rejected_without_writing_settings(): void
    {
        $this->actingAs($this->operator, 'web')
            ->from(route('admin.situs.edit'))
            ->put(route('admin.situs.update'), $this->payload(['map_url' => 'javascript:alert(1)', 'npsn' => '12ab', 'phone' => '<b>0418</b>']))
            ->assertRedirectToRoute('admin.situs.edit')
            ->assertSessionHasErrors(['map_url', 'npsn', 'phone']);

        $this->assertFileDoesNotExist($this->settingsPath);
    }

    public function test_only_operators_can_open_or_save_site_settings(): void
    {
        $this->get(route('admin.situs.edit'))->assertRedirectToRoute('admin.login');
        $this->put(route('admin.situs.update'), $this->payload())->assertRedirectToRoute('admin.login');

        $this->actingAs($this->teacher(), 'web');
        $this->get(route('admin.situs.edit'))->assertForbidden();
        $this->put(route('admin.situs.update'), $this->payload())->assertForbidden();

        $this->assertFileDoesNotExist($this->settingsPath);
    }

    public function test_operator_bar_appears_on_public_pages_only_for_operators(): void
    {
        $this->get(route('public.profil'))->assertOk()->assertDontSee('Mode operator');

        $this->actingAs($this->teacher(), 'web')->get(route('public.profil'))->assertOk()->assertDontSee('Mode operator');

        $this->actingAs($this->operator, 'web');
        $this->get(route('public.profil'))->assertOk()->assertSee('Mode operator')->assertSee(route('admin.situs.edit').'#profil', false);
        $this->get(route('public.pengumuman'))->assertOk()->assertSee(route('admin.publikasi.index', ['type' => 'announcement']), false);
    }

    public function test_operator_bar_links_a_publication_page_to_its_edit_form(): void
    {
        $item = $this->operator->publications()->make(['title' => 'Pengumuman demo bar operator', 'body' => 'Isi demo']);
        $item->type = Publication::TYPE_ANNOUNCEMENT;
        $item->slug = 'pengumuman-demo-bar-'.bin2hex(random_bytes(4));
        $item->status = Publication::STATUS_PUBLISHED;
        $item->published_at = now()->subMinute();
        $item->saveOrFail();

        $this->actingAs($this->operator, 'web')
            ->get(route('public.pengumuman.show', $item->slug))
            ->assertOk()
            ->assertSee(route('admin.publikasi.edit', $item->id), false);
    }
}
