<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BannerHutRiController;
use App\Models\Akun;
use App\Models\BannerHutRi;
use App\Models\LogoHutRi;
use App\Models\Periode;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\Warga;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class BannerHutRiTest extends TestCase
{
    use DatabaseTransactions;

    private Akun $adminAkun;
    private Akun $panitiaAkun;
    private Akun $wargaAkun;
    private Periode $periode;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['nama_role' => 'Admin']);
        $panitiaRole = Role::firstOrCreate(['nama_role' => 'Panitia']);
        $wargaRole = Role::firstOrCreate(['nama_role' => 'Warga']);

        $rw = Rw::firstOrCreate(['nomor_rw' => '91'], ['nama_rw' => 'RW 91']);
        $rt = Rt::firstOrCreate(['id_rw' => $rw->id_rw, 'nomor_rt' => '91'], ['nama_rt' => 'RT 91']);

        $w1 = Warga::firstOrCreate(['nik' => '9100000000000001'], ['id_rt' => $rt->id_rt, 'nama' => 'Admin Banner', 'jenis_kelamin' => 'L', 'status' => 'Aktif']);
        $w2 = Warga::firstOrCreate(['nik' => '9100000000000002'], ['id_rt' => $rt->id_rt, 'nama' => 'Panitia Banner', 'jenis_kelamin' => 'L', 'status' => 'Aktif']);
        $w3 = Warga::firstOrCreate(['nik' => '9100000000000003'], ['id_rt' => $rt->id_rt, 'nama' => 'Warga Banner', 'jenis_kelamin' => 'P', 'status' => 'Aktif']);

        $this->adminAkun = Akun::firstOrCreate(['username' => 'admin-banner-hut'], ['id_warga' => $w1->id_warga, 'id_role' => $adminRole->id_role, 'password' => Hash::make('secret123'), 'status' => 'Aktif']);
        $this->panitiaAkun = Akun::firstOrCreate(['username' => 'panitia-banner-hut'], ['id_warga' => $w2->id_warga, 'id_role' => $panitiaRole->id_role, 'password' => Hash::make('secret123'), 'status' => 'Aktif']);
        $this->wargaAkun = Akun::firstOrCreate(['username' => 'warga-banner-hut'], ['id_warga' => $w3->id_warga, 'id_role' => $wargaRole->id_role, 'password' => Hash::make('secret123'), 'status' => 'Aktif']);

        $this->periode = Periode::create([
            'tahun' => 2093,
            'nama_kegiatan' => 'Semarak HUT RI ke-148',
            'deskripsi' => 'Periode uji banner',
            'status' => 'Aktif',
        ]);
    }

    private function mockCloudinaryOnController(string $returnUrl = 'https://res.cloudinary.com/demo/image/upload/v1700000000/pad/banner-hut-ri/banner.png'): void
    {
        $mock = Mockery::mock(BannerHutRiController::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $mock->shouldReceive('uploadToCloudinary')->andReturn([
            'secure_url' => $returnUrl,
            'public_id' => 'pad/banner-hut-ri/banner',
        ]);
        $mock->shouldReceive('deleteCloudinaryImageByUrl')->andReturnNull();
        $mock->shouldReceive('destroyCloudinaryByPublicId')->andReturnNull();

        $this->app->instance(BannerHutRiController::class, $mock);
    }

    public function test_only_admin_can_manage_banner_while_active_endpoint_is_public(): void
    {
        $this->getJson('/api/banner-hut-ri/aktif')->assertOk()->assertJsonPath('success', true);

        $this->getJson('/api/admin/banner-hut-ri')->assertUnauthorized();
        $this->postJson('/api/admin/banner-hut-ri', [])->assertUnauthorized();

        Sanctum::actingAs($this->panitiaAkun);
        $this->getJson('/api/admin/banner-hut-ri')->assertForbidden();
        $this->postJson('/api/admin/banner-hut-ri', [])->assertForbidden();

        Sanctum::actingAs($this->wargaAkun);
        $this->getJson('/api/admin/banner-hut-ri')->assertForbidden();
    }

    public function test_admin_can_crud_banner_with_cloudinary_and_reuse_logo_hut_ri(): void
    {
        $this->mockCloudinaryOnController('https://res.cloudinary.com/demo/image/upload/v1700000000/pad/banner-hut-ri/banner-2093.png');
        Sanctum::actingAs($this->adminAkun);

        // 1. Tambah banner baru dengan upload gambar Cloudinary dan relasi periode
        $create = $this->post('/api/admin/banner-hut-ri', [
            'id_periode' => $this->periode->id_periode,
            'judul' => 'Semarak HUT RI ke-148',
            'deskripsi' => 'Bersama Membangun RW 05',
            'tanggal_pelaksanaan' => '2093-08-17',
            'gambar' => UploadedFile::fake()->image('banner-2093.png', 1200, 400),
            'status' => 'Aktif',
        ], ['Accept' => 'application/json']);

        $create->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.tahun', 2093)
            ->assertJsonPath('data.judul', 'Semarak HUT RI ke-148')
            ->assertJsonPath('data.tanggal_pelaksanaan', '2093-08-17')
            ->assertJsonPath('data.status', 'Aktif')
            ->assertJsonPath('data.gambar_url', 'https://res.cloudinary.com/demo/image/upload/v1700000000/pad/banner-hut-ri/banner-2093.png');

        $idBannerAktif = $create->json('data.id_banner');

        // 2. Tambah banner kedua memanfaatkan id_logo dari LogoHutRi tanpa upload duplikat
        $logo = LogoHutRi::create([
            'tahun' => 2094,
            'nama_logo' => 'Logo HUT RI 2094',
            'gambar' => 'https://res.cloudinary.com/demo/image/upload/v1700000000/pad/logo-hut-ri/2094.png',
            'status' => 'Nonaktif',
        ]);

        $createLinked = $this->postJson('/api/admin/banner-hut-ri', [
            'id_logo' => $logo->id_logo,
            'tahun' => 2094,
            'judul' => 'Banner HUT RI 2094',
            'deskripsi' => 'Tagline 2094',
            'tanggal_pelaksanaan' => '2094-08-17',
            'status' => 'Nonaktif',
        ]);

        $createLinked->assertCreated()
            ->assertJsonPath('data.id_logo', $logo->id_logo)
            ->assertJsonPath('data.gambar_url', $logo->gambar);

        $idBannerNonaktif = $createLinked->json('data.id_banner');

        // 3. Daftar & detail
        $this->getJson('/api/admin/banner-hut-ri?search=148')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson("/api/admin/banner-hut-ri/{$idBannerAktif}")
            ->assertOk()
            ->assertJsonPath('data.id_banner', $idBannerAktif);

        // 4. Update seluruh konten banner
        $this->putJson("/api/admin/banner-hut-ri/{$idBannerNonaktif}", [
            'judul' => 'Banner HUT RI 2094 (Revisi)',
            'deskripsi' => 'Tagline Revisi',
            'tanggal_pelaksanaan' => '2094-08-18',
        ])
            ->assertOk()
            ->assertJsonPath('data.judul', 'Banner HUT RI 2094 (Revisi)')
            ->assertJsonPath('data.tanggal_pelaksanaan', '2094-08-18');

        // 5. Validasi keamanan hapus: banner Aktif tidak boleh dihapus (422)
        $this->deleteJson("/api/admin/banner-hut-ri/{$idBannerAktif}")
            ->assertUnprocessable();

        // Banner Nonaktif boleh dihapus (200)
        $this->deleteJson("/api/admin/banner-hut-ri/{$idBannerNonaktif}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('banner_hut_ri', ['id_banner' => $idBannerNonaktif]);
    }

    public function test_activating_banner_deactivates_previous_and_updates_public_and_beranda(): void
    {
        Sanctum::actingAs($this->adminAkun);

        $banner1 = BannerHutRi::create([
            'id_periode' => $this->periode->id_periode,
            'tahun' => 2093,
            'judul' => 'Banner Pertama',
            'deskripsi' => 'Tagline Pertama',
            'tanggal_pelaksanaan' => '2093-08-17',
            'gambar' => 'https://res.cloudinary.com/demo/image/upload/v1/pad/banner-hut-ri/b1.png',
            'status' => 'Aktif',
        ]);

        $banner2 = BannerHutRi::create([
            'tahun' => 2094,
            'judul' => 'Banner Kedua',
            'deskripsi' => 'Tagline Kedua',
            'tanggal_pelaksanaan' => '2094-08-17',
            'gambar' => 'https://res.cloudinary.com/demo/image/upload/v1/pad/banner-hut-ri/b2.png',
            'status' => 'Nonaktif',
        ]);

        $this->patchJson("/api/admin/banner-hut-ri/{$banner2->id_banner}/aktif")
            ->assertOk()
            ->assertJsonPath('data.status', 'Aktif');

        $this->assertDatabaseHas('banner_hut_ri', [
            'id_banner' => $banner1->id_banner,
            'status' => 'Nonaktif',
        ]);

        $this->assertSame(1, BannerHutRi::where('status', 'Aktif')->count());

        // Endpoint publik mengembalikan banner2
        $this->getJson('/api/banner-hut-ri/aktif')
            ->assertOk()
            ->assertJsonPath('data.id_banner', $banner2->id_banner)
            ->assertJsonPath('data.judul', 'Banner Kedua')
            ->assertJsonPath('data.tanggal_pelaksanaan', '2094-08-17');

        // Endpoint Beranda tetap kompatibel dan menampilkan banner aktif
        $this->getJson('/api/beranda')
            ->assertOk()
            ->assertJsonPath('data.banner.id_banner', $banner2->id_banner)
            ->assertJsonPath('data.banner.judul', 'Banner Kedua')
            ->assertJsonPath('data.banner.tanggal_pelaksanaan', '2094-08-17')
            ->assertJsonPath('data.banner.logo', 'https://res.cloudinary.com/demo/image/upload/v1/pad/banner-hut-ri/b2.png');
    }

    public function test_validates_date_and_year_consistency(): void
    {
        Sanctum::actingAs($this->adminAkun);

        // Tahun pada tanggal_pelaksanaan tidak sama dengan tahun banner -> 422
        $this->postJson('/api/admin/banner-hut-ri', [
            'tahun' => 2093,
            'judul' => 'Banner Salah Tanggal',
            'tanggal_pelaksanaan' => '2094-08-17',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tanggal_pelaksanaan']);

        // Tahun tidak sesuai dengan tahun periode yang dipilih -> 422
        $this->postJson('/api/admin/banner-hut-ri', [
            'id_periode' => $this->periode->id_periode,
            'tahun' => 2099,
            'judul' => 'Banner Salah Periode',
            'tanggal_pelaksanaan' => '2099-08-17',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tahun']);
    }
}
