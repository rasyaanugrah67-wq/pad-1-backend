<?php

namespace App\Support;

use App\Models\Pendaftaran;

class PendaftaranFormatter
{
    /**
     * Memformat data pendaftaran secara konsisten untuk Warga maupun Admin/Panitia.
     *
     * - Lomba Individu: tidak menyertakan blok `info_tim`.
     * - Lomba Beregu: menyertakan `info_tim` terpadu untuk tim otomatis (`tim_lomba`)
     *   maupun data legacy (`pendaftaran.nama_tim` + `anggota_pendaftaran`).
     * - Untuk endpoint Warga (`$forWarga = true`), data sensitif warga lain (NIK, no_hp,
     *   alamat, tanggal_lahir, tempat_lahir) tidak pernah diekspos.
     * - Anggota berstatus Ditolak atau Dibatalkan tidak ditampilkan sebagai anggota aktif tim.
     */
    public static function format(Pendaftaran $pendaftaran, bool $forWarga = false): array
    {
        $data = $pendaftaran->toArray();
        $isBeregu = (bool) $pendaftaran->lomba?->isBeregu();

        // Bersihkan payload relasi mentah anggota agar tidak membocorkan no_hp pada endpoint Warga.
        if ($forWarga && isset($data['anggota']) && is_array($data['anggota'])) {
            $data['anggota'] = self::sanitizeRawAnggota($data['anggota']);
        }

        // Bersihkan payload relasi mentah tim.pendaftaran agar tidak membocorkan data sensitif
        // atau menampilkan anggota Ditolak/Dibatalkan.
        if (isset($data['tim']) && is_array($data['tim']) && isset($data['tim']['pendaftaran'])) {
            $data['tim']['pendaftaran'] = self::sanitizeRawTeamRegistrations($pendaftaran, $forWarga);
        }

        if (!$isBeregu) {
            unset($data['info_tim']);
            return $data;
        }

        $infoTim = self::buildInfoTim($pendaftaran, $forWarga);

        // Resolve nama_tim di level root agar tetap ramah bagi konsumen lama maupun baru.
        $data['nama_tim'] = $infoTim['nama_tim'];
        $data['info_tim'] = $infoTim;

        return $data;
    }

    /**
     * Menghapus informasi sensitif (no_hp) dari relasi mentah `anggota` untuk endpoint Warga.
     */
    private static function sanitizeRawAnggota(array $anggotaList): array
    {
        return array_values(array_map(function ($member) {
            if (!is_array($member)) {
                return $member;
            }

            unset($member['no_hp']);

            return $member;
        }, $anggotaList));
    }

    /**
     * Memformat relasi mentah `tim.pendaftaran` dengan filter status aktif dan privasi Warga.
     */
    private static function sanitizeRawTeamRegistrations(Pendaftaran $pendaftaran, bool $forWarga): array
    {
        if (!$pendaftaran->relationLoaded('tim') || !$pendaftaran->tim) {
            return [];
        }

        $tim = $pendaftaran->tim;
        if (!$tim->relationLoaded('pendaftaran')) {
            return [];
        }

        return $tim->pendaftaran
            ->filter(fn ($item) => !in_array($item->status, ['Ditolak', 'Dibatalkan'], true))
            ->values()
            ->map(function ($item) use ($forWarga) {
                $row = [
                    'id_pendaftaran' => $item->id_pendaftaran,
                    'id_warga' => $item->id_warga,
                    'id_lomba' => $item->id_lomba,
                    'id_tim' => $item->id_tim,
                    'status' => $item->status,
                ];

                if ($item->relationLoaded('warga') && $item->warga) {
                    $row['warga'] = $forWarga
                        ? [
                            'id_warga' => $item->warga->id_warga,
                            'nama' => $item->warga->nama,
                        ]
                        : [
                            'id_warga' => $item->warga->id_warga,
                            'nama' => $item->warga->nama,
                            'no_hp' => $item->warga->no_hp,
                        ];
                } else {
                    $row['warga'] = null;
                }

                return $row;
            })
            ->all();
    }

