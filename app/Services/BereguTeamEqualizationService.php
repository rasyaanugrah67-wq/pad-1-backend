<?php

namespace App\Services;

use App\Models\Lomba;
use App\Models\Pendaftaran;
use App\Models\TimLomba;
use Illuminate\Support\Facades\DB;

class BereguTeamEqualizationService
{
    public const MIN_ANGGOTA_PEMERATAAN = 3;

    /**
     * Meratakan sisa peserta lomba beregu yang belum memiliki tim setelah pendaftaran ditutup.
     *
     * Proses ini berjalan di dalam transaksi database dengan row-level locking,
     * bersifat idempotent, tidak mengubah tim yang sudah terbentuk sebelumnya,
     * serta tidak melampaui kapasitas_peserta (kapasitas tim) lomba.
     *
     * @return array{
     *     dijalankan: bool,
     *     alasan_tidak_dijalankan: ?string,
     *     peserta_mendapat_tim: int,
     *     tim_terbentuk: int,
     *     peserta_belum_dapat_tim: int,
     *     alasan_belum_dapat_tim: ?string,
     *     tim_baru: array<int, array{id_tim: int, nama_tim: string, jumlah_anggota: int}>
     * }
     */
    public function equalize(int $idLomba): array
    {
        return DB::transaction(function () use ($idLomba) {
            $lomba = Lomba::where('id_lomba', $idLomba)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$lomba->isBeregu()) {
                return [
                    'dijalankan' => false,
                    'alasan_tidak_dijalankan' => 'Pemerataan tim hanya berlaku untuk lomba beregu.',
                    'peserta_mendapat_tim' => 0,
                    'tim_terbentuk' => 0,
                    'peserta_belum_dapat_tim' => 0,
                    'alasan_belum_dapat_tim' => null,
                    'tim_baru' => [],
                ];
            }

            if ($lomba->status !== 'Selesai') {
                return [
                    'dijalankan' => false,
                    'alasan_tidak_dijalankan' => 'Pemerataan tim hanya dapat dijalankan setelah pendaftaran lomba berstatus Selesai.',
                    'peserta_mendapat_tim' => 0,
                    'tim_terbentuk' => 0,
                    'peserta_belum_dapat_tim' => 0,
                    'alasan_belum_dapat_tim' => null,
                    'tim_baru' => [],
                ];
            }

            // Kunci & ambil hanya peserta aktif yang belum memiliki tim (id_tim null & nama_tim null).
            $pesertaMenunggu = Pendaftaran::where('id_lomba', $lomba->id_lomba)
                ->whereIn('status', ['Menunggu', 'Diterima'])
                ->whereNull('id_tim')
                ->whereNull('nama_tim')
                ->lockForUpdate()
                ->orderBy('tanggal_daftar')
                ->orderBy('id_pendaftaran')
                ->get()
                ->all();

            $totalMenunggu = count($pesertaMenunggu);

            if ($totalMenunggu === 0) {
                return [
                    'dijalankan' => true,
                    'alasan_tidak_dijalankan' => null,
                    'peserta_mendapat_tim' => 0,
                    'tim_terbentuk' => 0,
                    'peserta_belum_dapat_tim' => 0,
                    'alasan_belum_dapat_tim' => null,
                    'tim_baru' => [],
                ];
            }

            if ($totalMenunggu < self::MIN_ANGGOTA_PEMERATAAN) {
                return [
                    'dijalankan' => true,
                    'alasan_tidak_dijalankan' => null,
                    'peserta_mendapat_tim' => 0,
                    'tim_terbentuk' => 0,
                    'peserta_belum_dapat_tim' => $totalMenunggu,
                    'alasan_belum_dapat_tim' => 'Jumlah peserta tersisa kurang dari 3 orang sehingga tidak dapat membentuk tim baru.',
                    'tim_baru' => [],
                ];
            }

            $kapasitasTim = (int) $lomba->kapasitas_peserta;

            $jumlahTimLama = Pendaftaran::where('id_lomba', $lomba->id_lomba)
                ->whereIn('status', ['Menunggu', 'Diterima'])
                ->whereNotNull('nama_tim')
                ->whereNull('id_tim')
                ->count();

            $existingAutoNames = TimLomba::where('id_lomba', $lomba->id_lomba)
                ->lockForUpdate()
                ->pluck('nama_tim')
                ->all();

            $jumlahTimOtomatis = count($existingAutoNames);
            $sisaSlotTim = max(0, $kapasitasTim - $jumlahTimLama - $jumlahTimOtomatis);

            if ($sisaSlotTim <= 0) {
                return [
                    'dijalankan' => true,
                    'alasan_tidak_dijalankan' => null,
                    'peserta_mendapat_tim' => 0,
                    'tim_terbentuk' => 0,
                    'peserta_belum_dapat_tim' => $totalMenunggu,
                    'alasan_belum_dapat_tim' => 'Kapasitas tim lomba sudah penuh sehingga tidak dapat membentuk tim tambahan.',
                    'tim_baru' => [],
                ];
            }

            $plannedTeams = $this->calculatePlannedTeamCount($totalMenunggu);
            $teamsToCreate = min($plannedTeams, $sisaSlotTim);

            // Acak peserta tersisa tepat satu kali sebelum pembagian merata.
            shuffle($pesertaMenunggu);

            $baseSize = intdiv($totalMenunggu, $teamsToCreate);
            $remainder = $totalMenunggu % $teamsToCreate;

            $nomorTim = $jumlahTimLama + $jumlahTimOtomatis + 1;
            $timBaru = [];
            $pesertaMendapatTim = 0;

            for ($i = 0; $i < $teamsToCreate; $i++) {
                $teamSize = $baseSize + ($i < $remainder ? 1 : 0);

                while (in_array('Tim ' . $nomorTim, $existingAutoNames, true)) {
                    $nomorTim++;
                }

                $namaTim = 'Tim ' . $nomorTim;
                $existingAutoNames[] = $namaTim;
                $nomorTim++;

                $tim = TimLomba::create([
                    'id_lomba' => $lomba->id_lomba,
                    'nama_tim' => $namaTim,
                ]);

                $anggotaTim = array_splice($pesertaMenunggu, 0, $teamSize);
                foreach ($anggotaTim as $peserta) {
                    $peserta->update([
                        'id_tim' => $tim->id_tim,
                    ]);
                    $pesertaMendapatTim++;
                }

                $timBaru[] = [
                    'id_tim' => $tim->id_tim,
                    'nama_tim' => $tim->nama_tim,
                    'jumlah_anggota' => count($anggotaTim),
                ];
            }

            $sisaBelumDapatTim = count($pesertaMenunggu);

            return [
                'dijalankan' => true,
                'alasan_tidak_dijalankan' => null,
                'peserta_mendapat_tim' => $pesertaMendapatTim,
                'tim_terbentuk' => count($timBaru),
                'peserta_belum_dapat_tim' => $sisaBelumDapatTim,
                'alasan_belum_dapat_tim' => $sisaBelumDapatTim > 0
                    ? 'Sebagian peserta belum mendapatkan tim karena keterbatasan kapasitas tim.'
                    : null,
                'tim_baru' => $timBaru,
            ];
        });
    }

    /**
     * Menentukan jumlah tim yang direncanakan untuk pembagian merata dengan minimal 3 anggota/tim.
     */
    private function calculatePlannedTeamCount(int $totalPeserta): int
    {
        if ($totalPeserta < self::MIN_ANGGOTA_PEMERATAAN) {
            return 0;
        }

        if ($totalPeserta <= 5) {
            return 1;
        }

        if ($totalPeserta <= 8) {
            return 2;
        }

        if ($totalPeserta === 9) {
            return 3;
        }

        if ($totalPeserta <= 11) {
            return 2;
        }

        return (int) floor($totalPeserta / 4);
    }
}
