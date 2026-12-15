<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\IuranController;
use App\Models\Akun;
use App\Models\Iuran;
use App\Models\Pembayaran;
use App\Models\Periode;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\TagihanIuran;
use App\Models\Warga;
use App\Models\WhatsappNotificationLog;
use App\Models\WhatsappTemplate;
use App\Services\PaymentConfirmationWhatsAppService;
use App\Services\WhatsappTemplateService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FlexibleIuranPaymentTest extends TestCase
{
    use DatabaseTransactions;

    private Akun $adminAkun;
    private Akun $panitiaAkun;
    private Akun $wargaAkun;
    private Warga $warga;
    private Akun $otherWargaAkun;
    private Periode $periode;
    private TagihanIuran $tagihan;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['nama_role' => 'Admin']);
        $panitiaRole = Role::firstOrCreate(['nama_role' => 'Panitia']);
        $wargaRole = Role::firstOrCreate(['nama_role' => 'Warga']);

        $rw = Rw::firstOrCreate(['nomor_rw' => '97'], ['nama_rw' => 'RW 97']);
        $rt = Rt::firstOrCreate(['id_rw' => $rw->id_rw, 'nomor_rt' => '97'], ['nama_rt' => 'RT 97']);

        $adminWarga = Warga::create([
            'id_rt' => $rt->id_rt,
            'nik' => '9700000000000001',
            'nama' => 'Admin Uji Fleksibel',
            'no_hp' => '081200009701',
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
        ]);
        $this->adminAkun = Akun::create([
            'id_warga' => $adminWarga->id_warga,
            'id_role' => $adminRole->id_role,
            'username' => 'admin.flex.' . uniqid(),
            'password' => Hash::make('secret123'),
            'status' => 'Aktif',
        ]);

        $panitiaWarga = Warga::create([
            'id_rt' => $rt->id_rt,
            'nik' => '9700000000000002',
            'nama' => 'Panitia Uji Fleksibel',
            'no_hp' => '081200009702',
            'jenis_kelamin' => 'P',
            'status' => 'Aktif',
        ]);
        $this->panitiaAkun = Akun::create([
            'id_warga' => $panitiaWarga->id_warga,
            'id_role' => $panitiaRole->id_role,
            'username' => 'panitia.flex.' . uniqid(),
            'password' => Hash::make('secret123'),
            'status' => 'Aktif',
        ]);

        $this->warga = Warga::create([
            'id_rt' => $rt->id_rt,
            'nik' => '9700000000000003',
            'nama' => 'Ahmad Fauzi Uji',
            'no_hp' => '081200009703',
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
        ]);
        $this->wargaAkun = Akun::create([
            'id_warga' => $this->warga->id_warga,
            'id_role' => $wargaRole->id_role,
            'username' => 'warga.flex.' . uniqid(),
            'password' => Hash::make('secret123'),
            'status' => 'Aktif',
        ]);

        $otherWarga = Warga::create([
            'id_rt' => $rt->id_rt,
            'nik' => '9700000000000004',
            'nama' => 'Warga Lain Uji',
            'no_hp' => '081200009704',
            'jenis_kelamin' => 'P',
            'status' => 'Aktif',
        ]);
        $this->otherWargaAkun = Akun::create([
            'id_warga' => $otherWarga->id_warga,
            'id_role' => $wargaRole->id_role,
            'username' => 'other.flex.' . uniqid(),
            'password' => Hash::make('secret123'),
            'status' => 'Aktif',
        ]);

        Periode::where('status', 'Aktif')->update(['status' => 'Selesai']);
        $this->periode = Periode::create([
            'tahun' => 2097,
            'nama_kegiatan' => 'HUT RI Ke-81 Uji Fleksibel',
            'tanggal_mulai' => '2026-08-01',
            'tanggal_selesai' => '2026-08-31',
            'status' => 'Aktif',
        ]);

        $this->tagihan = TagihanIuran::create([
            'id_periode' => $this->periode->id_periode,
            'nama_tagihan' => 'Iuran Kebersihan & Lomba HUT RI ke-81',
            'nominal' => 75000,
            'jatuh_tempo' => '2026-08-10',
            'target' => 'Tertentu',
            'is_aktif' => true,
            'created_by' => $this->adminAkun->id_akun,
        ]);

        $this->mockCloudinaryUpload();
        $this->configureWhatsApp();
    }

    private function mockCloudinaryUpload(): void
    {
        $this->app->bind(IuranController::class, function ($app) {
            return new class($app->make(PaymentConfirmationWhatsAppService::class)) extends IuranController {
                protected function uploadBuktiBayar(string $realPath): array
                {
                    return [
                        'public_id' => 'pad/bukti-pembayaran/test-bukti-' . uniqid(),
                        'secure_url' => 'https://res.cloudinary.com/demo/image/authenticated/v1/pad/bukti-pembayaran/test.jpg',
                        'format' => 'jpg',
                    ];
                }
            };
        });
    }

    private function configureWhatsApp(array $overrides = []): void
    {
        Config::set('services.whatsapp', array_merge([
            'enabled' => true,
            'provider' => 'fonnte',
            'api_url' => 'https://api.fonnte.com/send',
            'token' => 'fake-fonnte-token',
            'timeout' => 15,
            'test_mode' => false,
            'test_number' => null,
        ], $overrides));

        $def = app(WhatsappTemplateService::class)->definitions()[WhatsappTemplateService::KEY_PAYMENT_CONFIRMED];
        WhatsappTemplate::updateOrCreate(
            ['key' => WhatsappTemplateService::KEY_PAYMENT_CONFIRMED],
            [
                'title' => $def['title'],
                'body' => $def['body'],
                'description' => $def['description'],
                'is_active' => true,
            ]
        );
    }

    private function createIuranForWarga(?Warga $targetWarga = null, float $nominal = 75000): Iuran
    {
        $warga = $targetWarga ?? $this->warga;

        return Iuran::create([
            'id_tagihan' => $this->tagihan->id_tagihan,
            'id_warga' => $warga->id_warga,
            'id_periode' => $this->periode->id_periode,
            'nama_iuran' => $this->tagihan->nama_tagihan,
            'nominal' => $nominal,
            'jatuh_tempo' => '2026-08-10',
            'status' => 'Belum Bayar',
            'is_aktif' => true,
        ]);
    }

    private function fakeBuktiFile(): UploadedFile
    {
        return UploadedFile::fake()->image('bukti.jpg', 300, 300);
    }

    public function test_1_exact_payment_75000_succeeds_with_zero_sumbangan_and_clean_whatsapp(): void
    {
        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => true,
                'detail' => 'success! message in queue',
                'process' => 'pending',
            ], 200),
        ]);

        $iuran = $this->createIuranForWarga();
        Sanctum::actingAs($this->wargaAkun);

        $response = $this->post("/api/warga/iuran/{$iuran->id_iuran}/pembayaran", [
            'metode' => 'QRIS',
            'nominal' => 75000,
            'bukti_bayar' => $this->fakeBuktiFile(),
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.nominal', '75000.00')
            ->assertJsonPath('data.nominal_tagihan', '75000.00')
            ->assertJsonPath('data.kelebihan_bayar', '0.00')
            ->assertJsonPath('data.nominal_sumbangan', '0.00');

        $idPembayaran = $response->json('data.id_pembayaran');
        Sanctum::actingAs($this->adminAkun);
        $this->patchJson("/api/manajemen/pembayaran/{$idPembayaran}/verifikasi", [
            'keputusan' => 'Diterima',
        ])->assertOk()
            ->assertJsonPath('data.nominal_sumbangan', '0.00');

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return str_contains($request['message'], "Tagihan: Rp75.000\nPembayaran: Rp75.000\nStatus iuran: Sudah Bayar")
                && !str_contains($request['message'], 'Rp75.000-')
                && !str_contains($request['message'], 'Sumbangan sukarela');
        });
    }

    public function test_2_and_4_overpayments_automatically_record_sumbangan_without_consent(): void
    {
        Sanctum::actingAs($this->wargaAkun);

        $cases = [
            [80000, '80000.00', '5000.00'],
            [100000, '100000.00', '25000.00'],
            [125000, '125000.00', '50000.00'],
        ];

        foreach ($cases as [$nominalInput, $expectedNominal, $expectedSumbangan]) {
            $iuran = $this->createIuranForWarga();
            $response = $this->post("/api/warga/iuran/{$iuran->id_iuran}/pembayaran", [
                'metode' => 'QRIS',
                'nominal' => $nominalInput,
                'bukti_bayar' => $this->fakeBuktiFile(),
            ], ['Accept' => 'application/json']);

            $response->assertCreated()
                ->assertJsonPath('data.nominal', $expectedNominal)
                ->assertJsonPath('data.nominal_tagihan', '75000.00')
                ->assertJsonPath('data.kelebihan_bayar', $expectedSumbangan)
                ->assertJsonPath('data.nominal_sumbangan', $expectedSumbangan);
        }
    }

    public function test_3_underpayment_50000_is_rejected_with_http_422(): void
    {
        $iuran = $this->createIuranForWarga();
        Sanctum::actingAs($this->wargaAkun);

        $response = $this->post("/api/warga/iuran/{$iuran->id_iuran}/pembayaran", [
            'metode' => 'Transfer BCA',
            'nominal' => 50000,
            'bukti_bayar' => $this->fakeBuktiFile(),
        ], ['Accept' => 'application/json']);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame(0, Pembayaran::where('id_iuran', $iuran->id_iuran)->count());
    }

    public function test_backend_ignores_tampered_kelebihan_tagihan_and_sumbangan_from_request(): void
    {
        $iuran = $this->createIuranForWarga();
        Sanctum::actingAs($this->wargaAkun);

        $response = $this->post("/api/warga/iuran/{$iuran->id_iuran}/pembayaran", [
            'metode' => 'QRIS',
            'nominal' => 100000,
            'nominal_tagihan' => 1000,
            'kelebihan_bayar' => 999999,
            'nominal_sumbangan' => 0,
            'bukti_bayar' => $this->fakeBuktiFile(),
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.nominal', '100000.00')
            ->assertJsonPath('data.nominal_tagihan', '75000.00')
            ->assertJsonPath('data.kelebihan_bayar', '25000.00')
            ->assertJsonPath('data.nominal_sumbangan', '25000.00');
    }

    public function test_5_admin_correction_recalculates_sumbangan_automatically(): void
    {
        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => true,
                'detail' => 'success! message in queue',
                'process' => 'pending',
            ], 200),
        ]);

        $iuran = $this->createIuranForWarga();
        $pembayaran = Pembayaran::create([
            'id_iuran' => $iuran->id_iuran,
            'tanggal_bayar' => now(),
            'nominal' => 100000,
            'nominal_tagihan' => 75000,
            'kelebihan_bayar' => 25000,
            'nominal_sumbangan' => 25000,
            'metode' => 'Transfer BCA',
            'status_verifikasi' => 'Menunggu',
        ]);

        Sanctum::actingAs($this->adminAkun);
        $response = $this->patchJson("/api/manajemen/pembayaran/{$pembayaran->id_pembayaran}/verifikasi", [
            'keputusan' => 'Diterima',
            'nominal_aktual' => 120000,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.nominal', '120000.00')
            ->assertJsonPath('data.nominal_tagihan', '75000.00')
            ->assertJsonPath('data.kelebihan_bayar', '45000.00')
            ->assertJsonPath('data.nominal_sumbangan', '45000.00')
            ->assertJsonPath('data.status_iuran', 'Sudah Bayar');

        Http::assertSent(function ($request) {
            return str_contains(
                $request['message'],
                "Tagihan: Rp75.000\nPembayaran: Rp120.000\nSumbangan sukarela: Rp45.000"
            );
        });
    }

    public function test_6_and_7_rejected_payment_not_counted_as_sumbangan_and_admin_panitia_work(): void
    {
        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => true,
                'detail' => 'success! message in queue',
                'process' => 'pending',
            ], 200),
        ]);

        // Admin menolak pembayaran berlebih -> tidak menjadi sumbangan sah dan iuran tetap Belum Bayar.
        $iuranAdminReject = $this->createIuranForWarga($this->warga);
        $pReject = Pembayaran::create([
            'id_iuran' => $iuranAdminReject->id_iuran,
            'tanggal_bayar' => now(),
            'nominal' => 100000,
            'nominal_tagihan' => 75000,
            'kelebihan_bayar' => 25000,
            'nominal_sumbangan' => 25000,
            'metode' => 'QRIS',
            'status_verifikasi' => 'Menunggu',
        ]);

        Sanctum::actingAs($this->adminAkun);
        $this->patchJson("/api/manajemen/pembayaran/{$pReject->id_pembayaran}/verifikasi", [
            'keputusan' => 'Ditolak',
        ])->assertOk()
            ->assertJsonPath('data.status_verifikasi', 'Ditolak')
            ->assertJsonPath('data.status_iuran', 'Belum Bayar')
            ->assertJsonPath('data.nominal_sumbangan', '0.00');

        $this->assertSame('Belum Bayar', $iuranAdminReject->fresh()->status);
        $this->assertSame('0.00', $pReject->fresh()->nominal_sumbangan);

        // Pastikan histori manajemen tidak menampilkan sumbangan diterima untuk pembayaran ditolak.
        $this->getJson('/api/manajemen/iuran/histori?id_periode=' . $this->periode->id_periode)
            ->assertOk()
            ->assertJsonPath('data.data.0.nominal_sumbangan', '0.00')
            ->assertJsonPath('data.data.0.riwayat_pembayaran.0.nominal_sumbangan', '0.00');

        // Panitia menerima pembayaran lebih -> otomatis tercatat sebagai sumbangan dan WA terkirim.
        $iuranPanitiaAccept = $this->createIuranForWarga($this->otherWargaAkun->warga);
        $pAccept = Pembayaran::create([
            'id_iuran' => $iuranPanitiaAccept->id_iuran,
            'tanggal_bayar' => now(),
            'nominal' => 100000,
            'nominal_tagihan' => 75000,
            'kelebihan_bayar' => 25000,
            'nominal_sumbangan' => 25000,
            'metode' => 'Transfer BCA',
            'status_verifikasi' => 'Menunggu',
        ]);

        Sanctum::actingAs($this->panitiaAkun);
        $this->patchJson("/api/manajemen/pembayaran/{$pAccept->id_pembayaran}/verifikasi", [
            'keputusan' => 'Diterima',
        ])->assertOk()
            ->assertJsonPath('data.status_iuran', 'Sudah Bayar')
            ->assertJsonPath('data.nominal_sumbangan', '25000.00');

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return str_contains(
                $request['message'],
                "Tagihan: Rp75.000\nPembayaran: Rp100.000\nSumbangan sukarela: Rp25.000"
            );
        });
    }

    public function test_8_legacy_payment_confirmed_db_template_does_not_break_new_format(): void
    {
        // Simulasikan database existing yang masih menyimpan template payment_confirmed versi lama.
        WhatsappTemplate::where('key', WhatsappTemplateService::KEY_PAYMENT_CONFIRMED)->update([
            'body' => "Halo Bapak/Ibu {nama},\n\nNominal: Rp{nominal}\nStatus iuran: Sudah Bayar\nWaktu verifikasi: {waktu}",
        ]);

        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => true,
                'detail' => 'success! message in queue',
                'process' => 'pending',
            ], 200),
        ]);

        $iuran = $this->createIuranForWarga();
        $pembayaran = Pembayaran::create([
            'id_iuran' => $iuran->id_iuran,
            'tanggal_bayar' => now(),
            'nominal' => 100000,
            'nominal_tagihan' => 75000,
            'kelebihan_bayar' => 25000,
            'nominal_sumbangan' => 25000,
            'metode' => 'QRIS',
            'status_verifikasi' => 'Menunggu',
        ]);

        Sanctum::actingAs($this->adminAkun);
        $this->patchJson("/api/manajemen/pembayaran/{$pembayaran->id_pembayaran}/verifikasi", [
            'keputusan' => 'Diterima',
        ])->assertOk();

        Http::assertSent(function ($request) {
            return str_contains(
                $request['message'],
                "Tagihan: Rp75.000\nPembayaran: Rp100.000\nSumbangan sukarela: Rp25.000"
            );
        });
    }

    public function test_whatsapp_failure_still_logs_failed_without_rolling_back_verification(): void
    {
        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => false,
                'reason' => 'invalid token',
            ], 401),
        ]);

        $iuran = $this->createIuranForWarga();
        $pembayaran = Pembayaran::create([
            'id_iuran' => $iuran->id_iuran,
            'tanggal_bayar' => now(),
            'nominal' => 100000,
            'nominal_tagihan' => 75000,
            'kelebihan_bayar' => 25000,
            'nominal_sumbangan' => 25000,
            'metode' => 'QRIS',
            'status_verifikasi' => 'Menunggu',
        ]);

        Sanctum::actingAs($this->adminAkun);
        $this->patchJson("/api/manajemen/pembayaran/{$pembayaran->id_pembayaran}/verifikasi", [
            'keputusan' => 'Diterima',
        ])->assertOk()
            ->assertJsonPath('data.status_iuran', 'Sudah Bayar');

        $log = WhatsappNotificationLog::where(
            'dedup_key',
            'payment_confirmed:' . $pembayaran->id_pembayaran
        )->firstOrFail();

        $this->assertSame(WhatsappNotificationLog::STATE_FAILED, $log->delivery_state);
        $this->assertSame('invalid token', $log->error_reason);
        $this->assertNull($log->sent_at);
    }

    public function test_9_legacy_payment_records_remain_readable_across_warga_and_manajemen_endpoints(): void
    {
        $iuran = $this->createIuranForWarga();
        $idPembayaran = DB::table('pembayaran')->insertGetId([
            'id_iuran' => $iuran->id_iuran,
            'tanggal_bayar' => now()->subDays(5),
            'nominal' => 75000,
            'metode' => 'Transfer BCA',
            'status_verifikasi' => 'Diterima',
            'diverifikasi_oleh' => $this->adminAkun->id_akun,
            'tanggal_verifikasi' => now()->subDays(4),
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(4),
        ]);
        $iuran->update(['status' => 'Sudah Bayar']);

        Sanctum::actingAs($this->wargaAkun);
        $this->getJson('/api/warga/iuran/histori?tahun=2097')
            ->assertOk()
            ->assertJsonPath('data.data.0.id_iuran', $iuran->id_iuran)
            ->assertJsonPath('data.data.0.nominal_dibayar', '75000.00')
            ->assertJsonPath('data.data.0.kelebihan_bayar', '0.00')
            ->assertJsonPath('data.data.0.nominal_sumbangan', '0.00')
            ->assertJsonPath('data.data.0.riwayat_pembayaran.0.id_pembayaran', $idPembayaran)
            ->assertJsonPath('data.data.0.riwayat_pembayaran.0.nominal_tagihan', '75000.00');

        Sanctum::actingAs($this->adminAkun);
        $this->getJson('/api/manajemen/iuran?id_periode=' . $this->periode->id_periode)
            ->assertOk()
            ->assertJsonPath('data.data.0.id_pembayaran', $idPembayaran)
            ->assertJsonPath('data.data.0.nominal_dibayar', '75000.00')
            ->assertJsonPath('data.data.0.kelebihan_bayar', '0.00');
    }

    public function test_10_manajemen_iuran_accepts_boolean_query_strings_and_returns_json_on_422_without_accept_json(): void
    {
        $periodeLama = Periode::create([
            'tahun' => 2096,
            'nama_kegiatan' => 'HUT RI Ke-80 Lama',
            'tanggal_mulai' => '2025-08-01',
            'tanggal_selesai' => '2025-08-31',
            'status' => 'Selesai',
        ]);
        $tagihanLama = TagihanIuran::create([
            'id_periode' => $periodeLama->id_periode,
            'nama_tagihan' => 'Iuran Periode Lama',
            'nominal' => 75000,
            'jatuh_tempo' => '2025-08-10',
            'target' => 'Tertentu',
            'is_aktif' => false,
            'created_by' => $this->adminAkun->id_akun,
        ]);

        $iuranAktif = $this->createIuranForWarga();
        Pembayaran::create([
            'id_iuran' => $iuranAktif->id_iuran,
            'tanggal_bayar' => now(),
            'nominal' => 100000,
            'nominal_tagihan' => 75000,
            'kelebihan_bayar' => 25000,
            'nominal_sumbangan' => 25000,
            'metode' => 'QRIS',
            'status_verifikasi' => 'Diterima',
        ]);
        $iuranAktif->update(['status' => 'Sudah Bayar']);

        $iuranLama = Iuran::create([
            'id_tagihan' => $tagihanLama->id_tagihan,
            'id_warga' => $this->warga->id_warga,
            'id_periode' => $periodeLama->id_periode,
            'nama_iuran' => $tagihanLama->nama_tagihan,
            'nominal' => 75000,
            'jatuh_tempo' => '2025-08-10',
            'status' => 'Belum Bayar',
            'is_aktif' => false,
        ]);

        Sanctum::actingAs($this->adminAkun);

        // 1. semua_periode=false berhasil & hanya mengembalikan periode aktif + rincian pembayaran fleksibel.
        $this->getJson('/api/manajemen/iuran?status=Semua&semua_periode=false&sort=terbaru&per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id_iuran', $iuranAktif->id_iuran)
            ->assertJsonPath('data.data.0.nominal_tagihan', '75000.00')
            ->assertJsonPath('data.data.0.nominal_dibayar', '100000.00')
            ->assertJsonPath('data.data.0.kelebihan_bayar', '25000.00')
            ->assertJsonPath('data.data.0.nominal_sumbangan', '25000.00');

        // 2. semua_periode=true berhasil & mengembalikan iuran lintas periode.
        $this->getJson('/api/manajemen/iuran?status=Semua&semua_periode=true&sort=terbaru&per_page=10')
            ->assertOk()
            ->assertJsonFragment(['id_iuran' => $iuranAktif->id_iuran])
            ->assertJsonFragment(['id_iuran' => $iuranLama->id_iuran]);

        // 3. Validasi gagal tanpa header Accept: application/json tetap mengembalikan JSON HTTP 422 (bukan HTML).
        $invalidResponse = $this->get('/api/manajemen/iuran?semua_periode=bukan_boolean', [
            'Accept' => 'text/html',
        ]);
        $invalidResponse->assertStatus(422)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message', 'errors' => ['semua_periode']]);

        // 4. Query boolean pada /api/manajemen/tagihan?is_aktif=false juga bekerja akurat.
        $this->getJson('/api/manajemen/tagihan?is_aktif=false&id_periode=' . $periodeLama->id_periode)
            ->assertOk()
            ->assertJsonPath('data.data.0.id_tagihan', $tagihanLama->id_tagihan);
    }

    public function test_11_transparansi_returns_flexible_payment_fields_for_normal_overpayment_and_unpaid(): void
    {
        $warga3 = Warga::create([
            'id_rt' => $this->warga->id_rt,
            'nik' => '9700000000000005',
            'nama' => 'Warga Transparansi Normal',
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
        ]);

        // 1. Pembayaran normal (20.000)
        $iuranNormal = $this->createIuranForWarga($warga3, 20000);
        $waktuNormal = now()->subDays(2);
        Pembayaran::create([
            'id_iuran' => $iuranNormal->id_iuran,
            'tanggal_bayar' => $waktuNormal,
            'nominal' => 20000,
            'nominal_tagihan' => 20000,
            'kelebihan_bayar' => 0,
            'nominal_sumbangan' => 0,
            'metode' => 'Transfer BCA',
            'status_verifikasi' => 'Diterima',
        ]);
        $iuranNormal->update(['status' => 'Sudah Bayar']);

        // 2. Pembayaran berlebih (20.000 -> 50.000, sumbangan 30.000) setelah sebelumnya sempat Ditolak
        $iuranLebih = $this->createIuranForWarga($this->warga, 20000);
        Pembayaran::create([
            'id_iuran' => $iuranLebih->id_iuran,
            'tanggal_bayar' => now()->subDays(3),
            'nominal' => 20000,
            'nominal_tagihan' => 20000,
            'kelebihan_bayar' => 0,
            'nominal_sumbangan' => 0,
            'metode' => 'Transfer BRI',
            'status_verifikasi' => 'Ditolak',
        ]);
        Pembayaran::create([
            'id_iuran' => $iuranLebih->id_iuran,
            'tanggal_bayar' => now()->subDay(),
            'nominal' => 50000,
            'nominal_tagihan' => 20000,
            'kelebihan_bayar' => 30000,
            'nominal_sumbangan' => 30000,
            'metode' => 'QRIS',
            'status_verifikasi' => 'Diterima',
        ]);
        $iuranLebih->update(['status' => 'Sudah Bayar']);

        // 3. Belum bayar
        $iuranBelumBayar = $this->createIuranForWarga($this->otherWargaAkun->warga, 20000);

        $response = $this->getJson('/api/warga/iuran/transparansi?id_periode=' . $this->periode->id_periode . '&per_page=10')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => ['current_page', 'data', 'per_page', 'total'],
            ]);

        $items = collect($response->json('data.data'))->keyBy('id_iuran');

        // Normal
        $this->assertSame('20000.00', $items[$iuranNormal->id_iuran]['nominal_tagihan']);
        $this->assertSame('20000.00', $items[$iuranNormal->id_iuran]['nominal_dibayar']);
        $this->assertSame('0.00', $items[$iuranNormal->id_iuran]['kelebihan_bayar']);
        $this->assertSame('0.00', $items[$iuranNormal->id_iuran]['nominal_sumbangan']);
        $this->assertSame('Diterima', $items[$iuranNormal->id_iuran]['status_verifikasi']);
        $this->assertSame('Transfer BCA', $items[$iuranNormal->id_iuran]['metode']);
        $this->assertSame('Lunas', $items[$iuranNormal->id_iuran]['status']);
        $this->assertNotNull($items[$iuranNormal->id_iuran]['waktu_pembayaran']);

        // Lebih
        $this->assertSame('20000.00', $items[$iuranLebih->id_iuran]['nominal_tagihan']);
        $this->assertSame('50000.00', $items[$iuranLebih->id_iuran]['nominal_dibayar']);
        $this->assertSame('30000.00', $items[$iuranLebih->id_iuran]['kelebihan_bayar']);
        $this->assertSame('30000.00', $items[$iuranLebih->id_iuran]['nominal_sumbangan']);
        $this->assertSame('Diterima', $items[$iuranLebih->id_iuran]['status_verifikasi']);
        $this->assertSame('QRIS', $items[$iuranLebih->id_iuran]['metode']);
        $this->assertSame('Lunas', $items[$iuranLebih->id_iuran]['status']);
        $this->assertNotNull($items[$iuranLebih->id_iuran]['waktu_pembayaran']);

        // Belum bayar
        $this->assertSame('20000.00', $items[$iuranBelumBayar->id_iuran]['nominal_tagihan']);
        $this->assertNull($items[$iuranBelumBayar->id_iuran]['nominal_dibayar']);
        $this->assertSame('0.00', $items[$iuranBelumBayar->id_iuran]['kelebihan_bayar']);
        $this->assertSame('0.00', $items[$iuranBelumBayar->id_iuran]['nominal_sumbangan']);
        $this->assertNull($items[$iuranBelumBayar->id_iuran]['status_verifikasi']);
        $this->assertNull($items[$iuranBelumBayar->id_iuran]['metode']);
        $this->assertNull($items[$iuranBelumBayar->id_iuran]['waktu_pembayaran']);
        $this->assertSame('Belum Lunas', $items[$iuranBelumBayar->id_iuran]['status']);
    }
}
