<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AnggotaPendaftaran;
use App\Models\Lomba;
use App\Models\Pendaftaran;
use App\Models\TimLomba;
use App\Support\PendaftaranFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * PB-04: Pengelolaan pendaftaran oleh Admin dan Panitia.
 */
class PendaftaranManagementController extends Controller
{
    /**
     * Menampilkan seluruh pendaftaran.
     *
     * @OA\Get(
     *     path="/api/admin/pendaftaran",
     *     operationId="adminDaftarPendaftaran",
     *     tags={"Manajemen - Lomba & Pendaftaran"},
     *     summary="Melihat seluruh pendaftaran",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="status", in="query", required=false, @OA\Schema(type="string", enum={"Menunggu","Diterima","Ditolak"})),
     *     @OA\Parameter(name="id_lomba", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="search", in="query", required=false, @OA\Schema(type="string")),
     *     @OA\Response(response=200, description="Daftar pendaftaran berhasil diambil"),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akses ditolak")
     * )
     *
     * @OA\Get(
     *     path="/api/panitia/pendaftaran",
     *     operationId="panitiaDaftarPendaftaran",
     *     tags={"Manajemen - Lomba & Pendaftaran"},
     *     summary="Melihat seluruh pendaftaran",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="status", in="query", required=false, @OA\Schema(type="string", enum={"Menunggu","Diterima","Ditolak"})),
     *     @OA\Parameter(name="id_lomba", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="search", in="query", required=false, @OA\Schema(type="string")),
     *     @OA\Response(response=200, description="Daftar pendaftaran berhasil diambil"),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akses ditolak")
     * )
     */
   public function index(Request $request): JsonResponse
{
    $validator = Validator::make($request->all(), [
        'status' => [
            'nullable',
            'in:Menunggu,Diterima,Ditolak,Dibatalkan',
        ],
        'id_lomba' => [
            'nullable',
            'integer',
            'exists:lomba,id_lomba',
        ],
        'search' => [
            'nullable',
            'string',
            'max:100',
        ],
        'page' => [
            'nullable',
            'integer',
            'min:1',
        ],
    ]);

    if ($validator->fails()) {
        return response()->json([
            'success' => false,
            'message' => 'Validasi filter pendaftaran gagal.',
            'errors' => $validator->errors(),
        ], 422);
    }

    $query = Pendaftaran::with([
        'warga',
        'lomba.kategori',
        'lomba.jadwal',
        'anggota',
        'tim.pendaftaran' => function ($q) {
            $q->whereNotIn('status', ['Ditolak', 'Dibatalkan'])
                ->orderBy('id_pendaftaran')
                ->with('warga:id_warga,nama,no_hp');
        },
    ]);

    // Filter berdasarkan status
    if ($request->filled('status')) {
        $query->where('status', $request->status);
    }

    // Filter berdasarkan lomba
    if ($request->filled('id_lomba')) {
        $query->where('id_lomba', $request->id_lomba);
    }

    // Search nama warga, lomba, tim (legacy & otomatis), anggota (legacy & otomatis), dan status
    if ($request->filled('search')) {
        $search = trim($request->search);

        $query->where(function ($q) use ($search) {

            // Nama warga yang mendaftar
            $q->whereHas('warga', function ($warga) use ($search) {
                $warga->where('nama', 'like', "%{$search}%");
            })

            // Nama lomba
            ->orWhereHas('lomba', function ($lomba) use ($search) {
                $lomba->where('nama_lomba', 'like', "%{$search}%");
            })

            // Nama tim legacy
            ->orWhere('nama_tim', 'like', "%{$search}%")

            // Status pendaftaran
            ->orWhere('status', 'like', "%{$search}%")

            // Nama anggota tim legacy
            ->orWhereHas('anggota', function ($anggota) use ($search) {
                $anggota->where('nama', 'like', "%{$search}%");
            })

            // Nama tim otomatis dan anggota tim otomatis (aktif)
            ->orWhereHas('tim', function ($tim) use ($search) {
                $tim->where('nama_tim', 'like', "%{$search}%")
                    ->orWhereHas('pendaftaran', function ($memberReg) use ($search) {
                        $memberReg->whereNotIn('status', ['Ditolak', 'Dibatalkan'])
                            ->whereHas('warga', function ($memberWarga) use ($search) {
                                $memberWarga->where('nama', 'like', "%{$search}%");
                            });
                    });
            });
        });
    }

    $pendaftaran = $query
        ->orderByDesc('tanggal_daftar')
        ->orderByDesc('id_pendaftaran')
        ->paginate(20);

    $pendaftaran->through(
        fn (Pendaftaran $item) => PendaftaranFormatter::format($item, false)
    );

    return response()->json([
        'success' => true,
        'message' => 'Daftar pendaftaran berhasil diambil.',
        'data' => $pendaftaran,
    ]);
}
    /**
     * Melihat detail pendaftaran.
     *
     * @OA\Get(
     *     path="/api/admin/pendaftaran/{id}",
     *     operationId="adminDetailPendaftaran",
     *     tags={"Manajemen - Lomba & Pendaftaran"},
     *     summary="Melihat detail pendaftaran",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Detail pendaftaran berhasil diambil"),
     *     @OA\Response(response=404, description="Pendaftaran tidak ditemukan")
     * )
     *
     * @OA\Get(
     *     path="/api/panitia/pendaftaran/{id}",
     *     operationId="panitiaDetailPendaftaran",
     *     tags={"Manajemen - Lomba & Pendaftaran"},
     *     summary="Melihat detail pendaftaran",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Detail pendaftaran berhasil diambil"),
     *     @OA\Response(response=404, description="Pendaftaran tidak ditemukan")
     * )
     */
    public function show($id): JsonResponse
    {
        $pendaftaran = Pendaftaran::with([
            'warga',
            'lomba.kategori',
            'lomba.jadwal',
            'anggota',
            'tim.pendaftaran' => function ($q) {
                $q->whereNotIn('status', ['Ditolak', 'Dibatalkan'])
                    ->orderBy('id_pendaftaran')
                    ->with('warga:id_warga,nama,no_hp');
            },
        ])->where('id_pendaftaran', $id)->first();

        if (!$pendaftaran) {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail pendaftaran berhasil diambil.',
            'data' => PendaftaranFormatter::format($pendaftaran, false),
        ]);
    }

    /**
     * Mengubah status pendaftaran.
     *
     * @OA\Patch(
     *     path="/api/admin/pendaftaran/{id}/status",
     *     operationId="adminUbahStatusPendaftaran",
     *     tags={"Manajemen - Lomba & Pendaftaran"},
     *     summary="Mengubah status pendaftaran",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"status"},
     *         @OA\Property(property="status", type="string", enum={"Menunggu","Diterima","Ditolak"}, example="Diterima"),
     *         @OA\Property(property="catatan", type="string", nullable=true, example="Persyaratan belum lengkap")
     *     )),
     *     @OA\Response(response=200, description="Status pendaftaran berhasil diperbarui"),
     *     @OA\Response(response=404, description="Pendaftaran tidak ditemukan"),
     *     @OA\Response(response=422, description="Validasi gagal")
     * )
     *
     * @OA\Patch(
     *     path="/api/panitia/pendaftaran/{id}/status",
     *     operationId="panitiaUbahStatusPendaftaran",
     *     tags={"Manajemen - Lomba & Pendaftaran"},
     *     summary="Mengubah status pendaftaran",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"status"},
     *         @OA\Property(property="status", type="string", enum={"Menunggu","Diterima","Ditolak"}, example="Diterima"),
     *         @OA\Property(property="catatan", type="string", nullable=true, example="Persyaratan belum lengkap")
     *     )),
     *     @OA\Response(response=200, description="Status pendaftaran berhasil diperbarui"),
     *     @OA\Response(response=404, description="Pendaftaran tidak ditemukan"),
     *     @OA\Response(response=422, description="Validasi gagal")
     * )
     */
   public function updateStatus(Request $request, $id): JsonResponse
{
    $validator = Validator::make($request->all(), [
        'status' => [
            'required',
            'in:Diterima,Ditolak',
        ],
        'catatan' => [
            'nullable',
            'string',
            'max:1000',
        ],
    ]);

    if ($validator->fails()) {
        return response()->json([
            'success' => false,
            'message' => 'Validasi gagal.',
            'errors' => $validator->errors(),
        ], 422);
    }

    $hasil = DB::transaction(function () use ($request, $id) {

        $pendaftaran = Pendaftaran::where('id_pendaftaran', $id)
            ->lockForUpdate()
            ->first();

        if (!$pendaftaran) {
            return [
                'error' => true,
                'code' => 404,
                'message' => 'Data pendaftaran tidak ditemukan.',
            ];
        }

        // Pendaftaran hanya dapat diproses jika statusnya Menunggu
        if ($pendaftaran->status !== 'Menunggu') {
            return [
                'error' => true,
                'code' => 422,
                'message' => 'Pendaftaran ini sudah diproses. Status tidak dapat diubah kembali.',
                'status_sekarang' => $pendaftaran->status,
            ];
        }

        $pendaftaran->status = $request->status;

        if ($request->has('catatan')) {
            $pendaftaran->catatan = $request->catatan;
        }

        $pendaftaran->save();

        return [
            'error' => false,
            'data' => PendaftaranFormatter::format(
                $pendaftaran->load([
                    'warga',
                    'lomba.kategori',
                    'lomba.jadwal',
                    'anggota',
                    'tim.pendaftaran' => function ($q) {
                        $q->whereNotIn('status', ['Ditolak', 'Dibatalkan'])
                            ->orderBy('id_pendaftaran')
                            ->with('warga:id_warga,nama,no_hp');
                    },
                ]),
                false
            ),
        ];
    });

    if ($hasil['error']) {
        return response()->json([
            'success' => false,
            'message' => $hasil['message'],
            'data' => isset($hasil['status_sekarang'])
                ? ['status_sekarang' => $hasil['status_sekarang']]
                : null,
        ], $hasil['code']);
    }

    return response()->json([
        'success' => true,
        'message' => 'Status pendaftaran berhasil diperbarui menjadi ' . $request->status . '.',
        'data' => $hasil['data'],
    ]);
}

    /**
     * Melihat pendaftar pada lomba tertentu.
     *
     * @OA\Get(
     *     path="/api/admin/lomba/{id}/pendaftaran",
     *     operationId="adminPendaftarPerLomba",
     *     tags={"Manajemen - Lomba & Pendaftaran"},
     *     summary="Melihat daftar pendaftar pada lomba tertentu",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="status", in="query", required=false, @OA\Schema(type="string", enum={"Menunggu","Diterima","Ditolak"})),
     *     @OA\Response(response=200, description="Daftar pendaftar berhasil diambil"),
     *     @OA\Response(response=404, description="Lomba tidak ditemukan")
     * )
     *
     * @OA\Get(
     *     path="/api/panitia/lomba/{id}/pendaftaran",
     *     operationId="panitiaPendaftarPerLomba",
     *     tags={"Manajemen - Lomba & Pendaftaran"},
     *     summary="Melihat daftar pendaftar pada lomba tertentu",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="status", in="query", required=false, @OA\Schema(type="string", enum={"Menunggu","Diterima","Ditolak"})),
     *     @OA\Response(response=200, description="Daftar pendaftar berhasil diambil"),
     *     @OA\Response(response=404, description="Lomba tidak ditemukan")
     * )
     */
    public function byLomba(Request $request, $id): JsonResponse
{
    $lomba = Lomba::with('kategori')
        ->where('id_lomba', $id)
        ->first();

    if (!$lomba) {
        return response()->json([
            'success' => false,
            'message' => 'Data lomba tidak ditemukan.',
        ], 404);
    }

    $validator = Validator::make($request->all(), [
        'status' => 'nullable|in:Menunggu,Diterima,Ditolak,Dibatalkan',
        'page' => 'nullable|integer|min:1',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'success' => false,
            'message' => 'Filter pendaftaran tidak valid.',
            'errors' => $validator->errors(),
        ], 422);
    }

    $query = Pendaftaran::with([
        'warga',
        'anggota',
        'tim.pendaftaran' => function ($q) {
            $q->whereNotIn('status', ['Ditolak', 'Dibatalkan'])
                ->orderBy('id_pendaftaran')
                ->with(['warga:id_warga,nama,no_hp', 'anggota']);
        },
    ])->where('id_lomba', $id);

    if ($request->filled('status')) {
        $query->where('status', $request->status);
    }

    $pendaftaran = $query
        ->orderByDesc('tanggal_daftar')
        ->orderByDesc('id_pendaftaran')
        ->paginate(20);

    $pendaftaran->through(function (Pendaftaran $item) use ($lomba) {
        $item->setRelation('lomba', $lomba);
        $formatted = PendaftaranFormatter::format($item, false);
        unset($formatted['lomba']);

        return $formatted;
    });

    return response()->json([
        'success' => true,
        'message' => 'Daftar pendaftar lomba berhasil diambil.',
        'lomba' => [
            'id_lomba' => $lomba->id_lomba,
            'nama_lomba' => $lomba->nama_lomba,
            'kategori' => $lomba->kategori,
            'jenis_pendaftaran' => $lomba->jenis_pendaftaran,
            'status' => $lomba->status,
        ],
        'data' => $pendaftaran,
    ]);
}
    /**
     * Melihat kuota lomba.
     *
     * @OA\Get(
     *     path="/api/admin/lomba/{id}/kuota",
     *     operationId="adminKuotaLomba",
     *     tags={"Manajemen - Lomba & Pendaftaran"},
     *     summary="Melihat penggunaan kuota lomba",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Informasi kuota berhasil diambil"),
     *     @OA\Response(response=404, description="Lomba tidak ditemukan")
     * )
     *
     * @OA\Get(
     *     path="/api/panitia/lomba/{id}/kuota",
     *     operationId="panitiaKuotaLomba",
     *     tags={"Manajemen - Lomba & Pendaftaran"},
     *     summary="Melihat penggunaan kuota lomba",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Informasi kuota berhasil diambil"),
     *     @OA\Response(response=404, description="Lomba tidak ditemukan")
     * )
     */
    public function kuota($id): JsonResponse
    {
        $lomba = Lomba::where('id_lomba', $id)->first();

        if (!$lomba) {
            return response()->json([
                'success' => false,
                'message' => 'Data lomba tidak ditemukan.',
            ], 404);
        }

        $pendaftaranAktif = Pendaftaran::where('id_lomba', $id)
            ->whereIn('status', ['Menunggu', 'Diterima']);

        $jumlahPendaftar = (clone $pendaftaranAktif)->count();

        // Kuota lomba individu dihitung berdasarkan jumlah pendaftaran.
        if (!$lomba->isBeregu()) {
            $kapasitas = $lomba->kapasitas_peserta;

            $sisa = $kapasitas !== null
                ? max(0, $kapasitas - $jumlahPendaftar)
                : null;

            return response()->json([
                'success' => true,
                'message' => 'Informasi kuota lomba berhasil diambil.',
                'data' => [
                    'id_lomba' => $lomba->id_lomba,
                    'nama_lomba' => $lomba->nama_lomba,
                    'jenis_pendaftaran' => $lomba->jenis_pendaftaran,
                    'jumlah_peserta' => $jumlahPendaftar,
                    'kapasitas_peserta' => $kapasitas,
                    'sisa_kapasitas' => $sisa,
                    'kuota_penuh' => $kapasitas !== null
                        ? $jumlahPendaftar >= $kapasitas
                        : false,
                    'pendaftaran_dibuka' => $lomba->status === 'Dibuka'
                        && ($kapasitas === null || $jumlahPendaftar < $kapasitas),
                ],
            ]);
        }

        // Kuota lomba beregu dihitung berdasarkan jumlah tim.
        $kapasitasTim = (int) $lomba->kapasitas_peserta;
        $batasAnggota = (int) $lomba->batas_anggota_tim;

        $jumlahTimLama = (clone $pendaftaranAktif)
            ->whereNotNull('nama_tim')
            ->whereNull('id_tim')
            ->count();

        $jumlahTimOtomatis = TimLomba::where(
            'id_lomba',
            $id
        )->count();

        $jumlahMenungguTim = (clone $pendaftaranAktif)
            ->whereNull('id_tim')
            ->whereNull('nama_tim')
            ->count();

        $jumlahTimTerpakai = $jumlahTimLama
            + $jumlahTimOtomatis
            + ($batasAnggota > 0
                ? (int) ceil($jumlahMenungguTim / $batasAnggota)
                : 0);

        $anggotaTimLama = AnggotaPendaftaran::whereHas(
            'pendaftaran',
            function ($query) use ($id) {
                $query->where('id_lomba', $id)
                    ->whereIn('status', ['Menunggu', 'Diterima'])
                    ->whereNotNull('nama_tim')
                    ->whereNull('id_tim');
            }
        )->count();

        $totalPeserta = $jumlahPendaftar + $anggotaTimLama;

        $sisaKapasitas = ($kapasitasTim > 0 && $batasAnggota > 0)
            ? max(
                0,
                (($kapasitasTim - $jumlahTimLama - $jumlahTimOtomatis)
                    * $batasAnggota) - $jumlahMenungguTim
            )
            : 0;

        $sisaSlotTim = max(0, $kapasitasTim - $jumlahTimLama - $jumlahTimOtomatis);

        $alasanBelumDapatTim = null;
        if ($jumlahMenungguTim > 0) {
            if ($lomba->status === 'Dibuka') {
                $alasanBelumDapatTim = 'Pendaftaran masih dibuka; peserta menunggu pengacakan normal atau penutupan pendaftaran.';
            } elseif ($lomba->status !== 'Selesai') {
                $alasanBelumDapatTim = 'Lomba berstatus Nonaktif; pemerataan tim hanya berjalan saat pendaftaran berstatus Selesai.';
            } elseif ($jumlahMenungguTim < 3) {
                $alasanBelumDapatTim = 'Jumlah peserta tersisa kurang dari 3 orang sehingga tidak dapat membentuk tim baru.';
            } elseif ($sisaSlotTim <= 0) {
                $alasanBelumDapatTim = 'Kapasitas tim lomba sudah penuh sehingga tidak dapat membentuk tim tambahan.';
            } else {
                $alasanBelumDapatTim = 'Tersedia peserta menunggu yang dapat diproses melalui pemerataan tim.';
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Informasi kuota lomba berhasil diambil.',
            'data' => [
                'id_lomba' => $lomba->id_lomba,
                'nama_lomba' => $lomba->nama_lomba,
                'jenis_pendaftaran' => $lomba->jenis_pendaftaran,
                'jumlah_peserta' => $totalPeserta,
                'jumlah_tim' => $jumlahTimTerpakai,
                'kapasitas_tim' => $kapasitasTim,
                'batas_anggota_tim' => $batasAnggota,
                'peserta_menunggu_tim' => $jumlahMenungguTim,
                'sisa_kapasitas' => $sisaKapasitas,
                'kuota_penuh' => $sisaKapasitas <= 0,
                'pendaftaran_dibuka' => $lomba->status === 'Dibuka'
                    && $sisaKapasitas > 0,
                'pemerataan_tim' => [
                    'pendaftaran_ditutup' => $lomba->status === 'Selesai',
                    'sisa_slot_tim' => $sisaSlotTim,
                    'peserta_belum_dapat_tim' => $jumlahMenungguTim,
                    'alasan_belum_dapat_tim' => $alasanBelumDapatTim,
                ],
            ],
        ]);
    }
}
