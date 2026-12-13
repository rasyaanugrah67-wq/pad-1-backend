<?php

namespace Database\Seeders;

use App\Models\Akun;
use App\Models\AlbumDokumentasi;
use App\Models\BannerHutRi;
use App\Models\DetailLomba;
use App\Models\Iuran;
use App\Models\JadwalLomba;
use App\Models\KategoriLomba;
use App\Models\Kepanitiaan;
use App\Models\LogoHutRi;
use App\Models\Lomba;
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\Pemenang;
use App\Models\Pendaftaran;
use App\Models\PengaturanPembayaran;
use App\Models\Pengumuman;
use App\Models\Periode;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\TagihanIuran;
use App\Models\TimLomba;
use App\Models\Warga;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DemoPadSeeder extends Seeder
{
    private const TIMEZONE = 'Asia/Jakarta';
    private const DEMO_NIK_PREFIX = '320599';
    private const DEMO_WARGA_PASSWORD = 'WargaDemo2026!';
    private const DEMO_IURAN_NOMINAL = 75000;

    public function run(): void
    {
        DB::transaction(function () {
            $now = CarbonImmutable::now(self::TIMEZONE);
            $today = $now->toDateString();

            // 1. Ambil referensi Role Warga (ID 3), RW 01, Admin, dan Panitia existing (tanpa membuat atau mengubah).
            $roleWarga = Role::where('id_role', 3)
                ->where('nama_role', 'Warga')
                ->firstOrFail();

            $adminAkun = Akun::whereHas('role', fn ($q) => $q->where('nama_role', 'Admin'))
                ->where('status', 'Aktif')
                ->orderBy('id_akun')
                ->first();

            if (!$adminAkun) {
                throw new RuntimeException('Akun Admin aktif tidak ditemukan.');
            }

            $panitiaAkuns = Akun::whereHas('role', fn ($q) => $q->where('nama_role', 'Panitia'))
                ->where('status', 'Aktif')
                ->whereNotNull('id_warga')
                ->orderBy('id_akun')
                ->get();

            if ($panitiaAkuns->isEmpty()) {
                throw new RuntimeException('Akun Panitia aktif tidak ditemukan.');
            }

            $rw = Rw::where('nomor_rw', '01')->first();
            if (!$rw) {
                throw new RuntimeException('RW 01 belum tersedia di database.');
            }

            // 2. Pastikan RT 01-05 tersedia di RW 01 (RT 01-03/04 existing tidak diubah).
            $rts = [];
            foreach (['01', '02', '03', '04', '05'] as $nomorRt) {
                $existingRt = Rt::where('id_rw', $rw->id_rw)
                    ->where('nomor_rt', $nomorRt)
                    ->first();

                if ($existingRt) {
                    $rts[$nomorRt] = $existingRt;
                    continue;
                }

                if (in_array($nomorRt, ['01', '02', '03'], true)) {
                    throw new RuntimeException("RT {$nomorRt} pada RW 01 tidak ditemukan.");
                }

                $rts[$nomorRt] = Rt::create([
                    'id_rw' => $rw->id_rw,
                    'nomor_rt' => $nomorRt,
                    'nama_rt' => 'RT ' . $nomorRt,
                    'nama_ketua' => 'Ketua RT ' . $nomorRt,
                    'nomor_whatsapp' => '0822000000' . $nomorRt,
                ]);
            }

            // 3. Validasi Periode 2026 existing (tanpa diubah) & siapkan Periode 2025 (Selesai).
            $periode2026 = Periode::where('tahun', 2026)
                ->where('status', 'Aktif')
                ->first();

            if (!$periode2026) {
                throw new RuntimeException('Periode 2026 berstatus Aktif tidak ditemukan.');
            }

            $periode2025 = Periode::where('tahun', 2025)->first();
            if ($periode2025) {
                if ($periode2025->status !== 'Selesai') {
                    throw new RuntimeException(
                        "Periode 2025 sudah tersedia dengan status '{$periode2025->status}', bukan 'Selesai'."
                    );
                }
            } else {
                $periode2025 = Periode::create([
                    'tahun' => 2025,
                    'nama_kegiatan' => 'Semarak HUT RI ke-80',
                    'deskripsi' => 'Peringatan Hari Kemerdekaan RI ke-80 Tingkat RW 01',
                    'tanggal_mulai' => '2025-08-01',
                    'tanggal_selesai' => '2025-08-18',
                    'status' => 'Selesai',
                ]);
            }

            // 4. Kepanitiaan periode 2026 menggunakan akun Panitia existing.
            foreach ($panitiaAkuns as $idx => $panitiaAkun) {
                Kepanitiaan::firstOrCreate(
                    [
                        'id_warga' => $panitiaAkun->id_warga,
                        'id_periode' => $periode2026->id_periode,
                    ],
                    [
                        'jabatan' => $idx === 0 ? 'Ketua Panitia' : 'Anggota Panitia',
                        'status' => 'Aktif',
                    ]
                );
            }

            // 5. Buat tepat 50 warga & 50 akun Warga demo (10 per RT 01-05) dengan proteksi konflik NIK/username.
            $demoWargaList = $this->seedDemoWargaAndAccounts($rts, $roleWarga);

            // 6. Banner HUT RI 2026 menggunakan Logo 2026 existing (tanpa mengubah status logo).
            $logo2026 = LogoHutRi::where('tahun', 2026)->first();
            $hasActiveBanner = BannerHutRi::where('status', 'Aktif')->exists();

            BannerHutRi::firstOrCreate(
                [
                    'id_periode' => $periode2026->id_periode,
                    'tahun' => 2026,
                    'judul' => 'Semarak HUT RI ke-81 RW 01',
                ],
                [
                    'id_logo' => $logo2026?->id_logo,
                    'deskripsi' => 'Bersatu Berdaulat, Rakyat Sejahtera, Indonesia Maju',
                    'tanggal_pelaksanaan' => '2026-08-17',
                    'gambar' => null,
                    'status' => $hasActiveBanner ? 'Nonaktif' : 'Aktif',
                ]
            );

            // 7. Pengaturan pembayaran (hanya isi jika belum ada).
            if (PengaturanPembayaran::count() === 0) {
                PengaturanPembayaran::create([
                    'nama_bank' => 'BCA',
                    'nomor_rekening' => '1234567890',
                    'atas_nama' => 'Bendahara Panitia HUT RI RW 01',
                    'qris_image' => null,
                ]);
            }

            // 8. Tagihan Iuran, Iuran, & Pembayaran (khusus 50 warga demo; 19 warga lama tidak tersentuh).
            $this->seedIuranDanPembayaran(
                $demoWargaList,
                $periode2025,
                $periode2026,
                $adminAkun,
                $panitiaAkuns->first(),
                $now
            );

            // 9. Kategori & Lomba (Periode 2025: 4 lomba historis; Periode 2026: 8 lomba demo aktif).
            $kategoriMap = $this->seedKategoriLomba();
            $lomba2025 = $this->seedLomba2025($periode2025, $kategoriMap, $demoWargaList);
            $lomba2026 = $this->seedLomba2026($periode2026, $kategoriMap, $demoWargaList, $now, $today);

            // 10. Pengumuman (Draft & Dipublikasi) serta Notifikasi warga demo.
            $this->seedPengumumanDanNotifikasi($periode2026, $adminAkun, $demoWargaList, $now);

            // 11. Album Dokumentasi (tanpa URL palsu & tanpa gambar bukti pembayaran).
            $this->seedAlbumDokumentasi($periode2025, $periode2026, $lomba2025[0] ?? null, $lomba2026[0] ?? null);
        });
    }

    /**
     * @param  array<string, Rt>  $rts
     * @return array<int, Warga>
     */
    private function seedDemoWargaAndAccounts(array $rts, Role $roleWarga): array
    {
        $passwordHash = Hash::make(self::DEMO_WARGA_PASSWORD);

        // Daftar final 50 warga & username demo (10 per RT: RT 01 s.d. RT 05) sesuai database lokal.
        $finalProfiles = [
            // RT 01
            ['Ahmad Fauzi', 'ahmadfauzi'],
            ['Siti Nurhaliza', 'sitinurhaliza'],
            ['Budi Hartono', 'budihartono'],
            ['Dewi Sartika', 'dewisartika'],
            ['Rizky Pratama', 'rizkypratama'],
            ['Putri Ayu Lestari', 'putriayulestari'],
            ['Hendra Gunawan', 'hendragunawan'],
            ['Ratna Sari Dewi', 'ratnasaridewi'],
            ['Arif Hidayat', 'arifhidayat'],
            ['Nurlaila Fitriani', 'nurlailafitriani'],
            // RT 02
            ['Dedi Kurniawan', 'dedikurniawan'],
            ['Maya Puspitasari', 'mayapuspitasari'],
            ['Eko Prasetyo', 'ekoprasetyo'],
            ['Rina Agustina', 'rinaagustina'],
            ['Fajar Nugraha', 'fajarnugraha'],
            ['Indah Permata', 'indahpermata'],
            ['Agus Salim', 'agussalim'],
            ['Sri Wahyuni', 'sriwahyuni'],
            ['Dimas Saputra', 'dimassaputra'],
            ['Yuni Kartika', 'yunikartika'],
            // RT 03
            ['Bambang Suryadi', 'bambangsuryadi'],
            ['Lilis Suryani', 'lilissuryani'],
            ['Irfan Maulana', 'irfanmaulana'],
            ['Nita Anggraini', 'nitaanggraini'],
            ['Taufik Rahman', 'taufikrahman'],
            ['Wulan Dari', 'wulandari'],
            ['Yoga Permana', 'yogapermana'],
            ['Anita Kusuma', 'anitakusuma'],
            ['Hendri Setiawan', 'hendrisetiawan'],
            ['Mega Rahmawati', 'megarahmawati'],
            // RT 04
            ['Wahyu Santoso', 'wahyusantoso'],
            ['Sari Melati', 'sarimelati'],
            ['Andre Wijaya', 'andrewijaya'],
            ['Dian Novita', 'diannovita'],
            ['Gilang Ramadhan', 'gilangramadhan'],
            ['Fitria Handayani', 'fitriahandayani'],
            ['Ilham Akbar', 'ilhamakbar'],
            ['Kartika Putri', 'kartikaputri'],
            ['Reza Pahlevi', 'rezapahlevi'],
            ['Silvia Marini', 'silviamarini'],
            // RT 05
            ['Bayu Segara', 'bayusegara'],
            ['Nadia Larasati', 'nadialarasati'],
            ['Dani Firmansyah', 'danifirmansyah'],
            ['Tari Wulandari', 'tariwulandari'],
            ['Lukman Hakim', 'lukmanhakim'],
            ['Vina Oktaviani', 'vinaoktaviani'],
            ['Galih Prakoso', 'galihprakoso'],
            ['Citra Maharani', 'citramaharani'],
            ['Rudi Hermawan', 'rudihermawan'],
            ['Eka Yulianti', 'ekayulianti'],
        ];

        $result = [];
        $counter = 1;

        foreach (['01', '02', '03', '04', '05'] as $nomorRt) {
            $rt = $rts[$nomorRt];

            for ($i = 1; $i <= 10; $i++) {
                [$nama, $username] = $finalProfiles[$counter - 1];
                $seq = str_pad((string) $counter, 2, '0', STR_PAD_LEFT);
                $nik = self::DEMO_NIK_PREFIX . $nomorRt . str_pad((string) $i, 2, '0', STR_PAD_LEFT) . '9000' . $seq;

                $existingWarga = Warga::where('nik', $nik)->first();
                $existingAkun = Akun::where('username', $username)->first();

                if ($existingWarga) {
                    $akunMilikWarga = Akun::where('id_warga', $existingWarga->id_warga)->first();
                    if (!$akunMilikWarga || $akunMilikWarga->username !== $username) {
                        throw new RuntimeException(
                            "Konflik NIK {$nik}: sudah dipakai record warga lain yang bukan milik DemoPadSeeder."
                        );
                    }
                }

                if ($existingAkun) {
                    $wargaMilikAkun = Warga::find($existingAkun->id_warga);
                    if (!$wargaMilikAkun || $wargaMilikAkun->nik !== $nik) {
                        throw new RuntimeException(
                            "Konflik username {$username}: sudah dipakai akun lain yang bukan milik DemoPadSeeder."
                        );
                    }
                }

                if (!$existingWarga) {
                    $existingWarga = Warga::create([
                        'id_rt' => $rt->id_rt,
                        'nik' => $nik,
                        'nama' => $nama,
                        'tempat_lahir' => 'Bandung',
                        'no_hp' => '08135500' . str_pad((string) $counter, 4, '0', STR_PAD_LEFT),
                        'alamat' => "Jl. Merdeka RT {$nomorRt} No. {$i}",
                        'jenis_kelamin' => $i % 2 === 0 ? 'P' : 'L',
                        'tanggal_lahir' => '199' . ($i % 9) . '-0' . (($i % 8) + 1) . '-1' . ($i % 9),
                        'status' => 'Aktif',
                    ]);
                } else {
                    $wargaUpdates = [];
                    if ($existingWarga->status !== 'Aktif') {
                        $wargaUpdates['status'] = 'Aktif';
                    }
                    if ($existingWarga->nama !== $nama) {
                        $wargaUpdates['nama'] = $nama;
                    }
                    if ($wargaUpdates !== []) {
                        $existingWarga->update($wargaUpdates);
                    }
                }

                if (!$existingAkun) {
                    Akun::create([
                        'id_warga' => $existingWarga->id_warga,
                        'id_role' => $roleWarga->id_role,
                        'username' => $username,
                        'password' => $passwordHash,
                        'status' => 'Aktif',
                    ]);
                } else {
                    $akunUpdates = [];
                    if ((int) $existingAkun->id_role !== (int) $roleWarga->id_role) {
                        $akunUpdates['id_role'] = $roleWarga->id_role;
                    }
                    if ($existingAkun->status !== 'Aktif') {
                        $akunUpdates['status'] = 'Aktif';
                    }
                    if (!Hash::check(self::DEMO_WARGA_PASSWORD, (string) $existingAkun->password)) {
                        $akunUpdates['password'] = $passwordHash;
                    }
                    if ($akunUpdates !== []) {
                        $existingAkun->update($akunUpdates);
                    }
                }

                $result[] = $existingWarga;
                $counter++;
            }
        }

        return $result;
    }

    /**
     * @param  array<int, Warga>  $demoWargaList
     */
    private function seedIuranDanPembayaran(
        array $demoWargaList,
        Periode $periode2025,
        Periode $periode2026,
        Akun $adminAkun,
        Akun $panitiaAkun,
        CarbonImmutable $now
    ): void {
        // Periode 2025
        $tagihan2025 = $this->firstOrCreateAndSyncTagihan(
            $periode2025->id_periode,
            'Iuran HUT RI ke-80 Tahun 2025',
            'Iuran HUT RI 2025 (Demo)',
            [
                'nominal' => self::DEMO_IURAN_NOMINAL,
                'jatuh_tempo' => '2025-08-10',
                'keterangan' => 'Tagihan iuran warga peringatan HUT RI ke-80',
                'target' => 'Tertentu',
                'is_aktif' => true,
                'created_by' => $adminAkun->id_akun,
            ]
        );

        foreach ($demoWargaList as $idx => $warga) {
            $isLunas = $idx < 40;
            $iuran = $this->syncDemoIuranRecord(Iuran::firstOrCreate(
                [
                    'id_tagihan' => $tagihan2025->id_tagihan,
                    'id_warga' => $warga->id_warga,
                ],
                [
                    'id_periode' => $periode2025->id_periode,
                    'nama_iuran' => $tagihan2025->nama_tagihan,
                    'nominal' => $tagihan2025->nominal,
                    'jatuh_tempo' => $tagihan2025->jatuh_tempo,
                    'keterangan' => $tagihan2025->keterangan,
                    'status' => $isLunas ? 'Sudah Bayar' : 'Belum Bayar',
                    'is_aktif' => true,
                ]
            ), $tagihan2025);

            if ($iuran->pembayaran()->exists()) {
                continue;
            }

            if ($isLunas) {
                Pembayaran::create([
                    'id_iuran' => $iuran->id_iuran,
                    'tanggal_bayar' => '2025-08-05 10:00:00',
                    'nominal' => $iuran->nominal,
                    'metode' => $idx % 2 === 0 ? 'QRIS' : 'Transfer BCA',
                    'bukti_bayar' => null,
                    'status_verifikasi' => 'Diterima',
                    'diverifikasi_oleh' => $adminAkun->id_akun,
                    'tanggal_verifikasi' => '2025-08-05 14:00:00',
                ]);
            } elseif ($idx < 45) {
                Pembayaran::create([
                    'id_iuran' => $iuran->id_iuran,
                    'tanggal_bayar' => '2025-08-08 11:00:00',
                    'nominal' => $iuran->nominal,
                    'metode' => 'Transfer BRI',
                    'bukti_bayar' => null,
                    'status_verifikasi' => 'Ditolak',
                    'diverifikasi_oleh' => $panitiaAkun->id_akun,
                    'tanggal_verifikasi' => '2025-08-08 15:00:00',
                ]);
            }
        }

        // Periode 2026 (Aktif) - Tagihan utama aktif
        $tagihan2026Aktif = $this->firstOrCreateAndSyncTagihan(
            $periode2026->id_periode,
            'Iuran Kebersihan & Lomba HUT RI ke-81',
            'Iuran Kebersihan & Lomba HUT RI 2026 (Demo)',
            [
                'nominal' => self::DEMO_IURAN_NOMINAL,
                'jatuh_tempo' => $now->addDays(14)->toDateString(),
                'keterangan' => 'Tagihan iuran warga peringatan HUT RI ke-81',
                'target' => 'Tertentu',
                'is_aktif' => true,
                'created_by' => $adminAkun->id_akun,
            ]
        );

        foreach ($demoWargaList as $idx => $warga) {
            $isLunas = $idx < 25;
            $iuran = $this->syncDemoIuranRecord(Iuran::firstOrCreate(
                [
                    'id_tagihan' => $tagihan2026Aktif->id_tagihan,
                    'id_warga' => $warga->id_warga,
                ],
                [
                    'id_periode' => $periode2026->id_periode,
                    'nama_iuran' => $tagihan2026Aktif->nama_tagihan,
                    'nominal' => $tagihan2026Aktif->nominal,
                    'jatuh_tempo' => $tagihan2026Aktif->jatuh_tempo,
                    'keterangan' => $tagihan2026Aktif->keterangan,
                    'status' => $isLunas ? 'Sudah Bayar' : 'Belum Bayar',
                    'is_aktif' => true,
                ]
            ), $tagihan2026Aktif);

            if ($iuran->pembayaran()->exists()) {
                continue;
            }

            if ($isLunas) {
                // Sebagian pernah ditolak lalu diterima agar histori terisi lengkap
                if ($idx === 0) {
                    Pembayaran::create([
                        'id_iuran' => $iuran->id_iuran,
                        'tanggal_bayar' => $now->subDays(4)->format('Y-m-d H:i:s'),
                        'nominal' => $iuran->nominal,
                        'metode' => 'Transfer BCA',
                        'bukti_bayar' => null,
                        'status_verifikasi' => 'Ditolak',
                        'diverifikasi_oleh' => $panitiaAkun->id_akun,
                        'tanggal_verifikasi' => $now->subDays(3)->format('Y-m-d H:i:s'),
                    ]);
                }

                Pembayaran::create([
                    'id_iuran' => $iuran->id_iuran,
                    'tanggal_bayar' => $now->subDays(2)->format('Y-m-d H:i:s'),
                    'nominal' => $iuran->nominal,
                    'metode' => 'QRIS',
                    'bukti_bayar' => null,
                    'status_verifikasi' => 'Diterima',
                    'diverifikasi_oleh' => $adminAkun->id_akun,
                    'tanggal_verifikasi' => $now->subDay()->format('Y-m-d H:i:s'),
                ]);
            } elseif ($idx < 35) {
                Pembayaran::create([
                    'id_iuran' => $iuran->id_iuran,
                    'tanggal_bayar' => $now->subHours(6)->format('Y-m-d H:i:s'),
                    'nominal' => $iuran->nominal,
                    'metode' => 'QRIS',
                    'bukti_bayar' => null,
                    'status_verifikasi' => 'Menunggu',
                    'diverifikasi_oleh' => null,
                    'tanggal_verifikasi' => null,
                ]);
            } elseif ($idx < 40) {
                Pembayaran::create([
                    'id_iuran' => $iuran->id_iuran,
                    'tanggal_bayar' => $now->subDays(2)->format('Y-m-d H:i:s'),
                    'nominal' => $iuran->nominal,
                    'metode' => 'Transfer BRI',
                    'bukti_bayar' => null,
                    'status_verifikasi' => 'Ditolak',
                    'diverifikasi_oleh' => $panitiaAkun->id_akun,
                    'tanggal_verifikasi' => $now->subDay()->format('Y-m-d H:i:s'),
                ]);
            }
        }

        // Periode 2026 - Tagihan kedua (Nonaktif) untuk histori warga
        $tagihan2026Nonaktif = $this->firstOrCreateAndSyncTagihan(
            $periode2026->id_periode,
            'Iuran Partisipasi Dekorasi Lingkungan 2026',
            'Iuran Tambahan 2026 (Nonaktif Demo)',
            [
                'nominal' => self::DEMO_IURAN_NOMINAL,
                'jatuh_tempo' => $now->addDays(20)->toDateString(),
                'keterangan' => 'Iuran tambahan yang dibatalkan sesuai hasil musyawarah warga',
                'target' => 'Tertentu',
                'is_aktif' => false,
                'created_by' => $adminAkun->id_akun,
            ]
        );

        foreach ($demoWargaList as $warga) {
            $this->syncDemoIuranRecord(Iuran::firstOrCreate(
                [
                    'id_tagihan' => $tagihan2026Nonaktif->id_tagihan,
                    'id_warga' => $warga->id_warga,
                ],
                [
                    'id_periode' => $periode2026->id_periode,
                    'nama_iuran' => $tagihan2026Nonaktif->nama_tagihan,
                    'nominal' => $tagihan2026Nonaktif->nominal,
                    'jatuh_tempo' => $tagihan2026Nonaktif->jatuh_tempo,
                    'keterangan' => $tagihan2026Nonaktif->keterangan,
                    'status' => 'Belum Bayar',
                    'is_aktif' => false,
                ]
            ), $tagihan2026Nonaktif);
        }
    }

    private function firstOrCreateAndSyncTagihan(
        int $idPeriode,
        string $namaTagihan,
        string $legacyNamaTagihan,
        array $attributes
    ): TagihanIuran {
        $tagihan = TagihanIuran::where('id_periode', $idPeriode)
            ->whereIn('nama_tagihan', [$namaTagihan, $legacyNamaTagihan])
            ->first();

        if (!$tagihan) {
            return TagihanIuran::create(array_merge([
                'id_periode' => $idPeriode,
                'nama_tagihan' => $namaTagihan,
            ], $attributes));
        }

        $updates = [];
        if ($tagihan->nama_tagihan !== $namaTagihan) {
            $updates['nama_tagihan'] = $namaTagihan;
        }
        if ((int) $tagihan->nominal !== self::DEMO_IURAN_NOMINAL) {
            $updates['nominal'] = self::DEMO_IURAN_NOMINAL;
        }
        if ($tagihan->keterangan !== $attributes['keterangan']) {
            $updates['keterangan'] = $attributes['keterangan'];
        }
        if ($updates !== []) {
            $tagihan->update($updates);
            $tagihan->refresh();
        }

        return $tagihan;
    }

    private function syncDemoIuranRecord(Iuran $iuran, TagihanIuran $tagihan): Iuran
    {
        $updates = [];
        if ($iuran->nama_iuran !== $tagihan->nama_tagihan) {
            $updates['nama_iuran'] = $tagihan->nama_tagihan;
        }
        if ($iuran->keterangan !== $tagihan->keterangan) {
            $updates['keterangan'] = $tagihan->keterangan;
        }
        if ((int) $iuran->nominal !== self::DEMO_IURAN_NOMINAL) {
            $updates['nominal'] = self::DEMO_IURAN_NOMINAL;
        }
        if ($updates !== []) {
            $iuran->update($updates);
            $iuran->refresh();
        }

        if ($iuran->pembayaran()->where('nominal', '!=', self::DEMO_IURAN_NOMINAL)->exists()) {
            $iuran->pembayaran()
                ->where('nominal', '!=', self::DEMO_IURAN_NOMINAL)
                ->update(['nominal' => self::DEMO_IURAN_NOMINAL]);
        }

        return $iuran;
    }

    /**
     * @return array<string, KategoriLomba>
     */
    private function seedKategoriLomba(): array
    {
        $map = [];
        foreach (['Anak-anak', 'Dewasa', 'Umum'] as $nama) {
            $map[$nama] = KategoriLomba::firstOrCreate(['nama_kategori' => $nama]);
        }

        return $map;
    }

    /**
     * @param  array<string, KategoriLomba>  $kategoriMap
     * @param  array<int, Warga>  $demoWargaList
     * @return array<int, Lomba>
     */
    private function seedLomba2025(Periode $periode2025, array $kategoriMap, array $demoWargaList): array
    {
        $defs = [
            ['Balap Karung', ['Balap Karung 2025 (Demo)', 'Balap Karung 2025'], 'Umum', 'Individu', 20, null],
            ['Catur Cepat', ['Catur Cepat 2025 (Demo)', 'Catur Cepat 2025'], 'Dewasa', 'Individu', 16, null],
            ['Tarik Tambang', ['Tarik Tambang 2025 (Demo)', 'Tarik Tambang 2025'], 'Dewasa', 'Beregu', 4, 3],
            ['Estafet Kelereng', ['Estafet Kelereng 2025 (Demo)', 'Estafet Kelereng 2025'], 'Anak-anak', 'Beregu', 4, 3],
        ];

        $lombas = [];
        foreach ($defs as $idx => [$nama, $legacyNama, $kat, $jenis, $kapasitas, $batasTim]) {
            $deskripsi = "Perlombaan {$nama} dalam rangka peringatan HUT RI ke-80 di lingkungan RW 01.";
            $lomba = $this->firstOrCreateAndSyncLomba(
                $periode2025->id_periode,
                $nama,
                $legacyNama,
                [
                    'id_kategori' => $kategoriMap[$kat]->id_kategori,
                    'jenis_pendaftaran' => $jenis,
                    'kapasitas_peserta' => $kapasitas,
                    'batas_anggota_tim' => $batasTim,
                    'deskripsi' => $deskripsi,
                    'gambar' => null,
                    'status' => 'Selesai',
                    'is_arsip' => false,
                ]
            );

            $detail = DetailLomba::firstOrCreate(
                ['id_lomba' => $lomba->id_lomba],
                [
                    'deskripsi' => $lomba->deskripsi,
                    'alur' => 'Pendaftaran -> Verifikasi -> Pelaksanaan -> Pengumuman Juara',
                    'syarat' => 'Warga RW 01 aktif',
                    'peraturan' => 'Menjunjung tinggi sportivitas',
                ]
            );
            if ($detail->deskripsi !== $lomba->deskripsi) {
                $detail->update(['deskripsi' => $lomba->deskripsi]);
            }

            $jadwal = JadwalLomba::firstOrCreate(
                [
                    'id_lomba' => $lomba->id_lomba,
                    'tanggal' => '2025-08-17',
                ],
                [
                    'waktu_mulai' => '08:00:00',
                    'waktu_selesai' => '11:00:00',
                    'lokasi' => 'Lapangan Utama RW 01',
                ]
            );

            if ($jenis === 'Individu') {
                $winners = [];
                for ($p = 0; $p < 4; $p++) {
                    $warga = $demoWargaList[($idx * 4) + $p];
                    $reg = Pendaftaran::firstOrCreate(
                        [
                            'id_warga' => $warga->id_warga,
                            'id_lomba' => $lomba->id_lomba,
                        ],
                        [
                            'tanggal_daftar' => '2025-08-10 09:00:00',
                            'status' => 'Diterima',
                        ]
                    );
                    $winners[] = [$reg, $warga];
                }

                $this->insertPertandinganIfMissing(
                    $lomba->id_lomba,
                    $winners[0][1]->nama,
                    $winners[1][1]->nama,
                    [
                        'id_jadwal' => $jadwal->id_jadwal,
                        'babak' => 'Final',
                        'waktu_mulai' => '2025-08-17 09:00:00',
                        'waktu_selesai' => '2025-08-17 09:45:00',
                        'status' => 'Selesai',
                    ]
                );

                for ($rank = 1; $rank <= 3; $rank++) {
                    $pemenang = Pemenang::firstOrCreate(
                        [
                            'id_lomba' => $lomba->id_lomba,
                            'peringkat' => $rank,
                        ],
                        [
                            'id_pendaftaran' => $winners[$rank - 1][0]->id_pendaftaran,
                            'id_tim' => null,
                            'nama_pemenang' => $winners[$rank - 1][1]->nama,
                            'keterangan' => "Juara {$rank} {$nama}",
                        ]
                    );
                    if ($pemenang->keterangan !== "Juara {$rank} {$nama}") {
                        $pemenang->update(['keterangan' => "Juara {$rank} {$nama}"]);
                    }
                }
            } else {
                $teams = [];
                for ($t = 1; $t <= 3; $t++) {
                    $tim = TimLomba::firstOrCreate([
                        'id_lomba' => $lomba->id_lomba,
                        'nama_tim' => "Tim {$t}",
                    ]);
                    $teams[] = $tim;

                    for ($m = 0; $m < 3; $m++) {
                        $warga = $demoWargaList[(20 + ($t - 1) * 3 + $m + $idx) % count($demoWargaList)];
                        Pendaftaran::firstOrCreate(
                            [
                                'id_warga' => $warga->id_warga,
                                'id_lomba' => $lomba->id_lomba,
                            ],
                            [
                                'id_tim' => $tim->id_tim,
                                'tanggal_daftar' => '2025-08-10 10:00:00',
                                'status' => 'Diterima',
                            ]
                        );
                    }
                }

                $this->insertPertandinganIfMissing(
                    $lomba->id_lomba,
                    $teams[0]->nama_tim,
                    $teams[1]->nama_tim,
                    [
                        'id_jadwal' => $jadwal->id_jadwal,
                        'babak' => 'Final',
                        'waktu_mulai' => '2025-08-17 10:00:00',
                        'waktu_selesai' => '2025-08-17 10:45:00',
                        'status' => 'Selesai',
                    ]
                );

                for ($rank = 1; $rank <= 3; $rank++) {
                    $pemenang = Pemenang::firstOrCreate(
                        [
                            'id_lomba' => $lomba->id_lomba,
                            'peringkat' => $rank,
                        ],
                        [
                            'id_pendaftaran' => null,
                            'id_tim' => $teams[$rank - 1]->id_tim,
                            'nama_pemenang' => $teams[$rank - 1]->nama_tim,
                            'keterangan' => "Juara {$rank} {$nama}",
                        ]
                    );
                    if ($pemenang->keterangan !== "Juara {$rank} {$nama}") {
                        $pemenang->update(['keterangan' => "Juara {$rank} {$nama}"]);
                    }
                }
            }

            $lombas[] = $lomba;
        }

        return $lombas;
    }

    /**
     * @param  array<string, KategoriLomba>  $kategoriMap
     * @param  array<int, Warga>  $demoWargaList
     * @return array<int, Lomba>
     */
    private function seedLomba2026(
        Periode $periode2026,
        array $kategoriMap,
        array $demoWargaList,
        CarbonImmutable $now,
        string $today
    ): array {
        $defs = [
            // 4 Individu
            ['Balap Karung Putra', 'Demo Balap Karung Putra', 'Dewasa', 'Individu', 20, null, $today, 'Lapangan Timur RW 01'],
            ['Makan Kerupuk Anak', 'Demo Makan Kerupuk Anak', 'Anak-anak', 'Individu', 25, null, $now->addDays(2)->toDateString(), 'Halaman Balai RW 01'],
            ['Catur Warga', 'Demo Catur Warga', 'Umum', 'Individu', 16, null, $now->addDays(3)->toDateString(), 'Balai Warga RW 01'],
            ['Lari Kelereng', 'Demo Lari Kelereng', 'Anak-anak', 'Individu', 20, null, $now->subDay()->toDateString(), 'Lapangan Selatan RW 01'],
            // 4 Beregu
            ['Tarik Tambang Antar RT', 'Demo Tarik Tambang RW', 'Dewasa', 'Beregu', 4, 3, $today, 'Lapangan Utama RW 01'],
            ['Futsal Sarung', 'Demo Futsal Sarung', 'Dewasa', 'Beregu', 4, 3, $now->addDays(2)->toDateString(), 'Lapangan Futsal RW 01'],
            ['Estafet Air', 'Demo Estafet Air Tim', 'Umum', 'Beregu', 4, 3, $now->addDays(4)->toDateString(), 'Lapangan Utama RW 01'],
            ['Voli Terpal', 'Demo Voli Terpal', 'Umum', 'Beregu', 4, 3, $now->addDays(5)->toDateString(), 'Lapangan Voli RW 01'],
        ];

        $lombas = [];
        foreach ($defs as $idx => [$nama, $legacyNama, $kat, $jenis, $kapasitas, $batasTim, $tgl, $lokasi]) {
            $deskripsi = "Perlombaan {$nama} dalam rangka Semarak HUT RI ke-81.";
            $lomba = $this->firstOrCreateAndSyncLomba(
                $periode2026->id_periode,
                $nama,
                $legacyNama,
                [
                    'id_kategori' => $kategoriMap[$kat]->id_kategori,
                    'jenis_pendaftaran' => $jenis,
                    'kapasitas_peserta' => $kapasitas,
                    'batas_anggota_tim' => $batasTim,
                    'deskripsi' => $deskripsi,
                    'gambar' => null,
                    'status' => 'Dibuka',
                    'is_arsip' => false,
                ]
            );

            $detail = DetailLomba::firstOrCreate(
                ['id_lomba' => $lomba->id_lomba],
                [
                    'deskripsi' => $lomba->deskripsi,
                    'alur' => 'Daftar melalui portal warga -> Menunggu verifikasi panitia -> Bertanding sesuai jadwal',
                    'syarat' => 'Warga RW 01 terdaftar aktif',
                    'peraturan' => 'Hadir 15 menit sebelum jadwal dan mematuhi keputusan juri',
                ]
            );
            if ($detail->deskripsi !== $lomba->deskripsi) {
                $detail->update(['deskripsi' => $lomba->deskripsi]);
            }

            $isToday = $tgl === $today;
            $waktuMulaiJadwal = $isToday ? $now->subMinutes(30)->format('H:i:s') : '09:00:00';
            $waktuSelesaiJadwal = $isToday ? $now->addHours(3)->format('H:i:s') : '12:00:00';

            $jadwal = JadwalLomba::where('id_lomba', $lomba->id_lomba)->first();
            if (!$jadwal) {
                $jadwal = JadwalLomba::create([
                    'id_lomba' => $lomba->id_lomba,
                    'tanggal' => $tgl,
                    'waktu_mulai' => $waktuMulaiJadwal,
                    'waktu_selesai' => $waktuSelesaiJadwal,
                    'lokasi' => $lokasi,
                ]);
            }

            if ($jenis === 'Individu') {
                $statuses = ['Diterima', 'Diterima', 'Menunggu', 'Ditolak', 'Dibatalkan'];
                $pesertaNames = [];
                foreach ($statuses as $pIdx => $statusPendaftaran) {
                    $warga = $demoWargaList[($idx * 5 + $pIdx) % count($demoWargaList)];
                    Pendaftaran::firstOrCreate(
                        [
                            'id_warga' => $warga->id_warga,
                            'id_lomba' => $lomba->id_lomba,
                        ],
                        [
                            'tanggal_daftar' => $now->subDays(2)->format('Y-m-d H:i:s'),
                            'status' => $statusPendaftaran,
                            'catatan' => $statusPendaftaran === 'Ditolak' ? 'Usia tidak sesuai kategori' : null,
                        ]
                    );
                    if ($statusPendaftaran === 'Diterima') {
                        $pesertaNames[] = $warga->nama;
                    }
                }

                if (count($pesertaNames) >= 2) {
                    $matchStatus = $isToday ? 'Berlangsung' : ($tgl < $today ? 'Selesai' : 'Dijadwalkan');
                    $matchStart = $isToday ? $now->subMinutes(15) : CarbonImmutable::parse("{$tgl} 09:30:00", self::TIMEZONE);
                    $matchEnd = $isToday ? $now->addMinutes(45) : $matchStart->addMinutes(45);

                    $this->insertPertandinganIfMissing(
                        $lomba->id_lomba,
                        $pesertaNames[0],
                        $pesertaNames[1],
                        [
                            'id_jadwal' => $jadwal->id_jadwal,
                            'babak' => 'Penyisihan',
                            'waktu_mulai' => $matchStart->format('Y-m-d H:i:s'),
                            'waktu_selesai' => $matchEnd->format('Y-m-d H:i:s'),
                            'status' => $matchStatus,
                        ]
                    );
                }
            } else {
                // Beregu: bentuk 2 tim otomatis (masing-masing 3 anggota) + 1 peserta menunggu pembentukan tim
                $tim1 = TimLomba::firstOrCreate(['id_lomba' => $lomba->id_lomba, 'nama_tim' => 'Tim 1']);
                $tim2 = TimLomba::firstOrCreate(['id_lomba' => $lomba->id_lomba, 'nama_tim' => 'Tim 2']);

                $base = ($idx * 7) % count($demoWargaList);
                for ($m = 0; $m < 3; $m++) {
                    $warga = $demoWargaList[($base + $m) % count($demoWargaList)];
                    Pendaftaran::firstOrCreate(
                        ['id_warga' => $warga->id_warga, 'id_lomba' => $lomba->id_lomba],
                        [
                            'id_tim' => $tim1->id_tim,
                            'tanggal_daftar' => $now->subDays(3)->format('Y-m-d H:i:s'),
                            'status' => $m < 2 ? 'Diterima' : 'Menunggu',
                        ]
                    );
                }

                for ($m = 3; $m < 6; $m++) {
                    $warga = $demoWargaList[($base + $m) % count($demoWargaList)];
                    Pendaftaran::firstOrCreate(
                        ['id_warga' => $warga->id_warga, 'id_lomba' => $lomba->id_lomba],
                        [
                            'id_tim' => $tim2->id_tim,
                            'tanggal_daftar' => $now->subDays(2)->format('Y-m-d H:i:s'),
                            'status' => 'Diterima',
                        ]
                    );
                }

                // 1 peserta menunggu tim
                $wargaMenunggu = $demoWargaList[($base + 6) % count($demoWargaList)];
                Pendaftaran::firstOrCreate(
                    ['id_warga' => $wargaMenunggu->id_warga, 'id_lomba' => $lomba->id_lomba],
                    [
                        'id_tim' => null,
                        'tanggal_daftar' => $now->subDay()->format('Y-m-d H:i:s'),
                        'status' => 'Menunggu',
                    ]
                );

                $matchStatus = $isToday ? 'Berlangsung' : 'Dijadwalkan';
                $matchStart = $isToday ? $now->subMinutes(10) : CarbonImmutable::parse("{$tgl} 10:00:00", self::TIMEZONE);
                $matchEnd = $isToday ? $now->addMinutes(50) : $matchStart->addMinutes(50);

                $this->insertPertandinganIfMissing(
                    $lomba->id_lomba,
                    $tim1->nama_tim,
                    $tim2->nama_tim,
                    [
                        'id_jadwal' => $jadwal->id_jadwal,
                        'babak' => 'Semifinal',
                        'waktu_mulai' => $matchStart->format('Y-m-d H:i:s'),
                        'waktu_selesai' => $matchEnd->format('Y-m-d H:i:s'),
                        'status' => $matchStatus,
                    ]
                );
            }

            $lombas[] = $lomba;
        }

        return $lombas;
    }

    /**
     * @param  array<int, Warga>  $demoWargaList
     */
    private function seedPengumumanDanNotifikasi(
        Periode $periode2026,
        Akun $adminAkun,
        array $demoWargaList,
        CarbonImmutable $now
    ): void {
        $this->firstOrCreateAndSyncPengumuman(
            $periode2026->id_periode,
            'Rancangan Susunan Acara Upacara HUT RI ke-81',
            'Draft Rundown Upacara HUT RI ke-81 (Demo)',
            [
                'id_akun' => $adminAkun->id_akun,
                'isi' => 'Rancangan susunan acara upacara bendera 17 Agustus 2026 tingkat RW 01.',
                'tanggal_publikasi' => null,
                'status' => 'Draft',
                'target_penerima' => 'Semua',
            ]
        );

        $pengumumanPub = $this->firstOrCreateAndSyncPengumuman(
            $periode2026->id_periode,
            'Pembukaan Pendaftaran Lomba HUT RI ke-81',
            'Pembukaan Pendaftaran Lomba HUT RI ke-81 (Demo)',
            [
                'id_akun' => $adminAkun->id_akun,
                'isi' => 'Pendaftaran lomba kategori Anak-anak, Dewasa, dan Umum resmi dibuka untuk seluruh warga RT 01-05 RW 01.',
                'tanggal_publikasi' => $now->subDays(2)->format('Y-m-d H:i:s'),
                'status' => 'Dipublikasi',
                'target_penerima' => 'Semua',
            ]
        );

        foreach ($demoWargaList as $idx => $warga) {
            $notifPengumuman = Notifikasi::firstOrCreate(
                [
                    'id_pengumuman' => $pengumumanPub->id_pengumuman,
                    'id_warga' => $warga->id_warga,
                ],
                [
                    'judul' => $pengumumanPub->judul,
                    'pesan' => $pengumumanPub->isi,
                    'tipe' => 'Umum',
                    'status_baca' => $idx % 2 === 0,
                ]
            );
            if ($notifPengumuman->judul !== $pengumumanPub->judul || $notifPengumuman->pesan !== $pengumumanPub->isi) {
                $notifPengumuman->update([
                    'judul' => $pengumumanPub->judul,
                    'pesan' => $pengumumanPub->isi,
                ]);
            }

            $pesanIuran = 'Tagihan Iuran Kebersihan & Lomba HUT RI ke-81 sebesar Rp 75.000 telah diterbitkan.';
            $notifIuran = Notifikasi::firstOrCreate(
                [
                    'id_warga' => $warga->id_warga,
                    'judul' => 'Informasi Tagihan Iuran HUT RI 2026',
                    'tipe' => 'Iuran',
                ],
                [
                    'pesan' => $pesanIuran,
                    'status_baca' => $idx < 25,
                ]
            );

            if ($notifIuran->pesan !== $pesanIuran) {
                $notifIuran->update(['pesan' => $pesanIuran]);
            }
        }
    }

    private function seedAlbumDokumentasi(
        Periode $periode2025,
        Periode $periode2026,
        ?Lomba $lomba2025,
        ?Lomba $lomba2026
    ): void {
        $this->firstOrCreateAndSyncAlbum(
            $periode2025->id_periode,
            'Dokumentasi Kegiatan HUT RI ke-80 RW 01',
            'Album Dokumentasi HUT RI ke-80 (Demo)',
            [
                'id_lomba' => $lomba2025?->id_lomba,
                'tanggal_album' => '2025-08-17',
                'cover' => null,
            ]
        );

        $this->firstOrCreateAndSyncAlbum(
            $periode2026->id_periode,
            'Dokumentasi Kegiatan HUT RI ke-81 RW 01',
            'Album Dokumentasi HUT RI ke-81 (Demo)',
            [
                'id_lomba' => $lomba2026?->id_lomba,
                'tanggal_album' => '2026-08-17',
                'cover' => null,
            ]
        );
    }

    /**
     * @param  string|array<int, string>  $legacyNamaLomba
     */
    private function firstOrCreateAndSyncLomba(
        int $idPeriode,
        string $namaLomba,
        string|array $legacyNamaLomba,
        array $attributes
    ): Lomba {
        $lomba = Lomba::where('id_periode', $idPeriode)
            ->whereIn('nama_lomba', array_merge([$namaLomba], (array) $legacyNamaLomba))
            ->first();

        if (!$lomba) {
            return Lomba::create(array_merge([
                'id_periode' => $idPeriode,
                'nama_lomba' => $namaLomba,
            ], $attributes));
        }

        $updates = [];
        if ($lomba->nama_lomba !== $namaLomba) {
            $updates['nama_lomba'] = $namaLomba;
        }
        if ($lomba->deskripsi !== $attributes['deskripsi']) {
            $updates['deskripsi'] = $attributes['deskripsi'];
        }
        if ($updates !== []) {
            $lomba->update($updates);
            $lomba->refresh();
        }

        return $lomba;
    }

    private function firstOrCreateAndSyncPengumuman(
        int $idPeriode,
        string $judul,
        string $legacyJudul,
        array $attributes
    ): Pengumuman {
        $pengumuman = Pengumuman::where('id_periode', $idPeriode)
            ->whereIn('judul', [$judul, $legacyJudul])
            ->first();

        if (!$pengumuman) {
            return Pengumuman::create(array_merge([
                'id_periode' => $idPeriode,
                'judul' => $judul,
            ], $attributes));
        }

        if ($pengumuman->judul !== $judul) {
            $pengumuman->update(['judul' => $judul]);
            $pengumuman->refresh();
        }

        return $pengumuman;
    }

    private function firstOrCreateAndSyncAlbum(
        int $idPeriode,
        string $namaAlbum,
        string $legacyNamaAlbum,
        array $attributes
    ): AlbumDokumentasi {
        $album = AlbumDokumentasi::where('id_periode', $idPeriode)
            ->whereIn('nama_album', [$namaAlbum, $legacyNamaAlbum])
            ->first();

        if (!$album) {
            return AlbumDokumentasi::create(array_merge([
                'id_periode' => $idPeriode,
                'nama_album' => $namaAlbum,
            ], $attributes));
        }

        if ($album->nama_album !== $namaAlbum) {
            $album->update(['nama_album' => $namaAlbum]);
            $album->refresh();
        }

        return $album;
    }

    private function insertPertandinganIfMissing(
        int $idLomba,
        string $peserta1,
        string $peserta2,
        array $attributes
    ): void {
        $exists = DB::table('pertandingan')
            ->where('id_lomba', $idLomba)
            ->where('peserta_1', $peserta1)
            ->where('peserta_2', $peserta2)
            ->exists();

        if ($exists) {
            return;
        }

        $now = now();
        DB::table('pertandingan')->insert(array_merge([
            'id_lomba' => $idLomba,
            'peserta_1' => $peserta1,
            'peserta_2' => $peserta2,
            'created_at' => $now,
            'updated_at' => $now,
        ], $attributes));
    }
}
