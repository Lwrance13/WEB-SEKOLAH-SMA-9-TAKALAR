<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InternalAdmissionsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admissions.enabled' => true]);
    }

    private function payload(): array
    {
        return ['name' => 'Calon Demo', 'previous_school' => 'Sekolah Asal Demo', 'email' => 'calon@example.test'];
    }

    private function operator(bool $setup): User
    {
        $user = new User(['name' => 'Petugas Demo', 'email' => bin2hex(random_bytes(6)).'@example.test', 'password' => bin2hex(random_bytes(16))]);
        $user->is_operator = ! $setup;
        $user->saveOrFail();
        if ($setup) {
            DB::table('user_permissions')->insert(['user_id' => $user->id, 'permission' => 'manage-school-data']);
        }
        return $user;
    }

    public function test_applicant_can_submit_get_one_private_code_and_check_only_the_status(): void
    {
        $this->get('/penerimaan')->assertOk()->assertSee(route('public.penerimaan.form'))->assertSee(route('public.penerimaan.status'))
            ->assertSee(route('admin.pendaftaran.index'))->assertDontSeeText('Belum tersedia');
        $this->get('/penerimaan/daftar')->assertOk()->assertSeeText('Asal sekolah');
        $this->post('/penerimaan/daftar', $this->payload() + ['status' => 'accepted', 'reviewed_by' => 100])
            ->assertRedirectToRoute('public.penerimaan.receipt');
        $code = session('admission_code');
        self::assertMatchesRegularExpression('/^[A-F0-9]{8}(-[A-F0-9]{8}){3}$/', $code);
        $row = DB::table('school_applications')->where('name', 'Calon Demo')->sole();
        self::assertSame(hash('sha256', str_replace('-', '', $code)), $row->code_hash);
        self::assertSame('pending', $row->status);
        self::assertNull($row->reviewed_by);
        self::assertNotSame($this->payload()['email'], $row->email);
        $receipt = $this->get('/penerimaan/bukti')->assertOk()->assertSeeText($code);
        self::assertTrue($receipt->headers->hasCacheControlDirective('no-store'));
        $this->get('/penerimaan/bukti')->assertRedirectToRoute('public.penerimaan.status');
        $this->app['session']->flush(); // Kode juga bisa dipakai dari sesi baru.
        $result = $this->post('/penerimaan/status', ['code' => strtolower($code)])->assertOk()->assertSeeText('Menunggu pemeriksaan')
            ->assertDontSee($code)->assertDontSee($row->name)->assertDontSee($this->payload()['email'])->assertDontSee($row->previous_school);
        self::assertTrue($result->headers->hasCacheControlDirective('no-store'));
        $this->post('/penerimaan/status', ['code' => (string) $row->id])->assertSeeText('Kode tidak ditemukan')->assertDontSee($row->name);
        $this->get('/penerimaan/status?code='.urlencode($code))->assertDontSeeText('Menunggu pemeriksaan');
    }

    public function test_invalid_form_stores_nothing_and_lookup_is_rate_limited(): void
    {
        $before = DB::table('school_applications')->count();
        $this->from('/penerimaan/daftar')->post('/penerimaan/daftar', ['name' => '', 'email' => 'x'])
            ->assertSessionHasErrors(['name', 'previous_school', 'email']);
        $this->assertDatabaseCount('school_applications', $before);
        for ($i = 0; $i < 10; $i++) {
            $this->post('/penerimaan/status', ['code' => 'tidak-ada'])->assertOk();
        }
        $this->post('/penerimaan/status', ['code' => 'tidak-ada'])->assertTooManyRequests();
    }

    public function test_setup_operator_can_decide_once_and_applicant_sees_the_decision(): void
    {
        $this->post('/penerimaan/daftar', $this->payload())->assertRedirect();
        $code = session('admission_code');
        $id = DB::table('school_applications')->where('code_hash', hash('sha256', str_replace('-', '', $code)))->value('id');
        $path = '/admin/pendaftaran/'.$id;
        $this->get($path)->assertRedirectToRoute('admin.login');
        $publisher = $this->operator(false);
        $this->actingAs($publisher)->get('/admin/pendaftaran')->assertForbidden();
        $this->patch($path, ['status' => 'accepted'])->assertForbidden();
        $teacher = User::create(['name' => 'Guru Demo', 'email' => 'guru-adm@example.test', 'password' => bin2hex(random_bytes(16))]);
        DB::table('user_permissions')->insert(['user_id' => $teacher->id, 'permission' => 'manage-attendance']);
        $this->actingAs($teacher)->get($path)->assertForbidden();
        $this->patch($path, ['status' => 'accepted'])->assertForbidden();

        $staff = $this->operator(true);
        $this->actingAs($staff)->get('/admin/kelas')->assertOk()->assertSee(route('admin.pendaftaran.index'));
        $this->get('/admin/pendaftaran')->assertOk()->assertSee($path)->assertSeeText('Calon Demo');
        $this->get($path)->assertOk()->assertSeeText($this->payload()['email']);
        $this->patch($path, ['status' => 'unknown'])->assertSessionHasErrors('status');
        $this->patch($path, ['status' => 'accepted'])->assertRedirect($path)->assertSessionHas('success');
        $this->patch($path, ['status' => 'declined'])->assertSessionHas('error');
        $this->assertDatabaseHas('school_applications', ['id' => $id, 'status' => 'accepted', 'reviewed_by' => $staff->id]);
        $this->post(route('admin.logout'));
        $this->post('/penerimaan/status', ['code' => $code])->assertOk()->assertSeeText('Diterima')->assertDontSeeText('Calon Demo');
    }

    public function test_declined_status_shows_no_applicant_details_and_does_not_enrol_a_student(): void
    {
        $students = DB::table('students')->count();
        $this->post('/penerimaan/daftar', $this->payload())->assertRedirect();
        $code = session('admission_code');
        $id = DB::table('school_applications')->where('code_hash', hash('sha256', str_replace('-', '', $code)))->value('id');
        $this->actingAs($this->operator(true))->patch('/admin/pendaftaran/'.$id, ['status' => 'declined'])->assertSessionHas('success');
        $this->post(route('admin.logout'));
        $this->post('/penerimaan/status', ['code' => $code])->assertSeeText('Tidak diterima')->assertDontSee($this->payload()['name'])
            ->assertDontSee($this->payload()['email']);
        $this->assertDatabaseCount('students', $students);
    }

    public function test_disabled_feature_preserves_external_mode_and_blocks_internal_requests(): void
    {
        config(['admissions.enabled' => false, 'site.admission_url' => 'https://example.test/resmi']);
        $this->get('/penerimaan')->assertOk()->assertSee('https://example.test/resmi')->assertDontSee('/penerimaan/daftar');
        $this->get('/penerimaan/daftar')->assertNotFound();
        $this->post('/penerimaan/daftar', $this->payload())->assertNotFound();
        $this->post('/penerimaan/status', ['code' => 'kode'])->assertNotFound();
        $this->actingAs($this->operator(true))->get('/admin/pendaftaran')->assertNotFound();
    }
}