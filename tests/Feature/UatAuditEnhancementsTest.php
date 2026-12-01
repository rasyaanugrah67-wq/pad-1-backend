<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AnggotaPendaftaran;
use App\Models\Iuran;
use App\Models\KategoriLomba;
use App\Models\Lomba;
use App\Models\Pembayaran;
use App\Models\Pendaftaran;
use App\Models\Periode;
use App\Models\Role;
use App\Models\TagihanIuran;
use App\Models\TimLomba;
use App\Models\Warga;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UatAuditEnhancementsTest extends TestCase
{
    use DatabaseTransactions;

    protected Akun $adminAkun;
    protected Akun $panitiaAkun;
    protected Akun $wargaAkun1;
    protected Akun $wargaAkun2;
    protected Warga $warga1;
    protected Warga $warga2;
    protected Warga $warga3;
    protected Warga $warga4;
    protected Periode $periodeLama;
    protected Periode $periodeAktif;
    protected KategoriLomba $kategori;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['nama_role' => 'Admin']);
        $panitiaRole = Role::firstOrCreate(['nama_role' => 'Panitia']);
        $wargaRole = Role::firstOrCreate(['nama_role' => 'Warga']);

        $idRt = (int) (DB::table('rt')->value('id_rt') ?? 1);

        $this->warga1 = Warga::create([
            'id_rt' => $idRt,
            'nik' => '9999000011110001',
            'nama' => 'UAT Warga Satu',
            'tempat_lahir' => 'Bandung',
            'no_hp' => '081299990001',
            'alamat' => 'Jl. Rahasia No. 1',
            'jenis_kelamin' => 'L',
            'tanggal_lahir' => '1991-01-01',
            'status' => 'Aktif',
        ]);

        $this->warga2 = Warga::create([
            'id_rt' => $idRt,
            'nik' => '9999000011110002',
            'nama' => 'UAT Warga Dua',
            'tempat_lahir' => 'Jakarta',
            'no_hp' => '081299990002',
            'alamat' => 'Jl. Rahasia No. 2',
            'jenis_kelamin' => 'P',
            'tanggal_lahir' => '1992-02-02',
            'status' => 'Aktif',
        ]);

        $this->warga3 = Warga::create([
            'id_rt' => $idRt,
            'nik' => '9999000011110003',
            'nama' => 'UAT Warga Tiga',
            'tempat_lahir' => 'Surabaya',
            'no_hp' => '081299990003',
            'alamat' => 'Jl. Rahasia No. 3',
            'jenis_kelamin' => 'L',
            'tanggal_lahir' => '1993-03-03',
            'status' => 'Aktif',
        ]);

        $this->warga4 = Warga::create([
            'id_rt' => $idRt,
            'nik' => '9999000011110004',
            'nama' => 'UAT Warga Empat',
            'tempat_lahir' => 'Medan',
            'no_hp' => '081299990004',
            'alamat' => 'Jl. Rahasia No. 4',
            'jenis_kelamin' => 'P',
            'tanggal_lahir' => '1994-04-04',
            'status' => 'Aktif',
        ]);

        $this->adminAkun = Akun::create([
            'id_warga' => $this->warga3->id_warga,
            'id_role' => $adminRole->id_role,
            'username' => 'uat_admin_audit',
            'password' => bcrypt('password123'),
            'status' => 'Aktif',
        ]);

        $this->panitiaAkun = Akun::create([
            'id_warga' => $this->warga4->id_warga,
            'id_role' => $panitiaRole->id_role,
            'username' => 'uat_panitia_audit',
            'password' => bcrypt('password123'),
            'status' => 'Aktif',
        ]);

        $this->wargaAkun1 = Akun::create([
            'id_warga' => $this->warga1->id_warga,
            'id_role' => $wargaRole->id_role,
            'username' => 'uat_warga_satu',
            'password' => bcrypt('password123'),
            'status' => 'Aktif',
        ]);

        $this->wargaAkun2 = Akun::create([
            'id_warga' => $this->warga2->id_warga,
            'id_role' => $wargaRole->id_role,
            'username' => 'uat_warga_dua',
            'password' => bcrypt('password123'),
            'status' => 'Aktif',
        ]);

        // Pastikan hanya periode pengujian kita yang berstatus Aktif di dalam transaksi ini.
        Periode::where('status', 'Aktif')->update(['status' => 'Selesai']);

        $this->periodeLama = Periode::create([
            'tahun' => 2095,
            'nama_kegiatan' => 'HUT RI Periode Lama',
            'status' => 'Selesai',
        ]);

        $this->periodeAktif = Periode::create([
            'tahun' => 2096,
            'nama_kegiatan' => 'HUT RI Periode Aktif',
            'status' => 'Aktif',
        ]);

        $this->kategori = KategoriLomba::firstOrCreate(['nama_kategori' => 'Dewasa']);
    }

    // =========================================================================
    // 1. TAGIHAN IURAN PERIODE AKTIF OTOMATIS
    // =========================================================================

    public function test_warga_hanya_melihat_tagihan_periode_aktif_dan_otomatis_mengikuti_pergantian_periode(): void
    {
        $iuranLama = Iuran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_periode' => $this->periodeLama->id_periode,
            'nama_iuran' => 'Iuran Periode Lama',
            'nominal' => 40000,
            'jatuh_tempo' => '2095-08-10',
            'status' => 'Belum Bayar',
            'is_aktif' => true,
        ]);

        $iuranAktif = Iuran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_periode' => $this->periodeAktif->id_periode,
            'nama_iuran' => 'Iuran Periode Aktif',
            'nominal' => 50000,
            'jatuh_tempo' => '2096-08-10',
            'status' => 'Belum Bayar',
            'is_aktif' => true,
        ]);

        Sanctum::actingAs($this->wargaAkun1);

        // Daftar iuran warga hanya menampilkan periode aktif.
        $resList = $this->getJson('/api/warga/iuran');
        $resList->assertOk()
            ->assertJsonPath('periode_aktif.id_periode', $this->periodeAktif->id_periode);

        $listIds = collect($resList->json('data'))->pluck('id_iuran')->all();
        $this->assertContains($iuranAktif->id_iuran, $listIds);
        $this->assertNotContains($iuranLama->id_iuran, $listIds);

        // Dropdown iuran aktif juga hanya menampilkan periode aktif.
        $resAktif = $this->getJson('/api/warga/iuran/aktif');
        $resAktif->assertOk();
        $aktifIds = collect($resAktif->json('data'))->pluck('id_iuran')->all();
        $this->assertContains($iuranAktif->id_iuran, $aktifIds);
        $this->assertNotContains($iuranLama->id_iuran, $aktifIds);

        // Ganti periode aktif ke periode baru -> otomatis berubah tanpa hardcode tahun.
        $this->periodeAktif->update(['status' => 'Selesai']);
        $periodeBaru = Periode::create([
            'tahun' => 2097,
            'nama_kegiatan' => 'HUT RI Periode Baru',
            'status' => 'Aktif',
        ]);
        $iuranBaru = Iuran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_periode' => $periodeBaru->id_periode,
            'nama_iuran' => 'Iuran Periode Baru',
            'nominal' => 60000,
            'jatuh_tempo' => '2097-08-10',
            'status' => 'Belum Bayar',
            'is_aktif' => true,
        ]);

        $resBaru = $this->getJson('/api/warga/iuran');
        $resBaru->assertOk()
            ->assertJsonPath('periode_aktif.id_periode', $periodeBaru->id_periode);

        $baruIds = collect($resBaru->json('data'))->pluck('id_iuran')->all();
        $this->assertSame([$iuranBaru->id_iuran], $baruIds);
    }

    public function test_manajemen_iuran_default_periode_aktif_dan_mendukung_filter_id_periode(): void
    {
        $iuranLama = Iuran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_periode' => $this->periodeLama->id_periode,
            'nama_iuran' => 'Iuran Lama Manajemen',
            'nominal' => 30000,
            'jatuh_tempo' => '2095-08-15',
            'status' => 'Belum Bayar',
            'is_aktif' => true,
        ]);

        $iuranAktif = Iuran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_periode' => $this->periodeAktif->id_periode,
            'nama_iuran' => 'Iuran Aktif Manajemen',
            'nominal' => 55000,
            'jatuh_tempo' => '2096-08-15',
            'status' => 'Belum Bayar',
            'is_aktif' => true,
        ]);

        Sanctum::actingAs($this->adminAkun);

        // Default: hanya periode aktif
        $resDefault = $this->getJson('/api/manajemen/iuran?search=UAT+Warga+Satu');
        $resDefault->assertOk();
        $defaultIds = collect($resDefault->json('data.data'))->pluck('id_iuran')->all();
        $this->assertContains($iuranAktif->id_iuran, $defaultIds);
        $this->assertNotContains($iuranLama->id_iuran, $defaultIds);

        // Filter id_periode tertentu
        $resLama = $this->getJson('/api/manajemen/iuran?search=UAT+Warga+Satu&id_periode=' . $this->periodeLama->id_periode);
        $resLama->assertOk();
        $lamaIds = collect($resLama->json('data.data'))->pluck('id_iuran')->all();
        $this->assertContains($iuranLama->id_iuran, $lamaIds);
        $this->assertNotContains($iuranAktif->id_iuran, $lamaIds);

        // semua_periode=1 menampilkan keduanya
        $resSemua = $this->getJson('/api/manajemen/iuran?search=UAT+Warga+Satu&semua_periode=1');
        $resSemua->assertOk();
        $semuaIds = collect($resSemua->json('data.data'))->pluck('id_iuran')->all();
        $this->assertContains($iuranLama->id_iuran, $semuaIds);
        $this->assertContains($iuranAktif->id_iuran, $semuaIds);
    }

    // =========================================================================
    // 2. SORTING IURAN (6 OPSI + VALIDASI WHITELIST)
    // =========================================================================

    public function test_sorting_iuran_warga_dan_manajemen_dengan_enam_opsi_serta_validasi(): void
    {
        $iuranLunas = Iuran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_periode' => $this->periodeAktif->id_periode,
            'nama_iuran' => 'Iuran A Lunas',
            'nominal' => 100000,
            'jatuh_tempo' => '2096-08-30',
            'status' => 'Sudah Bayar',
            'is_aktif' => true,
        ]);
        $iuranLunas->created_at = now()->subDays(3);
        $iuranLunas->save();

        $iuranMenunggu = Iuran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_periode' => $this->periodeAktif->id_periode,
            'nama_iuran' => 'Iuran B Menunggu',
            'nominal' => 25000,
            'jatuh_tempo' => '2096-08-05',
            'status' => 'Belum Bayar',
            'is_aktif' => true,
        ]);
        $iuranMenunggu->created_at = now()->subDays(2);
        $iuranMenunggu->save();

        Pembayaran::create([
            'id_iuran' => $iuranMenunggu->id_iuran,
            'tanggal_bayar' => now()->subDay(),
            'nominal' => 25000,
            'metode' => 'QRIS',
            'status_verifikasi' => 'Menunggu',
        ]);

        $iuranBelum = Iuran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_periode' => $this->periodeAktif->id_periode,
            'nama_iuran' => 'Iuran C Belum',
            'nominal' => 50000,
            'jatuh_tempo' => '2096-08-15',
            'status' => 'Belum Bayar',
            'is_aktif' => true,
        ]);
        $iuranBelum->created_at = now()->subDay();
        $iuranBelum->save();

        Sanctum::actingAs($this->wargaAkun1);

        // terbaru
        $this->assertSame(
            [$iuranBelum->id_iuran, $iuranMenunggu->id_iuran, $iuranLunas->id_iuran],
            collect($this->getJson('/api/warga/iuran?sort=terbaru')->assertOk()->json('data'))->pluck('id_iuran')->all()
        );

        // terlama
        $this->assertSame(
            [$iuranLunas->id_iuran, $iuranMenunggu->id_iuran, $iuranBelum->id_iuran],
            collect($this->getJson('/api/warga/iuran?sort=terlama')->assertOk()->json('data'))->pluck('id_iuran')->all()
        );

        // nominal_tertinggi
        $this->assertSame(
            [$iuranLunas->id_iuran, $iuranBelum->id_iuran, $iuranMenunggu->id_iuran],
            collect($this->getJson('/api/warga/iuran?sort=nominal_tertinggi')->assertOk()->json('data'))->pluck('id_iuran')->all()
        );

        // nominal_terendah
        $this->assertSame(
            [$iuranMenunggu->id_iuran, $iuranBelum->id_iuran, $iuranLunas->id_iuran],
            collect($this->getJson('/api/warga/iuran?sort=nominal_terendah')->assertOk()->json('data'))->pluck('id_iuran')->all()
        );

        // jatuh_tempo_terdekat
        $this->assertSame(
            [$iuranMenunggu->id_iuran, $iuranBelum->id_iuran, $iuranLunas->id_iuran],
            collect($this->getJson('/api/warga/iuran?sort=jatuh_tempo_terdekat')->assertOk()->json('data'))->pluck('id_iuran')->all()
        );

        // status_pembayaran (Belum Lunas -> Menunggu Konfirmasi -> Lunas)
        $this->assertSame(
            [$iuranBelum->id_iuran, $iuranMenunggu->id_iuran, $iuranLunas->id_iuran],
            collect($this->getJson('/api/warga/iuran?sort=status_pembayaran')->assertOk()->json('data'))->pluck('id_iuran')->all()
        );

        // Whitelist validation
        $this->getJson('/api/warga/iuran?sort=invalid_sort')->assertStatus(422);

        // Cek juga pada endpoint manajemen
        Sanctum::actingAs($this->adminAkun);
        $this->assertSame(
            [$iuranLunas->id_iuran, $iuranBelum->id_iuran, $iuranMenunggu->id_iuran],
            collect($this->getJson('/api/manajemen/iuran?search=UAT+Warga+Satu&sort=nominal_tertinggi')->assertOk()->json('data.data'))->pluck('id_iuran')->all()
        );
        $this->getJson('/api/manajemen/iuran?sort=drop_table')->assertStatus(422);
    }

    // =========================================================================
    // 3. HISTORI GABUNGAN IURAN DAN PEMBAYARAN (WARGA & MANAJEMEN)
    // =========================================================================

    public function test_histori_gabungan_warga_dan_manajemen_mencakup_semua_periode_ditolak_diterima_dan_nonaktif(): void
    {
        // 1) Tagihan periode lama: pernah ditolak lalu diterima (Lunas)
        $iuranLunas = Iuran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_periode' => $this->periodeLama->id_periode,
            'nama_iuran' => 'Iuran Lama Lunas',
            'nominal' => 50000,
            'jatuh_tempo' => '2095-08-10',
            'status' => 'Sudah Bayar',
            'is_aktif' => true,
        ]);

        Pembayaran::create([
            'id_iuran' => $iuranLunas->id_iuran,
            'tanggal_bayar' => now()->subDays(10),
            'nominal' => 50000,
            'metode' => 'Transfer',
            'status_verifikasi' => 'Ditolak',
            'diverifikasi_oleh' => $this->panitiaAkun->id_akun,
            'tanggal_verifikasi' => now()->subDays(9),
        ]);

        Pembayaran::create([
            'id_iuran' => $iuranLunas->id_iuran,
            'tanggal_bayar' => now()->subDays(8),
            'nominal' => 50000,
            'metode' => 'QRIS',
            'status_verifikasi' => 'Diterima',
            'diverifikasi_oleh' => $this->adminAkun->id_akun,
            'tanggal_verifikasi' => now()->subDays(7),
        ]);

        // 2) Tagihan periode aktif: dinonaktifkan
        $iuranNonaktif = Iuran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_periode' => $this->periodeAktif->id_periode,
            'nama_iuran' => 'Iuran Dinonaktifkan',
            'nominal' => 35000,
            'jatuh_tempo' => '2096-08-20',
            'status' => 'Belum Bayar',
            'is_aktif' => false,
        ]);

        // 3) Tagihan periode aktif: pembayaran terakhir Ditolak
        $iuranDitolak = Iuran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_periode' => $this->periodeAktif->id_periode,
            'nama_iuran' => 'Iuran Pembayaran Ditolak',
            'nominal' => 45000,
            'jatuh_tempo' => '2096-08-25',
            'status' => 'Belum Bayar',
            'is_aktif' => true,
        ]);

        Pembayaran::create([
            'id_iuran' => $iuranDitolak->id_iuran,
            'tanggal_bayar' => now()->subDays(2),
            'nominal' => 45000,
            'metode' => 'Transfer',
            'status_verifikasi' => 'Ditolak',
            'diverifikasi_oleh' => $this->panitiaAkun->id_akun,
            'tanggal_verifikasi' => now()->subDay(),
        ]);

        // Warga akses /api/warga/iuran/histori
        Sanctum::actingAs($this->wargaAkun1);

        $resWarga = $this->getJson('/api/warga/iuran/histori');
        $resWarga->assertOk();

        $items = collect($resWarga->json('data.data'))->keyBy('id_iuran');
        $this->assertTrue($items->has($iuranLunas->id_iuran));
        $this->assertTrue($items->has($iuranNonaktif->id_iuran));
        $this->assertTrue($items->has($iuranDitolak->id_iuran));

        // Cek detail item lunas (pernah ditolak)
        $itemLunas = $items[$iuranLunas->id_iuran];
        $this->assertSame(2095, (int) $itemLunas['periode']['tahun']);
        $this->assertSame('Lunas', $itemLunas['status_pembayaran']);
        $this->assertSame('uat_admin_audit', $itemLunas['diverifikasi_oleh']);
        $this->assertNotNull($itemLunas['tanggal_verifikasi']);
        $this->assertTrue($itemLunas['ada_pembayaran_ditolak']);
        $this->assertSame(1, $itemLunas['jumlah_pembayaran_ditolak']);
        $this->assertCount(2, $itemLunas['riwayat_pembayaran']);

        // Cek item nonaktif & item ditolak
        $this->assertSame('Dinonaktifkan', $items[$iuranNonaktif->id_iuran]['status_pembayaran']);
        $this->assertFalse($items[$iuranNonaktif->id_iuran]['is_aktif']);
        $this->assertSame('Ditolak', $items[$iuranDitolak->id_iuran]['status_pembayaran']);

        // Warga tidak boleh mengakses histori manajemen
        $this->getJson('/api/manajemen/iuran/histori')->assertForbidden();

        // Admin & Panitia dapat mengakses histori manajemen lintas periode
        Sanctum::actingAs($this->panitiaAkun);
        $resManajemen = $this->getJson('/api/manajemen/iuran/histori?id_warga=' . $this->warga1->id_warga);
        $resManajemen->assertOk();
        $manajemenItems = collect($resManajemen->json('data.data'))->keyBy('id_iuran');
        $this->assertTrue($manajemenItems->has($iuranLunas->id_iuran));
        $this->assertTrue($manajemenItems->has($iuranNonaktif->id_iuran));
        $this->assertTrue($manajemenItems->has($iuranDitolak->id_iuran));
        $this->assertSame('UAT Warga Satu', $manajemenItems[$iuranLunas->id_iuran]['nama_kepala_keluarga']);
    }

    // =========================================================================
    // 4. ANGGOTA TIM PADA PENDAFTARAN LOMBA BEREGU (OTOMATIS + LEGACY + PRIVASI)
    // =========================================================================

    public function test_info_tim_beregu_otomatis_legacy_individu_privasi_warga_dan_search(): void
    {
        $lombaIndividu = Lomba::create([
            'id_periode' => $this->periodeAktif->id_periode,
            'id_kategori' => $this->kategori->id_kategori,
            'nama_lomba' => 'UAT Balap Karung Individu',
            'jenis_pendaftaran' => 'individu',
            'kapasitas_peserta' => 20,
            'status' => 'Dibuka',
        ]);

        $lombaBeregu = Lomba::create([
            'id_periode' => $this->periodeAktif->id_periode,
            'id_kategori' => $this->kategori->id_kategori,
            'nama_lomba' => 'UAT Tarik Tambang Beregu',
            'jenis_pendaftaran' => 'beregu',
            'kapasitas_peserta' => 4,
            'batas_anggota_tim' => 2,
            'status' => 'Dibuka',
        ]);

        // Pendaftaran Individu
        $pendaftaranIndividu = Pendaftaran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_lomba' => $lombaIndividu->id_lomba,
            'tanggal_daftar' => now(),
            'status' => 'Diterima',
        ]);

        // Pendaftaran Beregu Otomatis: Tim Garuda (2 aktif + 1 Ditolak + 1 Dibatalkan)
        $tim = TimLomba::create([
            'id_lomba' => $lombaBeregu->id_lomba,
            'nama_tim' => 'Tim Garuda UAT',
        ]);

        $pendaftaranTim1 = Pendaftaran::create([
            'id_warga' => $this->warga1->id_warga,
            'id_lomba' => $lombaBeregu->id_lomba,
            'id_tim' => $tim->id_tim,
            'tanggal_daftar' => now(),
            'status' => 'Diterima',
        ]);

        Pendaftaran::create([
            'id_warga' => $this->warga2->id_warga,
            'id_lomba' => $lombaBeregu->id_lomba,
            'id_tim' => $tim->id_tim,
            'tanggal_daftar' => now(),
            'status' => 'Menunggu',
        ]);

        Pendaftaran::create([
            'id_warga' => $this->warga3->id_warga,
            'id_lomba' => $lombaBeregu->id_lomba,
            'id_tim' => $tim->id_tim,
            'tanggal_daftar' => now(),
            'status' => 'Ditolak',
        ]);

        Pendaftaran::create([
            'id_warga' => $this->warga4->id_warga,
            'id_lomba' => $lombaBeregu->id_lomba,
            'id_tim' => $tim->id_tim,
            'tanggal_daftar' => now(),
            'status' => 'Dibatalkan',
        ]);

        // Pendaftaran Beregu Legacy (nama_tim + anggota_pendaftaran dengan 1 duplikat pendaftar)
        $pendaftaranLegacy = Pendaftaran::create([
            'id_warga' => $this->warga2->id_warga,
            'id_lomba' => $lombaBeregu->id_lomba,
            'nama_tim' => 'Tim Legacy UAT',
            'tanggal_daftar' => now(),
            'status' => 'Diterima',
        ]);

        AnggotaPendaftaran::create([
            'id_pendaftaran' => $pendaftaranLegacy->id_pendaftaran,
            'nama' => 'UAT Warga Dua',
            'no_hp' => '081299990002',
        ]);
        AnggotaPendaftaran::create([
            'id_pendaftaran' => $pendaftaranLegacy->id_pendaftaran,
            'nama' => 'Anggota Legacy Ekstra',
            'no_hp' => '081200009999',
        ]);

        // 1) Endpoint Warga: Individu tidak punya info_tim; Beregu punya info_tim tanpa data sensitif & tanpa Ditolak/Dibatalkan
        Sanctum::actingAs($this->wargaAkun1);

        $resWargaIndividu = $this->getJson('/api/warga/pendaftaran/' . $pendaftaranIndividu->id_pendaftaran);
        $resWargaIndividu->assertOk()
            ->assertJsonMissingPath('data.info_tim');

        $resWargaBeregu = $this->getJson('/api/warga/pendaftaran/' . $pendaftaranTim1->id_pendaftaran);
        $resWargaBeregu->assertOk()
            ->assertJsonPath('data.nama_tim', 'Tim Garuda UAT')
            ->assertJsonPath('data.info_tim.nama_tim', 'Tim Garuda UAT')
            ->assertJsonPath('data.info_tim.ketua_tim', null)
            ->assertJsonPath('data.info_tim.jumlah_anggota', 2);

        $anggotaWarga = $resWargaBeregu->json('data.info_tim.anggota_tim');
        $this->assertCount(2, $anggotaWarga);
        $this->assertEqualsCanonicalizing(
            ['UAT Warga Satu', 'UAT Warga Dua'],
            collect($anggotaWarga)->pluck('nama')->all()
        );
        // Pastikan tidak ada data sensitif pada endpoint Warga
        foreach ($anggotaWarga as $member) {
            $this->assertSame(['id_warga', 'nama', 'status_pendaftaran'], array_keys($member));
            $this->assertArrayNotHasKey('nik', $member);
            $this->assertArrayNotHasKey('no_hp', $member);
            $this->assertArrayNotHasKey('alamat', $member);
            $this->assertArrayNotHasKey('tanggal_lahir', $member);
        }

        // Cek GET /api/warga/pendaftaran sebagai Warga 2 (memiliki pendaftaran legacy dengan relasi anggota + ketua_tim)
        Sanctum::actingAs($this->wargaAkun2);
        $resWarga2List = $this->getJson('/api/warga/pendaftaran');
        $resWarga2List->assertOk();

        $warga2Items = collect($resWarga2List->json('data'))->keyBy('id_pendaftaran');
        $legacyItemWarga = $warga2Items->get($pendaftaranLegacy->id_pendaftaran);
        $this->assertNotNull($legacyItemWarga);

        // Relasi `anggota` pada endpoint Warga tidak boleh mengekspos `no_hp`, namun nama tetap ada
        $this->assertNotEmpty($legacyItemWarga['anggota']);
        foreach ($legacyItemWarga['anggota'] as $rawAnggota) {
            $this->assertArrayHasKey('nama', $rawAnggota);
            $this->assertArrayNotHasKey('no_hp', $rawAnggota);
        }

        // `info_tim.ketua_tim` & `info_tim.anggota_tim` pada endpoint Warga tidak boleh mengekspos `no_hp`
        $this->assertSame('UAT Warga Dua', $legacyItemWarga['info_tim']['ketua_tim']['nama']);
        $this->assertArrayNotHasKey('no_hp', $legacyItemWarga['info_tim']['ketua_tim']);
        $this->assertEqualsCanonicalizing(
            ['UAT Warga Dua', 'Anggota Legacy Ekstra'],
            collect($legacyItemWarga['info_tim']['anggota_tim'])->pluck('nama')->all()
        );
        foreach ($legacyItemWarga['info_tim']['anggota_tim'] as $member) {
            $this->assertSame(['id_warga', 'nama', 'status_pendaftaran'], array_keys($member));
            $this->assertArrayNotHasKey('no_hp', $member);
        }

        // Pendaftaran legacy berstatus Ditolak tetap tampil di riwayat, tetapi tidak memiliki anggota aktif di info_tim
        $pendaftaranLegacyDitolak = Pendaftaran::create([
            'id_warga' => $this->warga2->id_warga,
            'id_lomba' => $lombaBeregu->id_lomba,
            'nama_tim' => 'Tim Legacy Ditolak',
            'tanggal_daftar' => now()->subMinute(),
            'status' => 'Ditolak',
        ]);
        AnggotaPendaftaran::create([
            'id_pendaftaran' => $pendaftaranLegacyDitolak->id_pendaftaran,
            'nama' => 'Anggota Tim Ditolak',
            'no_hp' => '081200008888',
        ]);
        $resWarga2DetailDitolak = $this->getJson('/api/warga/pendaftaran/' . $pendaftaranLegacyDitolak->id_pendaftaran);
        $resWarga2DetailDitolak->assertOk()
            ->assertJsonPath('data.status', 'Ditolak')
            ->assertJsonPath('data.info_tim.jumlah_anggota', 0)
            ->assertJsonPath('data.info_tim.anggota_tim', []);
        $this->assertArrayNotHasKey('no_hp', $resWarga2DetailDitolak->json('data.anggota.0'));

        // 2) Endpoint Admin/Panitia: detail beregu otomatis, detail legacy (dedup + ketua_tim), byLomba, dan search tim otomatis
        Sanctum::actingAs($this->adminAkun);

        $resAdminDetail = $this->getJson('/api/admin/pendaftaran/' . $pendaftaranTim1->id_pendaftaran);
        $resAdminDetail->assertOk()
            ->assertJsonPath('data.info_tim.nama_tim', 'Tim Garuda UAT')
            ->assertJsonPath('data.info_tim.ketua_tim', null)
            ->assertJsonPath('data.info_tim.jumlah_anggota', 2);
        $this->assertArrayHasKey('no_hp', $resAdminDetail->json('data.info_tim.anggota_tim.0'));

        // Detail legacy: ketua_tim = pendaftar utama (tetap punya no_hp untuk Admin), relasi anggota tetap punya no_hp, anggota dedup jadi 2
        $resLegacy = $this->getJson('/api/admin/pendaftaran/' . $pendaftaranLegacy->id_pendaftaran);
        $resLegacy->assertOk()
            ->assertJsonPath('data.info_tim.nama_tim', 'Tim Legacy UAT')
            ->assertJsonPath('data.info_tim.ketua_tim.nama', 'UAT Warga Dua')
            ->assertJsonPath('data.info_tim.jumlah_anggota', 2);
        $this->assertArrayHasKey('no_hp', $resLegacy->json('data.info_tim.ketua_tim'));
        $this->assertArrayHasKey('no_hp', $resLegacy->json('data.anggota.0'));

        // Search nama tim otomatis pada GET /api/admin/pendaftaran
        $resSearchTim = $this->getJson('/api/admin/pendaftaran?search=Tim+Garuda+UAT');
        $resSearchTim->assertOk();
        $searchIds = collect($resSearchTim->json('data.data'))->pluck('id_pendaftaran')->all();
        $this->assertContains($pendaftaranTim1->id_pendaftaran, $searchIds);

        // Search nama anggota tim otomatis
        $resSearchMember = $this->getJson('/api/admin/pendaftaran?search=UAT+Warga+Dua');
        $resSearchMember->assertOk();
        $memberSearchIds = collect($resSearchMember->json('data.data'))->pluck('id_pendaftaran')->all();
        $this->assertContains($pendaftaranTim1->id_pendaftaran, $memberSearchIds);

        // Endpoint byLomba Panitia
        Sanctum::actingAs($this->panitiaAkun);
        $resByLomba = $this->getJson('/api/panitia/lomba/' . $lombaBeregu->id_lomba . '/pendaftaran');
        $resByLomba->assertOk();
        $byLombaItems = collect($resByLomba->json('data.data'))->keyBy('id_pendaftaran');
        $this->assertSame('Tim Garuda UAT', $byLombaItems[$pendaftaranTim1->id_pendaftaran]['info_tim']['nama_tim']);
        $this->assertSame(2, $byLombaItems[$pendaftaranTim1->id_pendaftaran]['info_tim']['jumlah_anggota']);

        // Endpoint byLomba untuk lomba individu tidak menyertakan info_tim
        $resByLombaIndividu = $this->getJson('/api/panitia/lomba/' . $lombaIndividu->id_lomba . '/pendaftaran');
        $resByLombaIndividu->assertOk();
        $individuItem = collect($resByLombaIndividu->json('data.data'))->firstWhere('id_pendaftaran', $pendaftaranIndividu->id_pendaftaran);
        $this->assertNotNull($individuItem);
        $this->assertArrayNotHasKey('info_tim', $individuItem);
    }
}
