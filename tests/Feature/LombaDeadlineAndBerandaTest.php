<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\JadwalLomba;
use App\Models\KategoriLomba;
use App\Models\Lomba;
use App\Models\Pendaftaran;
use App\Models\Periode;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\TimLomba;
use App\Models\Warga;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LombaDeadlineAndBerandaTest extends TestCase
{
    use DatabaseTransactions;

    private const TIMEZONE = 'Asia/Jakarta';

    private Periode $periode;
    private KategoriLomba $kategori;
    private Rt $rt;
    private Role $wargaRole;
    private Akun $adminAkun;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['nama_role' => 'Admin']);
        $this->wargaRole = Role::firstOrCreate(['nama_role' => 'Warga']);

        $rw = Rw::firstOrCreate(['nomor_rw' => '98'], ['nama_rw' => 'RW 98']);
        $this->rt = Rt::firstOrCreate(['id_rw' => $rw->id_rw, 'nomor_rt' => '98'], ['nama_rt' => 'RT 98']);

        $adminWarga = Warga::create([
            'id_rt' => $this->rt->id_rt,
            'nik' => '9800000000000001',
            'nama' => 'Admin Uji Deadline',
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
        ]);
        $this->adminAkun = Akun::create([
            'id_warga' => $adminWarga->id_warga,
            'id_role' => $adminRole->id_role,
            'username' => 'admin.deadline.' . uniqid(),
            'password' => Hash::make('secret123'),
            'status' => 'Aktif',
        ]);

        Periode::where('status', 'Aktif')->update(['status' => 'Selesai']);
        $this->periode = Periode::create([
            'tahun' => 2098,
            'nama_kegiatan' => 'HUT RI Uji Deadline',
            'tanggal_mulai' => '2026-08-01',
            'tanggal_selesai' => '2026-08-31',
            'status' => 'Aktif',
        ]);

        $this->kategori = KategoriLomba::firstOrCreate(['nama_kategori' => 'Umum']);
    }

    private function createWargaAkun(string $suffix): Akun
    {
        $warga = Warga::create([
            'id_rt' => $this->rt->id_rt,
            'nik' => '9800000000000' . $suffix,
            'nama' => 'Peserta ' . $suffix,
            'jenis_kelamin' => 'L',
            'status' => 'Aktif',
        ]);

        return Akun::create([
            'id_warga' => $warga->id_warga,
            'id_role' => $this->wargaRole->id_role,
            'username' => 'peserta.' . $suffix . '.' . uniqid(),
            'password' => Hash::make('secret123'),
            'status' => 'Aktif',
        ]);
    }

    private function createLombaWithJadwal(
        string $jenis,
        CarbonImmutable $deadline,
        string $status = 'Dibuka',
        bool $isArsip = false
    ): Lomba {
        $lomba = Lomba::create([
            'id_periode' => $this->periode->id_periode,
            'id_kategori' => $this->kategori->id_kategori,
            'nama_lomba' => 'Lomba Uji ' . uniqid(),
            'jenis_pendaftaran' => $jenis,
            'kapasitas_peserta' => $jenis === 'Beregu' ? 5 : 20,
            'batas_anggota_tim' => $jenis === 'Beregu' ? 4 : null,
            'status' => $status,
        ]);
        $lomba->is_arsip = $isArsip;
        $lomba->save();

        JadwalLomba::create([
            'id_lomba' => $lomba->id_lomba,
            'tanggal' => $deadline->toDateString(),
            'waktu_mulai' => $deadline->format('H:i:s'),
            'waktu_selesai' => $deadline->addHours(2)->format('H:i:s'),
            'lokasi' => 'Lapangan RW 98',
        ]);

        return $lomba;
    }

    public function test_registration_allowed_before_deadline_and_rejected_at_or_after_deadline(): void
    {
        $fixedNow = CarbonImmutable::create(2026, 8, 17, 10, 0, 0, self::TIMEZONE);
        CarbonImmutable::setTestNow($fixedNow);

        try {
            // 1. Sebelum deadline (10:30): berhasil
            $lombaSebelum = $this->createLombaWithJadwal('Individu', $fixedNow->addMinutes(30));
            $warga1 = $this->createWargaAkun('101');
            Sanctum::actingAs($warga1);

            $this->postJson('/api/warga/pendaftaran', ['id_lomba' => $lombaSebelum->id_lomba])
                ->assertCreated()
                ->assertJsonPath('success', true);
            $this->assertSame('Dibuka', $lombaSebelum->fresh()->status);

            // 2. Tepat pada deadline (10:00): ditolak 422 & status menjadi Selesai
            $lombaTepat = $this->createLombaWithJadwal('Individu', $fixedNow);
            $warga2 = $this->createWargaAkun('102');
            Sanctum::actingAs($warga2);

            $this->postJson('/api/warga/pendaftaran', ['id_lomba' => $lombaTepat->id_lomba])
                ->assertStatus(422)
                ->assertJsonPath('success', false);
            $this->assertSame('Selesai', $lombaTepat->fresh()->status);

            // 3. Sesudah deadline (09:30) untuk lomba Beregu dengan 3 peserta menunggu:
            // ditolak 422, status menjadi Selesai, dan pemerataan tim berjalan 1x tanpa duplikasi.
            $lombaBeregu = $this->createLombaWithJadwal('Beregu', $fixedNow->subMinutes(30));
            foreach (['103', '104', '105'] as $suffix) {
                $akunPeserta = $this->createWargaAkun($suffix);
                Pendaftaran::create([
                    'id_warga' => $akunPeserta->id_warga,
                    'id_lomba' => $lombaBeregu->id_lomba,
                    'tanggal_daftar' => $fixedNow->subHours(2),
                    'status' => 'Menunggu',
                ]);
            }

            $wargaTerlambat = $this->createWargaAkun('106');
            Sanctum::actingAs($wargaTerlambat);

            $this->postJson('/api/warga/pendaftaran', ['id_lomba' => $lombaBeregu->id_lomba])
                ->assertStatus(422)
                ->assertJsonPath('success', false);

            $this->assertSame('Selesai', $lombaBeregu->fresh()->status);
            $this->assertSame(1, TimLomba::where('id_lomba', $lombaBeregu->id_lomba)->count());
            $this->assertSame(
                3,
                Pendaftaran::where('id_lomba', $lombaBeregu->id_lomba)->whereNotNull('id_tim')->count()
            );

            // Command scheduler ulang bersifat idempotent dan tidak membuat tim duplikat.
            $this->artisan('lomba:close-expired-registrations')->assertSuccessful();
            $this->assertSame(1, TimLomba::where('id_lomba', $lombaBeregu->id_lomba)->count());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_scheduler_command_closes_expired_lomba_and_equalizes_beregu_idempotently(): void
    {
        $fixedNow = CarbonImmutable::create(2026, 8, 17, 12, 0, 0, self::TIMEZONE);
        CarbonImmutable::setTestNow($fixedNow);

        try {
            $lombaExpired = $this->createLombaWithJadwal('Beregu', $fixedNow->subMinutes(10), 'Dibuka');
            foreach (['201', '202', '203'] as $suffix) {
                $akun = $this->createWargaAkun($suffix);
                Pendaftaran::create([
                    'id_warga' => $akun->id_warga,
                    'id_lomba' => $lombaExpired->id_lomba,
                    'tanggal_daftar' => $fixedNow->subHours(3),
                    'status' => 'Menunggu',
                ]);
            }

            $lombaFuture = $this->createLombaWithJadwal('Individu', $fixedNow->addHour(), 'Dibuka');
            $lombaNonaktif = $this->createLombaWithJadwal('Beregu', $fixedNow->subHour(), 'Nonaktif');
            $lombaSelesai = $this->createLombaWithJadwal('Individu', $fixedNow->subHour(), 'Selesai');

            $this->artisan('lomba:close-expired-registrations')->assertSuccessful();

            $this->assertSame('Selesai', $lombaExpired->fresh()->status);
            $this->assertSame(1, TimLomba::where('id_lomba', $lombaExpired->id_lomba)->count());
            $this->assertSame('Dibuka', $lombaFuture->fresh()->status);
            $this->assertSame('Nonaktif', $lombaNonaktif->fresh()->status);
            $this->assertSame('Selesai', $lombaSelesai->fresh()->status);

            // Jalankan kedua kali -> tidak membuat tim duplikat.
            $this->artisan('lomba:close-expired-registrations')->assertSuccessful();
            $this->assertSame(1, TimLomba::where('id_lomba', $lombaExpired->id_lomba)->count());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_beranda_and_dashboard_only_return_truly_ongoing_matches_and_empty_message(): void
    {
        $fixedNow = CarbonImmutable::create(2026, 8, 17, 14, 0, 0, self::TIMEZONE);
        CarbonImmutable::setTestNow($fixedNow);

        try {
            $lombaAktif = $this->createLombaWithJadwal('Individu', $fixedNow->subHours(2), 'Dibuka', false);
            $lombaNonaktif = $this->createLombaWithJadwal('Individu', $fixedNow->subHours(2), 'Nonaktif', false);
            $lombaArsip = $this->createLombaWithJadwal('Individu', $fixedNow->subHours(2), 'Dibuka', true);

            $jadwalAktif = $lombaAktif->jadwal()->firstOrFail();

            // 1. Benar-benar sedang berlangsung saat ini
            $idAktif = DB::table('pertandingan')->insertGetId([
                'id_lomba' => $lombaAktif->id_lomba,
                'id_jadwal' => $jadwalAktif->id_jadwal,
                'peserta_1' => 'Andi',
                'peserta_2' => 'Budi',
                'babak' => 'Final',
                'waktu_mulai' => $fixedNow->subMinutes(15)->format('Y-m-d H:i:s'),
                'waktu_selesai' => $fixedNow->addMinutes(30)->format('Y-m-d H:i:s'),
                'status' => 'Berlangsung',
                'created_at' => $fixedNow,
                'updated_at' => $fixedNow,
            ]);

            // 2. Status masih Berlangsung di DB, tetapi waktu_selesai sudah lewat
            DB::table('pertandingan')->insert([
                'id_lomba' => $lombaAktif->id_lomba,
                'id_jadwal' => $jadwalAktif->id_jadwal,
                'peserta_1' => 'Cici',
                'peserta_2' => 'Dedi',
                'babak' => 'Penyisihan',
                'waktu_mulai' => $fixedNow->subHours(2)->format('Y-m-d H:i:s'),
                'waktu_selesai' => $fixedNow->subMinutes(5)->format('Y-m-d H:i:s'),
                'status' => 'Berlangsung',
                'created_at' => $fixedNow,
                'updated_at' => $fixedNow,
            ]);

            // 2b. Status Berlangsung di DB, tetapi waktu_mulai belum tercapai (sebelum mulai)
            DB::table('pertandingan')->insert([
                'id_lomba' => $lombaAktif->id_lomba,
                'id_jadwal' => $jadwalAktif->id_jadwal,
                'peserta_1' => 'Kiki',
                'peserta_2' => 'Lina',
                'babak' => 'Penyisihan',
                'waktu_mulai' => $fixedNow->addMinutes(15)->format('Y-m-d H:i:s'),
                'waktu_selesai' => $fixedNow->addMinutes(45)->format('Y-m-d H:i:s'),
                'status' => 'Berlangsung',
                'created_at' => $fixedNow,
                'updated_at' => $fixedNow,
            ]);

            // 3. Status Selesai (fallback tidak boleh mengambil ini)
            DB::table('pertandingan')->insert([
                'id_lomba' => $lombaAktif->id_lomba,
                'id_jadwal' => $jadwalAktif->id_jadwal,
                'peserta_1' => 'Eko',
                'peserta_2' => 'Fajar',
                'babak' => 'Semifinal',
                'waktu_mulai' => $fixedNow->subHours(3)->format('Y-m-d H:i:s'),
                'waktu_selesai' => $fixedNow->subHours(2)->format('Y-m-d H:i:s'),
                'status' => 'Selesai',
                'created_at' => $fixedNow,
                'updated_at' => $fixedNow,
            ]);

            // 4. Lomba Nonaktif dan Lomba Arsip
            DB::table('pertandingan')->insert([
                'id_lomba' => $lombaNonaktif->id_lomba,
                'peserta_1' => 'Gina',
                'peserta_2' => 'Hani',
                'waktu_mulai' => $fixedNow->subMinutes(10)->format('Y-m-d H:i:s'),
                'waktu_selesai' => $fixedNow->addMinutes(20)->format('Y-m-d H:i:s'),
                'status' => 'Berlangsung',
                'created_at' => $fixedNow,
                'updated_at' => $fixedNow,
            ]);
            DB::table('pertandingan')->insert([
                'id_lomba' => $lombaArsip->id_lomba,
                'peserta_1' => 'Indra',
                'peserta_2' => 'Joko',
                'waktu_mulai' => $fixedNow->subMinutes(10)->format('Y-m-d H:i:s'),
                'waktu_selesai' => $fixedNow->addMinutes(20)->format('Y-m-d H:i:s'),
                'status' => 'Berlangsung',
                'created_at' => $fixedNow,
                'updated_at' => $fixedNow,
            ]);

            // Beranda publik hanya menampilkan 1 pertandingan aktif.
            $this->getJson('/api/beranda')
                ->assertOk()
                ->assertJsonCount(1, 'data.sedang_berlangsung')
                ->assertJsonPath('data.sedang_berlangsung.0.id_pertandingan', $idAktif)
                ->assertJsonPath('data.sedang_berlangsung_message', null);

            // Dashboard manajemen juga hanya menampilkan 1 pertandingan aktif.
            Sanctum::actingAs($this->adminAkun);
            $this->getJson('/api/admin/dashboard')
                ->assertOk()
                ->assertJsonCount(1, 'data.sedang_berlangsung')
                ->assertJsonPath('data.sedang_berlangsung.0.id_pertandingan', $idAktif)
                ->assertJsonPath('data.sedang_berlangsung_message', null);

            // Ketika pertandingan aktif selesai, tidak ada fallback pertandingan terakhir & pesan kosong muncul.
            DB::table('pertandingan')->where('id_pertandingan', $idAktif)->update(['status' => 'Selesai']);

            $this->getJson('/api/beranda')
                ->assertOk()
                ->assertJsonCount(0, 'data.sedang_berlangsung')
                ->assertJsonPath('data.sedang_berlangsung_message', 'Tidak ada pertandingan yang sedang berlangsung.');

            $this->getJson('/api/admin/dashboard')
                ->assertOk()
                ->assertJsonCount(0, 'data.sedang_berlangsung')
                ->assertJsonPath('data.sedang_berlangsung_message', 'Tidak ada pertandingan yang sedang berlangsung.');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
