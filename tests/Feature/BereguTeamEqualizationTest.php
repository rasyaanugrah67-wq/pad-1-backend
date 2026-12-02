<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\KategoriLomba;
use App\Models\Lomba;
use App\Models\Pendaftaran;
use App\Models\Periode;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\TimLomba;
use App\Models\Warga;
use App\Services\BereguTeamEqualizationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BereguTeamEqualizationTest extends TestCase
{
    use DatabaseTransactions;

    private Akun $panitiaAkun;
    private Akun $wargaAkun;
    private Periode $periode;
    private KategoriLomba $kategori;
    private int $idRt;

    protected function setUp(): void
    {
        parent::setUp();

        $panitiaRole = Role::firstOrCreate(['nama_role' => 'Panitia']);
        $wargaRole = Role::firstOrCreate(['nama_role' => 'Warga']);

        $rw = Rw::firstOrCreate(['nomor_rw' => '93'], ['nama_rw' => 'RW 93']);
        $rt = Rt::firstOrCreate(['id_rw' => $rw->id_rw, 'nomor_rt' => '93'], ['nama_rt' => 'RT 93']);
        $this->idRt = $rt->id_rt;

        $wPanitia = Warga::create([
            'id_rt' => $this->idRt,
            'nik' => '9300000000000001',
            'nama' => 'Panitia Pemerataan',
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
        ]);
        $this->panitiaAkun = Akun::create([
            'id_warga' => $wPanitia->id_warga,
            'id_role' => $panitiaRole->id_role,
            'username' => 'panitia_equalize_test',
            'password' => Hash::make('secret123'),
            'status' => 'Aktif',
        ]);

        $wFirst = Warga::create([
            'id_rt' => $this->idRt,
            'nik' => '9300000000000002',
            'nama' => 'Warga Pemerataan Utama',
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
        ]);
        $this->wargaAkun = Akun::create([
            'id_warga' => $wFirst->id_warga,
            'id_role' => $wargaRole->id_role,
            'username' => 'warga_equalize_utama',
            'password' => Hash::make('secret123'),
            'status' => 'Aktif',
        ]);

        $this->periode = Periode::create([
            'tahun' => 2098,
            'nama_kegiatan' => 'HUT RI Uji Pemerataan',
            'status' => 'Aktif',
        ]);

        $this->kategori = KategoriLomba::firstOrCreate(['nama_kategori' => 'Dewasa']);
    }

    private function createBereguLomba(int $kapasitasTim = 10, int $batasAnggota = 12, string $status = 'Dibuka'): Lomba
    {
        return Lomba::create([
            'id_periode' => $this->periode->id_periode,
            'id_kategori' => $this->kategori->id_kategori,
            'nama_lomba' => 'Lomba Beregu Test ' . uniqid(),
            'jenis_pendaftaran' => 'Beregu',
            'kapasitas_peserta' => $kapasitasTim,
            'batas_anggota_tim' => $batasAnggota,
            'status' => $status,
        ]);
    }

    /** @return array<int, Pendaftaran> */
    private function createWaitingParticipants(Lomba $lomba, int $count, bool $includeMainWarga = false): array
    {
        $list = [];
        for ($i = 1; $i <= $count; $i++) {
            if ($includeMainWarga && $i === 1) {
                $wargaId = $this->wargaAkun->id_warga;
            } else {
                $warga = Warga::create([
                    'id_rt' => $this->idRt,
                    'nik' => '93' . str_pad((string) random_int(10000000000000, 99999999999999), 14, '0', STR_PAD_LEFT),
                    'nama' => 'Peserta Equalize ' . $i . ' ' . uniqid(),
                    'jenis_kelamin' => $i % 2 === 0 ? 'P' : 'L',
                    'status' => 'Aktif',
                ]);
                $wargaId = $warga->id_warga;
            }

            $list[] = Pendaftaran::create([
                'id_warga' => $wargaId,
                'id_lomba' => $lomba->id_lomba,
                'id_tim' => null,
                'nama_tim' => null,
                'tanggal_daftar' => now(),
                'status' => 'Menunggu',
            ]);
        }

        return $list;
    }

    public function test_1_normal_team_formation_still_works_as_before(): void
    {
        $lomba = $this->createBereguLomba(4, 3);
        $wargaRole = Role::firstOrCreate(['nama_role' => 'Warga']);

        for ($i = 1; $i <= 3; $i++) {
            $warga = Warga::create([
                'id_rt' => $this->idRt,
                'nik' => '931000000000000' . $i,
                'nama' => 'Normal Beregu ' . $i,
                'jenis_kelamin' => 'L',
                'status' => 'Aktif',
            ]);
            $akun = Akun::create([
                'id_warga' => $warga->id_warga,
                'id_role' => $wargaRole->id_role,
                'username' => 'normal_beregu_' . $i . '_' . uniqid(),
                'password' => Hash::make('secret123'),
                'status' => 'Aktif',
            ]);
            Sanctum::actingAs($akun);
            $this->postJson('/api/warga/pendaftaran', ['id_lomba' => $lomba->id_lomba])->assertCreated();
        }

        $tim = TimLomba::where('id_lomba', $lomba->id_lomba)->first();
        $this->assertNotNull($tim);
        $this->assertSame('Tim 1', $tim->nama_tim);
        $this->assertSame(3, Pendaftaran::where('id_tim', $tim->id_tim)->count());
    }

    public function test_2_existing_teams_do_not_change_after_equalization(): void
    {
        $lomba = $this->createBereguLomba(6, 3);
        $existingTim = TimLomba::create(['id_lomba' => $lomba->id_lomba, 'nama_tim' => 'Tim 1']);

        $existingMemberIds = [];
        for ($i = 1; $i <= 3; $i++) {
            $w = Warga::create([
                'id_rt' => $this->idRt,
                'nik' => '932000000000000' . $i,
                'nama' => 'Existing Team Member ' . $i,
                'jenis_kelamin' => 'L',
                'status' => 'Aktif',
            ]);
            $reg = Pendaftaran::create([
                'id_warga' => $w->id_warga,
                'id_lomba' => $lomba->id_lomba,
                'id_tim' => $existingTim->id_tim,
                'tanggal_daftar' => now()->subHour(),
                'status' => 'Diterima',
            ]);
            $existingMemberIds[] = $reg->id_pendaftaran;
        }

        $this->createWaitingParticipants($lomba, 4);

        Sanctum::actingAs($this->panitiaAkun);
        $this->patchJson("/api/lomba/manage/{$lomba->id_lomba}/tutup-pendaftaran")
            ->assertOk()
            ->assertJsonPath('pemerataan_tim.tim_terbentuk', 1)
            ->assertJsonPath('pemerataan_tim.peserta_mendapat_tim', 4);

        $existingTim->refresh();
        $this->assertSame('Tim 1', $existingTim->nama_tim);
        $afterIds = Pendaftaran::where('id_tim', $existingTim->id_tim)->pluck('id_pendaftaran')->sort()->values()->all();
        sort($existingMemberIds);
        $this->assertSame($existingMemberIds, $afterIds);
    }

    public function test_3_eight_remaining_participants_become_two_teams_of_four(): void
    {
        $lomba = $this->createBereguLomba(5, 12);
        $this->createWaitingParticipants($lomba, 8);

        Sanctum::actingAs($this->panitiaAkun);
        $res = $this->patchJson("/api/lomba/manage/{$lomba->id_lomba}/tutup-pendaftaran")
            ->assertOk()
            ->assertJsonPath('pemerataan_tim.tim_terbentuk', 2)
            ->assertJsonPath('pemerataan_tim.peserta_mendapat_tim', 8)
            ->assertJsonPath('pemerataan_tim.peserta_belum_dapat_tim', 0);

        $sizes = collect($res->json('pemerataan_tim.tim_baru'))->pluck('jumlah_anggota')->sort()->values()->all();
        $this->assertSame([4, 4], $sizes);
    }

    public function test_4_nine_remaining_participants_become_three_teams_of_three(): void
    {
        $lomba = $this->createBereguLomba(5, 12);
        $this->createWaitingParticipants($lomba, 9);

        Sanctum::actingAs($this->panitiaAkun);
        $res = $this->patchJson("/api/lomba/manage/{$lomba->id_lomba}/tutup-pendaftaran")
            ->assertOk()
            ->assertJsonPath('pemerataan_tim.tim_terbentuk', 3)
            ->assertJsonPath('pemerataan_tim.peserta_mendapat_tim', 9);

        $sizes = collect($res->json('pemerataan_tim.tim_baru'))->pluck('jumlah_anggota')->sort()->values()->all();
        $this->assertSame([3, 3, 3], $sizes);
    }

    public function test_5_ten_remaining_participants_become_two_teams_of_five(): void
    {
        $lomba = $this->createBereguLomba(5, 12);
        $this->createWaitingParticipants($lomba, 10);

        Sanctum::actingAs($this->panitiaAkun);
        $res = $this->patchJson("/api/lomba/manage/{$lomba->id_lomba}/tutup-pendaftaran")
            ->assertOk()
            ->assertJsonPath('pemerataan_tim.tim_terbentuk', 2)
            ->assertJsonPath('pemerataan_tim.peserta_mendapat_tim', 10);

        $sizes = collect($res->json('pemerataan_tim.tim_baru'))->pluck('jumlah_anggota')->sort()->values()->all();
        $this->assertSame([5, 5], $sizes);
    }

    public function test_6_eleven_remaining_participants_become_two_teams_of_five_and_six(): void
    {
        $lomba = $this->createBereguLomba(5, 12);
        $this->createWaitingParticipants($lomba, 11);

        Sanctum::actingAs($this->panitiaAkun);
        $res = $this->patchJson("/api/lomba/manage/{$lomba->id_lomba}/tutup-pendaftaran")
            ->assertOk()
            ->assertJsonPath('pemerataan_tim.tim_terbentuk', 2)
            ->assertJsonPath('pemerataan_tim.peserta_mendapat_tim', 11);

        $sizes = collect($res->json('pemerataan_tim.tim_baru'))->pluck('jumlah_anggota')->sort()->values()->all();
        $this->assertSame([5, 6], $sizes);
    }

    public function test_7_two_remaining_participants_do_not_form_a_team_and_keep_clear_status(): void
    {
        $lomba = $this->createBereguLomba(5, 5);
        $this->createWaitingParticipants($lomba, 2, true);

        Sanctum::actingAs($this->panitiaAkun);
        $this->patchJson("/api/lomba/manage/{$lomba->id_lomba}/tutup-pendaftaran")
            ->assertOk()
            ->assertJsonPath('pemerataan_tim.tim_terbentuk', 0)
            ->assertJsonPath('pemerataan_tim.peserta_mendapat_tim', 0)
            ->assertJsonPath('pemerataan_tim.peserta_belum_dapat_tim', 2);

        $this->getJson("/api/panitia/lomba/{$lomba->id_lomba}/kuota")
            ->assertOk()
            ->assertJsonPath('data.pemerataan_tim.peserta_belum_dapat_tim', 2)
            ->assertJsonPath('data.pemerataan_tim.pendaftaran_ditutup', true);

        // Endpoint warga tetap menampilkan status Menunggu Pembentukan Tim (bukan gagal)
        Sanctum::actingAs($this->wargaAkun);
        $this->getJson('/api/warga/pendaftaran')
            ->assertOk()
            ->assertJsonPath('data.0.nama_tim', null)
            ->assertJsonPath('data.0.info_tim.status_tim', 'Menunggu Pembentukan Tim')
            ->assertJsonPath('data.0.info_tim.jumlah_anggota', 0)
            ->assertJsonPath('data.0.info_tim.anggota_tim', []);
    }

    public function test_8_team_capacity_is_never_exceeded(): void
    {
        // Kapasitas total 2 tim; 1 tim sudah terbentuk -> sisa slot hanya 1 tim, meski sisa peserta 8 orang (butuh 2 tim).
        $lomba = $this->createBereguLomba(2, 10);
        $tim1 = TimLomba::create(['id_lomba' => $lomba->id_lomba, 'nama_tim' => 'Tim 1']);

        $w = Warga::create([
            'id_rt' => $this->idRt,
            'nik' => '9380000000000001',
            'nama' => 'Existing Slot Member',
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
        ]);
        Pendaftaran::create([
            'id_warga' => $w->id_warga,
            'id_lomba' => $lomba->id_lomba,
            'id_tim' => $tim1->id_tim,
            'tanggal_daftar' => now(),
            'status' => 'Diterima',
        ]);

        $this->createWaitingParticipants($lomba, 8);

        Sanctum::actingAs($this->panitiaAkun);
        $this->patchJson("/api/lomba/manage/{$lomba->id_lomba}/tutup-pendaftaran")
            ->assertOk()
            ->assertJsonPath('pemerataan_tim.tim_terbentuk', 1);

        $this->assertSame(2, TimLomba::where('id_lomba', $lomba->id_lomba)->count());
    }

    public function test_9_participants_who_already_have_a_team_are_never_reprocessed(): void
    {
        $lomba = $this->createBereguLomba(5, 5);
        $tim1 = TimLomba::create(['id_lomba' => $lomba->id_lomba, 'nama_tim' => 'Tim 1']);

        $w = Warga::create([
            'id_rt' => $this->idRt,
            'nik' => '9390000000000001',
            'nama' => 'Sudah Punya Tim',
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
        ]);
        $reg = Pendaftaran::create([
            'id_warga' => $w->id_warga,
            'id_lomba' => $lomba->id_lomba,
            'id_tim' => $tim1->id_tim,
            'tanggal_daftar' => now(),
            'status' => 'Diterima',
        ]);

        $this->createWaitingParticipants($lomba, 4);

        Sanctum::actingAs($this->panitiaAkun);
        $this->patchJson("/api/lomba/manage/{$lomba->id_lomba}/tutup-pendaftaran")
            ->assertOk()
            ->assertJsonPath('pemerataan_tim.peserta_mendapat_tim', 4);

        $this->assertSame($tim1->id_tim, $reg->fresh()->id_tim);
    }

    public function test_10_repeated_equalization_calls_are_idempotent_and_create_no_duplicate_teams(): void
    {
        $lomba = $this->createBereguLomba(5, 10);
        $this->createWaitingParticipants($lomba, 8);

        Sanctum::actingAs($this->panitiaAkun);
        $this->patchJson("/api/lomba/manage/{$lomba->id_lomba}/tutup-pendaftaran")
            ->assertOk()
            ->assertJsonPath('pemerataan_tim.tim_terbentuk', 2);

        // Panggil berulang kali via tutup-pendaftaran maupun pemerataan-tim
        $this->patchJson("/api/lomba/manage/{$lomba->id_lomba}/tutup-pendaftaran")
            ->assertOk()
            ->assertJsonPath('pemerataan_tim.tim_terbentuk', 0)
            ->assertJsonPath('pemerataan_tim.peserta_mendapat_tim', 0);

        $this->postJson("/api/lomba/manage/{$lomba->id_lomba}/pemerataan-tim")
            ->assertOk()
            ->assertJsonPath('pemerataan_tim.tim_terbentuk', 0);

        $this->assertSame(2, TimLomba::where('id_lomba', $lomba->id_lomba)->count());
    }

    public function test_11_open_lomba_cannot_run_equalization(): void
    {
        $lomba = $this->createBereguLomba(5, 10, 'Dibuka');
        $this->createWaitingParticipants($lomba, 4);

        Sanctum::actingAs($this->panitiaAkun);
        $this->postJson("/api/lomba/manage/{$lomba->id_lomba}/pemerataan-tim")
            ->assertUnprocessable();

        $serviceResult = app(BereguTeamEqualizationService::class)->equalize($lomba->id_lomba);
        $this->assertFalse($serviceResult['dijalankan']);
        $this->assertSame(0, TimLomba::where('id_lomba', $lomba->id_lomba)->count());
    }

    public function test_12_no_participant_is_in_more_than_one_team_and_names_never_collide(): void
    {
        $lomba = $this->createBereguLomba(6, 12);
        // Buat tim bernama 'Tim 2' terlebih dahulu untuk uji anti-bentrok penomoran
        TimLomba::create(['id_lomba' => $lomba->id_lomba, 'nama_tim' => 'Tim 2']);
        $this->createWaitingParticipants($lomba, 8);

        Sanctum::actingAs($this->panitiaAkun);
        $this->putJson("/api/lomba/manage/{$lomba->id_lomba}", ['status' => 'Selesai'])
            ->assertOk()
            ->assertJsonPath('pemerataan_tim.tim_terbentuk', 2)
            ->assertJsonPath('pemerataan_tim.peserta_mendapat_tim', 8);

        $regs = Pendaftaran::where('id_lomba', $lomba->id_lomba)->get();
        $this->assertSame($regs->count(), $regs->pluck('id_warga')->unique()->count());
        $this->assertTrue($regs->every(fn ($r) => $r->id_tim !== null));

        $teamNames = TimLomba::where('id_lomba', $lomba->id_lomba)->pluck('nama_tim')->all();
        $this->assertSame(count($teamNames), count(array_unique($teamNames)));
    }

    public function test_13_nonaktif_status_does_not_trigger_equalization(): void
    {
        $lomba = $this->createBereguLomba(5, 10, 'Dibuka');
        $this->createWaitingParticipants($lomba, 4);

        Sanctum::actingAs($this->panitiaAkun);

        // Mengubah status Dibuka -> Nonaktif tidak boleh menjalankan pemerataan.
        $this->putJson("/api/lomba/manage/{$lomba->id_lomba}", ['status' => 'Nonaktif'])
            ->assertOk()
            ->assertJsonMissingPath('pemerataan_tim');

        $this->postJson("/api/lomba/manage/{$lomba->id_lomba}/pemerataan-tim")
            ->assertUnprocessable();

        $serviceResult = app(BereguTeamEqualizationService::class)->equalize($lomba->id_lomba);
        $this->assertFalse($serviceResult['dijalankan']);
        $this->assertSame(0, TimLomba::where('id_lomba', $lomba->id_lomba)->count());
    }

    public function test_14_guest_and_warga_cannot_access_closing_or_equalization_endpoints(): void
    {
        $lomba = $this->createBereguLomba(5, 10, 'Dibuka');

        // Guest -> 401
        $this->patchJson("/api/lomba/manage/{$lomba->id_lomba}/tutup-pendaftaran")
            ->assertUnauthorized();
        $this->postJson("/api/lomba/manage/{$lomba->id_lomba}/pemerataan-tim")
            ->assertUnauthorized();

        // Warga -> 403
        Sanctum::actingAs($this->wargaAkun);
        $this->patchJson("/api/lomba/manage/{$lomba->id_lomba}/tutup-pendaftaran")
            ->assertForbidden();
        $this->postJson("/api/lomba/manage/{$lomba->id_lomba}/pemerataan-tim")
            ->assertForbidden();
    }
}
