<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TimLomba;
use App\Models\AnggotaPendaftaran;
use App\Models\Lomba;
use App\Models\Notifikasi;
use App\Models\Pendaftaran;
use App\Services\LombaRegistrationDeadlineService;
use App\Support\PendaftaranFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PendaftaranController extends Controller
{
    /**
     * PB-04: Mengambil riwayat pendaftaran milik warga yang sedang login.
     *
     * @OA\Get(
     *     path="/api/warga/pendaftaran",
     *     operationId="getRiwayatPendaftaranWarga",
     *     tags={"Warga - Lomba & Pendaftaran"},
     *     summary="Melihat riwayat pendaftaran lomba",
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Riwayat pendaftaran berhasil diambil",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(type="object")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akun tidak terhubung dengan warga")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $akun = $request->user();
        $idWarga = $akun->id_warga;

        if (!$idWarga) {
            return response()->json([
                'success' => false,
                'message' => 'Akun tidak terhubung dengan data warga.',
            ], 403);
        }

        $pendaftaran = Pendaftaran::with([
            'warga:id_warga,nama',
            'lomba' => function ($query) {
                $query->with([
                    'kategori',
                    'jadwal' => function ($q) {
                        $q->orderBy('tanggal')->orderBy('waktu_mulai');
                    },
                ]);
            },
            'anggota:id_anggota,id_pendaftaran,nama',
            'tim.pendaftaran' => function ($q) {
                $q->whereNotIn('status', ['Ditolak', 'Dibatalkan'])
                    ->orderBy('id_pendaftaran')
                    ->with('warga:id_warga,nama');
            },
        ])
            ->where('id_warga', $idWarga)
            ->orderByDesc('tanggal_daftar')
            ->orderByDesc('id_pendaftaran')
            ->get()
            ->map(fn (Pendaftaran $item) => PendaftaranFormatter::format($item, true))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar riwayat pendaftaran lomba berhasil diambil.',
            'data' => $pendaftaran,
        ]);
    }

    /**
     * PB-04: Mendaftar lomba individu atau beregu.
     *
     * @OA\Post(
     *     path="/api/warga/pendaftaran",
     *     operationId="buatPendaftaranLombaWarga",
     *     tags={"Warga - Lomba & Pendaftaran"},
     *     summary="Mendaftarkan warga ke perlombaan",
     *     description="Warga cukup mengirimkan id_lomba. Untuk lomba beregu, sistem akan mengacak peserta dan membentuk tim secara otomatis ketika jumlah peserta mencapai batas anggota tim.",
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         description="Cukup kirim ID lomba yang ingin diikuti.",
     *         @OA\JsonContent(
     *             required={"id_lomba"},
     *             @OA\Property(
     *                 property="id_lomba",
     *                 type="integer",
     *                 example=3,
     *                 description="ID lomba yang ingin didaftarkan"
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Pendaftaran lomba berhasil diajukan",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="data", type="object"),
     *             @OA\Property(property="kuota", type="object")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Akses ditolak"),
     *     @OA\Response(response=409, description="Anda sudah terdaftar pada perlombaan ini"),
     *     @OA\Response(response=422, description="Validasi gagal atau kapasitas lomba penuh")
     * )
     */
    public function store(Request $request): JsonResponse
    {
        $akun = $request->user();
        $idWarga = $akun->id_warga;

        if (!$idWarga) {
            return response()->json([
                'success' => false,
                'message' => 'Akun tidak terhubung dengan data warga.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'id_lomba' => ['required', 'integer', 'exists:lomba,id_lomba'],
        ], [
            'id_lomba.required' => 'ID lomba wajib diisi.',
            'id_lomba.integer' => 'ID lomba harus berupa angka.',
            'id_lomba.exists' => 'Lomba tidak ditemukan.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $hasil = DB::transaction(function () use ($request, $idWarga) {

                $lomba = Lomba::where('id_lomba', $request->id_lomba)
                    ->lockForUpdate()
                    ->first();

                if (!$lomba || $lomba->status !== 'Dibuka') {
                    return [
                        'error' => 'Lomba tidak ditemukan atau pendaftarannya sudah ditutup.',
                        'http_status' => 422,
                    ];
                }

                $deadlineCheck = app(LombaRegistrationDeadlineService::class)
                    ->closeIfDeadlineReached($lomba->id_lomba);

                if ($deadlineCheck['closed']) {
                    return [
                        'error' => 'Pendaftaran lomba sudah ditutup karena melewati batas waktu pendaftaran.',
                        'http_status' => 422,
                    ];
                }

                $isBeregu = $lomba->isBeregu()
                    || strtolower(trim($lomba->jenis_pendaftaran ?? '')) === 'beregu';

                // Pendaftaran yang sudah dibatalkan tidak dihitung sebagai pendaftaran aktif.
                $sudahTerdaftar = Pendaftaran::where('id_warga', $idWarga)
                    ->where('id_lomba', $lomba->id_lomba)
                    ->where('status', '!=', 'Dibatalkan')
                    ->exists();

                if ($sudahTerdaftar) {
                    return [
                        'error' => 'Anda sudah terdaftar pada perlombaan ini.',
                        'http_status' => 409,
                    ];
                }

                // PENDAFTARAN INDIVIDU
                if (!$isBeregu) {

                    $jumlahPendaftar = Pendaftaran::where(
                        'id_lomba',
                        $lomba->id_lomba
                    )
                        ->whereIn('status', ['Menunggu', 'Diterima'])
                        ->count();

                    if (
                        $lomba->kapasitas_peserta !== null &&
                        $jumlahPendaftar >= $lomba->kapasitas_peserta
                    ) {
                        return [
                            'error' => 'Mohon maaf, kuota peserta lomba sudah penuh.',
                            'http_status' => 422,
                        ];
                    }

                    $pendaftaran = Pendaftaran::create([
                        'id_warga' => $idWarga,
                        'id_lomba' => $lomba->id_lomba,
                        'id_tim' => null,
                        'nama_tim' => null,
                        'tanggal_daftar' => now(),
                        'status' => 'Menunggu',
                        'catatan' => null,
                    ]);

                    Notifikasi::create([
                        'id_warga' => $idWarga,
                        'judul' => 'Pendaftaran Lomba Berhasil Diajukan',
                        'pesan' => "Pendaftaran Anda untuk lomba '{$lomba->nama_lomba}' berhasil diajukan dan sedang menunggu verifikasi panitia.",
                        'tipe' => 'Lomba',
                        'status_baca' => false,
                    ]);

                    $jumlahPendaftar++;

                    return [
                        'pendaftaran' => $pendaftaran,
                        'is_beregu' => false,
                        'kuota' => [
                            'jumlah_pendaftar' => $jumlahPendaftar,
                            'kapasitas_peserta' => $lomba->kapasitas_peserta,
                            'sisa_kapasitas' => $lomba->kapasitas_peserta !== null
                                ? max(0, $lomba->kapasitas_peserta - $jumlahPendaftar)
                                : null,
                            'kuota_penuh' => $lomba->kapasitas_peserta !== null
                                ? $jumlahPendaftar >= $lomba->kapasitas_peserta
                                : false,
                            'pendaftaran_dibuka' => $lomba->kapasitas_peserta === null
                                || $jumlahPendaftar < $lomba->kapasitas_peserta,
                        ],
                    ];
                }

                // PENDAFTARAN BEREGU
                $kapasitasTim = (int) $lomba->kapasitas_peserta;
                $batasAnggota = (int) $lomba->batas_anggota_tim;

                if ($kapasitasTim <= 0 || $batasAnggota <= 0) {
                    return [
                        'error' => 'Kapasitas tim dan batas anggota tim belum diatur. Silakan hubungi panitia.',
                        'http_status' => 422,
                    ];
                }

                if (
                    $request->filled('nama_tim') ||
                    ($request->has('anggota') && !empty($request->input('anggota')))
                ) {
                    return [
                        'error' => 'Pendaftaran beregu dilakukan secara individu. Cukup kirim id_lomba tanpa nama_tim dan anggota.',
                        'http_status' => 422,
                    ];
                }

                // Menghitung tim lama agar data sebelumnya tetap dipertahankan.
                $jumlahTimLama = Pendaftaran::where(
                    'id_lomba',
                    $lomba->id_lomba
                )
                    ->whereIn('status', ['Menunggu', 'Diterima'])
                    ->whereNotNull('nama_tim')
                    ->whereNull('id_tim')
                    ->count();

                // Menghitung tim otomatis yang sudah terbentuk.
                $jumlahTimOtomatis = TimLomba::where(
                    'id_lomba',
                    $lomba->id_lomba
                )->count();

                // Menghitung peserta baru yang belum memiliki tim.
                $jumlahMenungguTim = Pendaftaran::where(
                    'id_lomba',
                    $lomba->id_lomba
                )
                    ->whereIn('status', ['Menunggu', 'Diterima'])
                    ->whereNull('id_tim')
                    ->whereNull('nama_tim')
                    ->count();

                $slotTimDibutuhkan = (int) ceil(
                    ($jumlahMenungguTim + 1) / $batasAnggota
                );

                if (
                    $jumlahTimLama +
                    $jumlahTimOtomatis +
                    $slotTimDibutuhkan > $kapasitasTim
                ) {
                    return [
                        'error' => 'Mohon maaf, kapasitas seluruh tim untuk lomba ini sudah penuh.',
                        'http_status' => 422,
                    ];
                }

                // Membuat pendaftaran satu warga.
                $pendaftaran = Pendaftaran::create([
                    'id_warga' => $idWarga,
                    'id_lomba' => $lomba->id_lomba,
                    'id_tim' => null,
                    'nama_tim' => null,
                    'tanggal_daftar' => now(),
                    'status' => 'Menunggu',
                    'catatan' => null,
                ]);

                // Mengambil peserta yang belum mendapatkan tim.
                $pesertaMenunggu = Pendaftaran::where(
                    'id_lomba',
                    $lomba->id_lomba
                )
                    ->whereIn('status', ['Menunggu', 'Diterima'])
                    ->whereNull('id_tim')
                    ->whereNull('nama_tim')
                    ->orderBy('tanggal_daftar')
                    ->orderBy('id_pendaftaran')
                    ->get()
                    ->all();

                $jumlahTimTerbentuk = 0;

                while (
                    count($pesertaMenunggu) >= $batasAnggota &&
                    ($jumlahTimLama + $jumlahTimOtomatis + $jumlahTimTerbentuk)
                        < $kapasitasTim
                ) {
                    shuffle($pesertaMenunggu);

                    $anggotaTim = array_splice(
                        $pesertaMenunggu,
                        0,
                        $batasAnggota
                    );

                    $nomorTim = $jumlahTimLama
                        + $jumlahTimOtomatis
                        + $jumlahTimTerbentuk
                        + 1;

                    $tim = TimLomba::create([
                        'id_lomba' => $lomba->id_lomba,
                        'nama_tim' => 'Tim ' . $nomorTim,
                    ]);

                    foreach ($anggotaTim as $peserta) {
                        $peserta->update([
                            'id_tim' => $tim->id_tim,
                        ]);
                    }

                    $jumlahTimTerbentuk++;
                }

                Notifikasi::create([
                    'id_warga' => $idWarga,
                    'judul' => 'Pendaftaran Lomba Berhasil Diajukan',
                    'pesan' => "Pendaftaran Anda untuk lomba '{$lomba->nama_lomba}' berhasil diajukan. Sistem akan mengacak dan membentuk tim ketika jumlah peserta mencukupi.",
                    'tipe' => 'Lomba',
                    'status_baca' => false,
                ]);

                $jumlahTim = $jumlahTimLama
                    + $jumlahTimOtomatis
                    + $jumlahTimTerbentuk;

                $jumlahMenungguTim = count($pesertaMenunggu);

                $jumlahPeserta = Pendaftaran::where(
                    'id_lomba',
                    $lomba->id_lomba
                )
                    ->whereIn('status', ['Menunggu', 'Diterima'])
                    ->count()
                    + AnggotaPendaftaran::whereHas('pendaftaran', function ($query) use ($lomba) {
                        $query->where('id_lomba', $lomba->id_lomba)
                            ->whereIn('status', ['Menunggu', 'Diterima'])
                            ->whereNotNull('nama_tim')
                            ->whereNull('id_tim');
                    })->count();

                $sisaKapasitas = max(
                    0,
                    (($kapasitasTim - $jumlahTim) * $batasAnggota)
                        - $jumlahMenungguTim
                );

                return [
                    'pendaftaran' => $pendaftaran,
                    'is_beregu' => true,
                    'kuota' => [
                        'jumlah_peserta' => $jumlahPeserta,
                        'jumlah_tim' => $jumlahTim,
                        'kapasitas_tim' => $kapasitasTim,
                        'batas_anggota_tim' => $batasAnggota,
                        'peserta_menunggu_tim' => $jumlahMenungguTim,
                        'sisa_kapasitas' => $sisaKapasitas,
                        'kuota_penuh' => $sisaKapasitas <= 0,
                        'pendaftaran_dibuka' => $sisaKapasitas > 0,
                    ],
                ];
            });

            if (isset($hasil['error'])) {
                return response()->json([
                    'success' => false,
                    'message' => $hasil['error'],
                ], $hasil['http_status']);
            }

            $pendaftaran = $hasil['pendaftaran'];

            $pendaftaran->load([
                'warga:id_warga,nama',
                'lomba.kategori',
                'lomba.jadwal',
                'anggota:id_anggota,id_pendaftaran,nama',
                'tim.pendaftaran' => function ($q) {
                    $q->whereNotIn('status', ['Ditolak', 'Dibatalkan'])
                        ->orderBy('id_pendaftaran')
                        ->with('warga:id_warga,nama');
                },
            ]);

            return response()->json([
                'success' => true,
                'message' => $hasil['is_beregu']
                    ? 'Pendaftaran berhasil. Sistem akan membentuk tim secara otomatis ketika jumlah peserta mencukupi.'
                    : 'Pendaftaran lomba berhasil diajukan.',
                'data' => PendaftaranFormatter::format($pendaftaran, true),
                'kuota' => $hasil['kuota'],
            ], 201);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat memproses pendaftaran lomba.',
            ], 500);
        }
    }

    /**
     * PB-04: Melihat detail pendaftaran milik warga yang sedang login.
     *
     * @OA\Get(
     *     path="/api/warga/pendaftaran/{id}",
     *     operationId="getDetailPendaftaranWarga",
     *     tags={"Warga - Lomba & Pendaftaran"},
     *     summary="Melihat detail pendaftaran lomba",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Detail pendaftaran berhasil diambil"
     *     ),
     *     @OA\Response(response=404, description="Pendaftaran tidak ditemukan"),
     *     @OA\Response(response=401, description="Belum login")
     * )
     */
    public function show(Request $request, $id): JsonResponse
    {
        $idWarga = $request->user()->id_warga;

        if (!$idWarga) {
            return response()->json([
                'success' => false,
                'message' => 'Akun tidak terhubung dengan data warga.',
            ], 403);
        }

        $pendaftaran = Pendaftaran::with([
            'warga:id_warga,nama',
            'lomba.kategori',
            'lomba.jadwal',
            'anggota:id_anggota,id_pendaftaran,nama',
            'tim.pendaftaran' => function ($q) {
                $q->whereNotIn('status', ['Ditolak', 'Dibatalkan'])
                    ->orderBy('id_pendaftaran')
                    ->with('warga:id_warga,nama');
            },
        ])
            ->where('id_pendaftaran', $id)
            ->where('id_warga', $idWarga)
            ->first();

        if (!$pendaftaran) {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail pendaftaran berhasil diambil.',
            'data' => PendaftaranFormatter::format($pendaftaran, true),
        ]);
    }

    /**
     * PB-04: Membatalkan pendaftaran milik warga yang sedang login.
     *
     * @OA\Delete(
     *     path="/api/warga/pendaftaran/{id}",
     *     operationId="batalkanPendaftaranWarga",
     *     tags={"Warga - Lomba & Pendaftaran"},
     *     summary="Membatalkan pendaftaran lomba",
     *     description="Mengubah status pendaftaran menjadi Dibatalkan tanpa menghapus data dari database.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Pendaftaran berhasil dibatalkan"
     *     ),
     *     @OA\Response(response=403, description="Akun tidak terhubung dengan data warga"),
     *     @OA\Response(response=404, description="Pendaftaran tidak ditemukan"),
     *     @OA\Response(response=422, description="Pendaftaran tidak dapat dibatalkan"),
     *     @OA\Response(response=401, description="Belum login")
     * )
     */
    public function destroy(Request $request, $id): JsonResponse
    {
        $idWarga = $request->user()->id_warga;

        if (!$idWarga) {
            return response()->json([
                'success' => false,
                'message' => 'Akun tidak terhubung dengan data warga.',
            ], 403);
        }

        $pendaftaran = Pendaftaran::where('id_pendaftaran', $id)
            ->where('id_warga', $idWarga)
            ->first();

        if (!$pendaftaran) {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran tidak ditemukan.',
            ], 404);
        }

        if ($pendaftaran->status !== 'Menunggu') {
            return response()->json([
                'success' => false,
                'message' => 'Pendaftaran hanya dapat dibatalkan ketika masih berstatus Menunggu.',
            ], 422);
        }

        if ($pendaftaran->id_tim !== null || $pendaftaran->nama_tim !== null) {
            return response()->json([
                'success' => false,
                'message' => 'Pendaftaran tidak dapat dibatalkan karena peserta sudah tergabung dalam tim.',
            ], 422);
        }

        // Mengubah status tanpa menghapus data pendaftaran.
        $pendaftaran->update([
            'status' => 'Dibatalkan',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pendaftaran lomba berhasil dibatalkan.',
            'data' => $pendaftaran->fresh(),
        ]);
    }
}
