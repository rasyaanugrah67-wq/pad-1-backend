<?php

namespace App\Services;

use App\Models\JadwalLomba;
use App\Models\Lomba;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class LombaRegistrationDeadlineService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public function __construct(
        private readonly BereguTeamEqualizationService $equalizationService
    ) {
    }

    /**
     * Mengambil deadline pendaftaran dari jadwal_lomba paling awal (tanggal + waktu_mulai).
     */
    public function getDeadline(int $idLomba): ?CarbonImmutable
    {
        $earliest = JadwalLomba::where('id_lomba', $idLomba)
            ->orderBy('tanggal')
            ->orderByRaw("COALESCE(waktu_mulai, '00:00:00') ASC")
            ->first();

        if (!$earliest || !$earliest->tanggal) {
            return null;
        }

        $time = $earliest->waktu_mulai ?: '00:00:00';

        return CarbonImmutable::parse(
            $earliest->tanggal->toDateString() . ' ' . $time,
            self::TIMEZONE
        );
    }

    public function isDeadlineReached(int $idLomba, ?CarbonImmutable $now = null): bool
    {
        $deadline = $this->getDeadline($idLomba);
        if (!$deadline) {
            return false;
        }

        $current = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);

        return $current->greaterThanOrEqualTo($deadline);
    }

    /**
     * Menutup lomba berstatus Dibuka menjadi Selesai jika deadline sudah tercapai,
     * serta menjalankan pemerataan tim beregu satu kali.
     *
     * Urutan lock: Lomba -> Pendaftaran -> TimLomba.
     *
     * @return array{closed: bool, equalization: ?array}
     */
    public function closeIfDeadlineReached(int $idLomba, ?CarbonImmutable $now = null): array
    {
        return DB::transaction(function () use ($idLomba, $now) {
            $lomba = Lomba::where('id_lomba', $idLomba)
                ->lockForUpdate()
                ->first();

            if (!$lomba || $lomba->status !== 'Dibuka') {
                return [
                    'closed' => false,
                    'equalization' => null,
                ];
            }

            if (!$this->isDeadlineReached($lomba->id_lomba, $now)) {
                return [
                    'closed' => false,
                    'equalization' => null,
                ];
            }

            $lomba->status = 'Selesai';
            $lomba->save();

            $equalization = null;
            if ($lomba->isBeregu()) {
                $equalization = $this->equalizationService->equalize($lomba->id_lomba);
            }

            return [
                'closed' => true,
                'equalization' => $equalization,
            ];
        });
    }

    /**
     * Menutup seluruh lomba Dibuka yang telah melewati deadline pendaftaran.
     *
     * @return array{checked: int, closed: int, equalized: int}
     */
    public function closeAllExpired(?CarbonImmutable $now = null): array
    {
        $current = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);

        $lombaIds = Lomba::where('status', 'Dibuka')
            ->whereHas('jadwal')
            ->orderBy('id_lomba')
            ->pluck('id_lomba');

        $closed = 0;
        $equalized = 0;

        foreach ($lombaIds as $idLomba) {
            $result = $this->closeIfDeadlineReached((int) $idLomba, $current);
            if ($result['closed']) {
                $closed++;
                if (($result['equalization']['dijalankan'] ?? false) === true) {
                    $equalized++;
                }
            }
        }

        return [
            'checked' => $lombaIds->count(),
            'closed' => $closed,
            'equalized' => $equalized,
        ];
    }
}