    /**
     * Membangun blok `info_tim` terpadu untuk tim otomatis maupun legacy tanpa duplikasi.
     */
    private static function buildInfoTim(Pendaftaran $pendaftaran, bool $forWarga): array
    {
        // 1. Mekanisme Tim Otomatis (tabel tim_lomba)
        if ($pendaftaran->id_tim !== null) {
            $tim = $pendaftaran->relationLoaded('tim') ? $pendaftaran->tim : null;
            $namaTim = $tim?->nama_tim ?? $pendaftaran->nama_tim;
            $anggota = [];
            $seenWargaIds = [];

            if ($tim && $tim->relationLoaded('pendaftaran')) {
                foreach ($tim->pendaftaran as $peserta) {
                    if (in_array($peserta->status, ['Ditolak', 'Dibatalkan'], true)) {
                        continue;
                    }

                    $wargaId = (int) $peserta->id_warga;
                    if (isset($seenWargaIds[$wargaId])) {
                        continue;
                    }
                    $seenWargaIds[$wargaId] = true;

                    $warga = $peserta->relationLoaded('warga') ? $peserta->warga : null;

                    if ($forWarga) {
                        $anggota[] = [
                            'id_warga' => $wargaId,
                            'nama' => $warga?->nama,
                            'status_pendaftaran' => $peserta->status,
                        ];
                    } else {
                        $anggota[] = [
                            'id_warga' => $wargaId,
                            'id_pendaftaran' => $peserta->id_pendaftaran,
                            'nama' => $warga?->nama,
                            'no_hp' => $warga?->no_hp,
                            'status_pendaftaran' => $peserta->status,
                        ];
                    }
                }
            }

            return [
                'id_tim' => $pendaftaran->id_tim,
                'nama_tim' => $namaTim,
                'status_tim' => $namaTim ? 'Terbentuk' : 'Menunggu Pembentukan Tim',
                'ketua_tim' => null, // Struktur database tim_lomba belum memiliki kolom ketua tim.
                'jumlah_anggota' => count($anggota),
                'anggota_tim' => $anggota,
            ];
        }

        // 2. Mekanisme Legacy (pendaftaran.nama_tim + anggota_pendaftaran)
        if (!empty($pendaftaran->nama_tim)) {
            $anggota = [];
            $seenKeys = [];
            $ketuaTim = null;
            $pendaftarAktif = !in_array($pendaftaran->status, ['Ditolak', 'Dibatalkan'], true);

            if ($pendaftaran->relationLoaded('warga') && $pendaftaran->warga) {
                $warga = $pendaftaran->warga;
                $ketuaTim = $forWarga
                    ? [
                        'id_warga' => $warga->id_warga,
                        'nama' => $warga->nama,
                    ]
                    : [
                        'id_warga' => $warga->id_warga,
                        'nama' => $warga->nama,
                        'no_hp' => $warga->no_hp,
                    ];

                if ($pendaftarAktif) {
                    $key = self::dedupeKey($warga->nama, $warga->no_hp);
                    $seenKeys[$key] = true;

                    $anggota[] = $forWarga
                        ? [
                            'id_warga' => $warga->id_warga,
                            'nama' => $warga->nama,
                            'status_pendaftaran' => $pendaftaran->status,
                        ]
                        : [
                            'id_warga' => $warga->id_warga,
                            'id_pendaftaran' => $pendaftaran->id_pendaftaran,
                            'nama' => $warga->nama,
                            'no_hp' => $warga->no_hp,
                            'status_pendaftaran' => $pendaftaran->status,
                        ];
                }
            }

            if ($pendaftarAktif && $pendaftaran->relationLoaded('anggota')) {
                foreach ($pendaftaran->anggota as $member) {
                    $key = self::dedupeKey($member->nama, $member->no_hp);
                    if (isset($seenKeys[$key])) {
                        continue;
                    }
                    $seenKeys[$key] = true;

                    $anggota[] = $forWarga
                        ? [
                            'id_warga' => null,
                            'nama' => $member->nama,
                            'status_pendaftaran' => $pendaftaran->status,
                        ]
                        : [
                            'id_warga' => null,
                            'id_pendaftaran' => $pendaftaran->id_pendaftaran,
                            'nama' => $member->nama,
                            'no_hp' => $member->no_hp,
                            'status_pendaftaran' => $pendaftaran->status,
                        ];
                }
            }

            return [
                'id_tim' => null,
                'nama_tim' => $pendaftaran->nama_tim,
                'status_tim' => 'Terbentuk',
                'ketua_tim' => $ketuaTim,
                'jumlah_anggota' => count($anggota),
                'anggota_tim' => $anggota,
            ];
        }

        // 3. Lomba Beregu namun peserta masih menunggu pembentukan tim otomatis
        return [
            'id_tim' => null,
            'nama_tim' => null,
            'status_tim' => 'Menunggu Pembentukan Tim',
            'ketua_tim' => null,
            'jumlah_anggota' => 0,
            'anggota_tim' => [],
        ];
    }

    private static function dedupeKey(?string $nama, ?string $noHp): string
    {
        $normalizedName = strtolower(trim((string) $nama));
        $normalizedPhone = preg_replace('/\D+/', '', (string) $noHp) ?? '';

        return $normalizedName . '|' . $normalizedPhone;
    }
}
