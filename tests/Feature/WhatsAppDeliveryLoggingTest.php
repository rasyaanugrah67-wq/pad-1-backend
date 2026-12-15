<?php

namespace Tests\Feature;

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
use App\Services\AccountCreatedWhatsAppService;
use App\Services\WhatsAppNotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppDeliveryLoggingTest extends TestCase
{
    use DatabaseTransactions;

    private Rt $rt;
    private Role $wargaRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wargaRole = Role::firstOrCreate(['nama_role' => 'Warga']);
        $rw = Rw::firstOrCreate(['nomor_rw' => '96'], ['nama_rw' => 'RW 96']);
        $this->rt = Rt::firstOrCreate(['id_rw' => $rw->id_rw, 'nomor_rt' => '96'], ['nama_rt' => 'RT 96']);
    }

    private function configureWhatsApp(array $overrides = []): void
    {
        Config::set('services.whatsapp', array_merge([
            'enabled' => true,
            'provider' => 'fonnte',
            'api_url' => 'https://api.fonnte.com/send',
            'token' => 'fake-fonnte-token-wat',
            'timeout' => 15,
            'test_mode' => false,
            'test_number' => null,
        ], $overrides));
    }

    private function createTargetAkun(string $suffix): Akun
    {
        $warga = Warga::create([
            'id_rt' => $this->rt->id_rt,
            'nik' => '9600000000000' . $suffix,
            'nama' => 'Warga Uji ' . $suffix,
            'no_hp' => '081234560' . $suffix,
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
        ]);

        return Akun::create([
            'id_warga' => $warga->id_warga,
            'id_role' => $this->wargaRole->id_role,
            'username' => 'warga.wat.' . $suffix,
            'password' => Hash::make(AccountCreatedWhatsAppService::DEFAULT_INITIAL_PASSWORD),
            'status' => 'Aktif',
        ]);
    }

    public function test_fonnte_message_in_queue_is_recorded_as_queued_not_delivered(): void
    {
        $this->configureWhatsApp();
        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => true,
                'detail' => 'success! message in queue',
                'process' => 'pending',
            ], 200),
        ]);

        $akun = $this->createTargetAkun('001');
        $service = app(AccountCreatedWhatsAppService::class);
        $dispatch = $service->sendForNewAccount($akun, AccountCreatedWhatsAppService::DEFAULT_INITIAL_PASSWORD);

        $this->assertSame(WhatsappNotificationLog::STATE_QUEUED, $dispatch['action']);
        $this->assertNull($dispatch['reason']);

        $log = WhatsappNotificationLog::where('dedup_key', $service->buildDedupKey($akun->id_akun))->firstOrFail();
        $this->assertSame(WhatsappNotificationLog::STATE_QUEUED, $log->delivery_state);
        $this->assertSame('pending', $log->provider_process);
        $this->assertSame('success! message in queue', $log->provider_detail);
        $this->assertNull($log->error_reason);
        $this->assertFalse($log->is_test_mode);
        $this->assertNotNull($log->sent_at);
    }

    public function test_invalid_fonnte_token_is_recorded_as_failed_with_reason(): void
    {
        $this->configureWhatsApp(['token' => 'invalid-token-123']);
        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => false,
                'reason' => 'invalid token',
            ], 401),
        ]);

        $akun = $this->createTargetAkun('002');
        $service = app(AccountCreatedWhatsAppService::class);
        $dispatch = $service->sendForNewAccount($akun, AccountCreatedWhatsAppService::DEFAULT_INITIAL_PASSWORD);

        $this->assertSame(WhatsappNotificationLog::STATE_FAILED, $dispatch['action']);
        $this->assertSame('invalid token', $dispatch['reason']);

        $log = WhatsappNotificationLog::where('dedup_key', $service->buildDedupKey($akun->id_akun))->firstOrFail();
        $this->assertSame(WhatsappNotificationLog::STATE_FAILED, $log->delivery_state);
        $this->assertSame('invalid token', $log->error_reason);
        $this->assertNull($log->sent_at);
    }

    public function test_fonnte_http_500_error_is_recorded_as_failed(): void
    {
        $this->configureWhatsApp();
        Http::fake([
            'https://api.fonnte.com/send' => Http::response('Internal Server Error', 500),
        ]);

        $akun = $this->createTargetAkun('003');
        $service = app(AccountCreatedWhatsAppService::class);
        $dispatch = $service->sendForNewAccount($akun, AccountCreatedWhatsAppService::DEFAULT_INITIAL_PASSWORD);

        $this->assertSame(WhatsappNotificationLog::STATE_FAILED, $dispatch['action']);
        $this->assertSame('provider_rejected', $dispatch['reason']);

        $log = WhatsappNotificationLog::where('dedup_key', $service->buildDedupKey($akun->id_akun))->firstOrFail();
        $this->assertSame(WhatsappNotificationLog::STATE_FAILED, $log->delivery_state);
        $this->assertSame('provider_rejected', $log->error_reason);
        $this->assertNull($log->sent_at);
    }

    public function test_timeout_or_connection_exception_is_recorded_as_failed(): void
    {
        $this->configureWhatsApp();
        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $akun = $this->createTargetAkun('004');
        $service = app(AccountCreatedWhatsAppService::class);
        $dispatch = $service->sendForNewAccount($akun, AccountCreatedWhatsAppService::DEFAULT_INITIAL_PASSWORD);

        $this->assertSame(WhatsappNotificationLog::STATE_FAILED, $dispatch['action']);
        $this->assertSame('exception', $dispatch['reason']);

        $log = WhatsappNotificationLog::where('dedup_key', $service->buildDedupKey($akun->id_akun))->firstOrFail();
        $this->assertSame(WhatsappNotificationLog::STATE_FAILED, $log->delivery_state);
        $this->assertSame('exception', $log->error_reason);
        $this->assertNull($log->sent_at);
    }

    public function test_provider_logical_failure_on_http_200_is_recorded_as_failed(): void
    {
        $this->configureWhatsApp();
        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => false,
                'reason' => 'device disconnected',
            ], 200),
        ]);

        $akun = $this->createTargetAkun('005');
        $service = app(AccountCreatedWhatsAppService::class);
        $dispatch = $service->sendForNewAccount($akun, AccountCreatedWhatsAppService::DEFAULT_INITIAL_PASSWORD);

        $this->assertSame(WhatsappNotificationLog::STATE_FAILED, $dispatch['action']);
        $this->assertSame('device disconnected', $dispatch['reason']);

        $log = WhatsappNotificationLog::where('dedup_key', $service->buildDedupKey($akun->id_akun))->firstOrFail();
        $this->assertSame(WhatsappNotificationLog::STATE_FAILED, $log->delivery_state);
        $this->assertSame('device disconnected', $log->error_reason);
        $this->assertNull($log->sent_at);
    }

    public function test_active_test_mode_redirects_target_and_marks_log_as_test_mode(): void
    {
        $this->configureWhatsApp([
            'test_mode' => true,
            'test_number' => '089911112222',
        ]);
        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => true,
                'detail' => 'success! message in queue',
                'process' => 'pending',
            ], 200),
        ]);

        $akun = $this->createTargetAkun('006');
        $service = app(AccountCreatedWhatsAppService::class);
        $dispatch = $service->sendForNewAccount($akun, AccountCreatedWhatsAppService::DEFAULT_INITIAL_PASSWORD);

        $this->assertSame(WhatsappNotificationLog::STATE_QUEUED, $dispatch['action']);

        Http::assertSent(fn ($request) => $request['target'] === '6289911112222');

        $log = WhatsappNotificationLog::where('dedup_key', $service->buildDedupKey($akun->id_akun))->firstOrFail();
        $this->assertSame(WhatsappNotificationLog::STATE_QUEUED, $log->delivery_state);
        $this->assertTrue($log->is_test_mode);
        $this->assertNotNull($log->sent_at);
    }

    public function test_disabled_integration_is_recorded_as_skipped_without_http_call(): void
    {
        $this->configureWhatsApp(['enabled' => false]);
        Http::fake();

        $akun = $this->createTargetAkun('007');
        $service = app(AccountCreatedWhatsAppService::class);
        $dispatch = $service->sendForNewAccount($akun, AccountCreatedWhatsAppService::DEFAULT_INITIAL_PASSWORD);

        $this->assertSame(WhatsappNotificationLog::STATE_SKIPPED, $dispatch['action']);
        $this->assertSame('disabled', $dispatch['reason']);
        Http::assertNothingSent();

        $log = WhatsappNotificationLog::where('dedup_key', $service->buildDedupKey($akun->id_akun))->firstOrFail();
        $this->assertSame(WhatsappNotificationLog::STATE_SKIPPED, $log->delivery_state);
        $this->assertSame('disabled', $log->error_reason);
        $this->assertNull($log->sent_at);
    }

    public function test_warga_store_returns_whatsapp_status_for_queued_failed_and_skipped(): void
    {
        $adminRole = Role::firstOrCreate(['nama_role' => 'Admin']);
        $adminWarga = Warga::create([
            'id_rt' => $this->rt->id_rt,
            'nik' => '9600000000000900',
            'nama' => 'Admin WA Status',
            'no_hp' => '081200000900',
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
        ]);
        $adminAkun = Akun::create([
            'id_warga' => $adminWarga->id_warga,
            'id_role' => $adminRole->id_role,
            'username' => 'admin.wa.status.' . uniqid(),
            'password' => Hash::make('secret123'),
            'status' => 'Aktif',
        ]);

        Sanctum::actingAs($adminAkun);

        // 1. queued, 2. failed (via sequence karena Http::fake() pertama tetap aktif dalam 1 test)
        $this->configureWhatsApp();
        Http::fake([
            'https://api.fonnte.com/send' => Http::sequence()
                ->push([
                    'status' => true,
                    'detail' => 'success! message in queue',
                    'process' => 'pending',
                ], 200)
                ->push([
                    'status' => false,
                    'reason' => 'invalid token',
                ], 401),
        ]);
        $this->postJson('/api/admin/warga', [
            'id_rt' => $this->rt->id_rt,
            'nik' => '9600000000000901',
            'nama' => 'Warga Status Queued',
            'no_hp' => '081234560901',
            'jenis_kelamin' => 'L',
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('whatsapp_status.state', 'queued')
            ->assertJsonPath('whatsapp_status.reason', null);

        // 2. failed (pembuatan warga tetap 201)
        $this->postJson('/api/admin/warga', [
            'id_rt' => $this->rt->id_rt,
            'nik' => '9600000000000902',
            'nama' => 'Warga Status Failed',
            'no_hp' => '081234560902',
            'jenis_kelamin' => 'P',
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('whatsapp_status.state', 'failed')
            ->assertJsonPath('whatsapp_status.reason', 'invalid token');

        // 3. skipped karena nomor WhatsApp kosong; warga tetap dibuat.
        $this->configureWhatsApp();
        Http::fake();
        $this->postJson('/api/admin/warga', [
            'id_rt' => $this->rt->id_rt,
            'nik' => '9600000000000903',
            'nama' => 'Warga Status Skipped',
            'jenis_kelamin' => 'L',
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('whatsapp_status.state', 'skipped')
            ->assertJsonPath('whatsapp_status.reason', 'empty_phone_number');

        Http::assertNothingSent();
    }

    public function test_verifikasi_pembayaran_returns_whatsapp_status_for_queued_failed_and_skipped(): void
    {
        $adminRole = Role::firstOrCreate(['nama_role' => 'Admin']);
        $adminWarga = Warga::create([
            'id_rt' => $this->rt->id_rt,
            'nik' => '9600000000000910',
            'nama' => 'Admin Verif WA',
            'no_hp' => '081200000910',
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
        ]);
        $adminAkun = Akun::create([
            'id_warga' => $adminWarga->id_warga,
            'id_role' => $adminRole->id_role,
            'username' => 'admin.verif.wa.' . uniqid(),
            'password' => Hash::make('secret123'),
            'status' => 'Aktif',
        ]);

        Periode::where('status', 'Aktif')->update(['status' => 'Selesai']);
        $periode = Periode::create([
            'tahun' => 2095,
            'nama_kegiatan' => 'HUT RI WA Status',
            'tanggal_mulai' => '2026-08-01',
            'tanggal_selesai' => '2026-08-31',
            'status' => 'Aktif',
        ]);
        $tagihan = TagihanIuran::create([
            'id_periode' => $periode->id_periode,
            'nama_tagihan' => 'Iuran WA Status',
            'nominal' => 75000,
            'jatuh_tempo' => '2026-08-10',
            'target' => 'Tertentu',
            'is_aktif' => true,
            'created_by' => $adminAkun->id_akun,
        ]);

        $createPending = function (string $suffix) use ($periode, $tagihan): Pembayaran {
            $akun = $this->createTargetAkun($suffix);
            $iuran = Iuran::create([
                'id_tagihan' => $tagihan->id_tagihan,
                'id_warga' => $akun->id_warga,
                'id_periode' => $periode->id_periode,
                'nama_iuran' => $tagihan->nama_tagihan,
                'nominal' => 75000,
                'jatuh_tempo' => '2026-08-10',
                'status' => 'Belum Bayar',
                'is_aktif' => true,
            ]);

            return Pembayaran::create([
                'id_iuran' => $iuran->id_iuran,
                'tanggal_bayar' => now(),
                'nominal' => 75000,
                'nominal_tagihan' => 75000,
                'kelebihan_bayar' => 0,
                'nominal_sumbangan' => 0,
                'metode' => 'QRIS',
                'status_verifikasi' => 'Menunggu',
            ]);
        };

        Sanctum::actingAs($adminAkun);

        // 1. queued, 2. failed
        $this->configureWhatsApp();
        Http::fake([
            'https://api.fonnte.com/send' => Http::sequence()
                ->push([
                    'status' => true,
                    'detail' => 'success! message in queue',
                    'process' => 'pending',
                ], 200)
                ->push([
                    'status' => false,
                    'reason' => 'invalid token',
                ], 401),
        ]);
        $p1 = $createPending('911');
        $this->patchJson("/api/manajemen/pembayaran/{$p1->id_pembayaran}/verifikasi", [
            'keputusan' => 'Diterima',
        ])->assertOk()
            ->assertJsonPath('data.status_iuran', 'Sudah Bayar')
            ->assertJsonPath('whatsapp_status.state', 'queued')
            ->assertJsonPath('whatsapp_status.reason', null);

        // 2. failed (verifikasi tetap 200 dan Sudah Bayar)
        $p2 = $createPending('912');
        $this->patchJson("/api/manajemen/pembayaran/{$p2->id_pembayaran}/verifikasi", [
            'keputusan' => 'Diterima',
        ])->assertOk()
            ->assertJsonPath('data.status_iuran', 'Sudah Bayar')
            ->assertJsonPath('whatsapp_status.state', 'failed')
            ->assertJsonPath('whatsapp_status.reason', 'invalid token');

        // 3. skipped (integrasi nonaktif)
        $this->configureWhatsApp(['enabled' => false]);
        Http::fake();
        $p3 = $createPending('913');
        $this->patchJson("/api/manajemen/pembayaran/{$p3->id_pembayaran}/verifikasi", [
            'keputusan' => 'Diterima',
        ])->assertOk()
            ->assertJsonPath('data.status_iuran', 'Sudah Bayar')
            ->assertJsonPath('whatsapp_status.state', 'skipped')
            ->assertJsonPath('whatsapp_status.reason', 'disabled');

        // 4. Ditolak -> whatsapp_status null
        $p4 = $createPending('914');
        $this->patchJson("/api/manajemen/pembayaran/{$p4->id_pembayaran}/verifikasi", [
            'keputusan' => 'Ditolak',
        ])->assertOk()
            ->assertJsonPath('data.status_iuran', 'Belum Bayar')
            ->assertJsonPath('whatsapp_status', null);
    }
}
