<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Iuran;
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\Periode;
use App\Models\TagihanIuran;
use App\Models\Warga;
use App\Services\PaymentConfirmationWhatsAppService;
use Cloudinary\Cloudinary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use OpenApi\Annotations as OA;
use Throwable;

class IuranController extends Controller
{
    private const SORT_OPTIONS = [
        'terbaru',
        'terlama',
        'nominal_tertinggi',
        'nominal_terendah',
        'jatuh_tempo_terdekat',
        'status_pembayaran',
    ];

    public function __construct(
        private readonly PaymentConfirmationWhatsAppService $paymentConfirmationWhatsApp
    ) {
    }
    /**
     * Mengambil daftar iuran milik warga yang login.
     *
     * @OA\Get(
     *     path="/api/warga/iuran",
     *     operationId="getDaftarIuranWarga",
     *     tags={"Warga - Iuran & Transparansi"},
     *     summary="Melihat daftar iuran warga pada periode aktif",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="status",
     *         in="query",
     *         required=false,
     *         description="Filter status iuran",
     *         @OA\Schema(
     *             type="string",
     *             enum={"Semua", "Belum Bayar", "Sudah Bayar"},
     *             example="Semua"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="sort",
     *         in="query",
     *         required=false,
     *         description="Pengurutan daftar iuran",
     *         @OA\Schema(
     *             type="string",
     *             enum={"terbaru", "terlama", "nominal_tertinggi", "nominal_terendah", "jatuh_tempo_terdekat", "status_pembayaran"},
     *             example="jatuh_tempo_terdekat"
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Daftar iuran berhasil diambil",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="data", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akun tidak terhubung dengan warga"),
     *     @OA\Response(response=422, description="Parameter tidak valid")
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

        $validated = $request->validate([
            'status' => [
                'nullable',
                Rule::in(['Semua', 'Belum Bayar', 'Sudah Bayar']),
            ],
            'sort' => [
                'nullable',
                Rule::in(self::SORT_OPTIONS),
            ],
        ]);

        $periodeAktif = Periode::aktif();

        if (!$periodeAktif) {
            return response()->json([
                'success' => true,
                'message' => 'Belum ada periode kegiatan aktif.',
                'periode_aktif' => null,
                'data' => [],
            ]);
        }

        $status = $validated['status'] ?? 'Semua';

        $query = Iuran::with([
            'periode',
            'tagihan:id_tagihan,nama_tagihan',
            'pembayaran' => function ($q) {
                $q->orderByDesc('created_at');
            },
        ])
            ->where('id_warga', $idWarga)
            ->where('id_periode', $periodeAktif->id_periode);

        if ($status === 'Belum Bayar') {
            $query->where('status', 'Belum Bayar');
        } elseif ($status === 'Sudah Bayar') {
            $query->where('status', 'Sudah Bayar');
        }

        $this->applyIuranSorting(
            $query,
            $validated['sort'] ?? null,
            'jatuh_tempo_terdekat'
        );

        $iuran = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar tagihan iuran berhasil diambil.',
            'periode_aktif' => [
                'id_periode' => $periodeAktif->id_periode,
                'tahun' => $periodeAktif->tahun,
                'nama_kegiatan' => $periodeAktif->nama_kegiatan,
            ],
            'data' => $iuran,
        ]);
    }

        /**
     * Mengambil detail iuran milik warga yang login.
     *
     * @OA\Get(
     *     path="/api/warga/iuran/{id_iuran}",
     *     operationId="getDetailIuranWarga",
     *     tags={"Warga - Iuran & Transparansi"},
     *     summary="Melihat detail iuran warga",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id_iuran",
     *         in="path",
     *         required=true,
     *         description="ID iuran",
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Detail iuran berhasil diambil",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akun tidak terhubung dengan warga"),
     *     @OA\Response(response=404, description="Data iuran tidak ditemukan")
     * )
     */
    public function show(Request $request, int $id_iuran): JsonResponse
    {
        $idWarga = $request->user()->id_warga;

        if (!$idWarga) {
            return response()->json([
                'success' => false,
                'message' => 'Akun tidak terhubung dengan data warga.',
            ], 403);
        }

        $iuran = Iuran::with([
            'periode',
            'pembayaran' => function ($q) {
                $q->with([
                    'verifikator' => function ($v) {
                        $v->select('id_akun', 'username');
                    },
                ])->orderByDesc('created_at');
            },
        ])
            ->where('id_iuran', $id_iuran)
            ->where('id_warga', $idWarga)
            ->first();

        if (!$iuran) {
            return response()->json([
                'success' => false,
                'message' => 'Data iuran tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail iuran berhasil diambil.',
            'data' => $iuran,
        ]);
    }

       /**
     * Mengajukan pembayaran iuran dan mengunggah bukti pembayaran.
     *
     * @OA\Post(
     *     path="/api/warga/iuran/{id_iuran}/pembayaran",
     *     operationId="ajukanPembayaranIuranWarga",
     *     tags={"Warga - Iuran & Transparansi"},
     *     summary="Mengajukan pembayaran iuran",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id_iuran",
     *         in="path",
     *         required=true,
     *         description="ID iuran yang akan dibayar",
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 required={"metode", "nominal", "bukti_bayar"},
     *                 @OA\Property(
     *                     property="metode",
     *                     type="string",
     *                     example="QRIS"
     *                 ),
     *                 @OA\Property(
     *                     property="nominal",
     *                     type="number",
     *                     format="float",
     *                     example=50000
     *                 ),
     *                 @OA\Property(
     *                     property="bukti_bayar",
     *                     type="string",
     *                     format="binary"
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Pembayaran berhasil diajukan",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akun tidak terhubung dengan warga"),
     *     @OA\Response(response=404, description="Data iuran tidak ditemukan"),
     *     @OA\Response(response=409, description="Pengajuan sebelumnya masih menunggu verifikasi"),
     *     @OA\Response(response=422, description="Data pembayaran tidak valid atau nominal tidak sesuai"),
     *     @OA\Response(response=500, description="Gagal mengajukan pembayaran")
     * )
     */
    public function bayar(Request $request, int $id_iuran): JsonResponse
    {
        $akun = $request->user();
        $idWarga = $akun->id_warga;

        if (!$idWarga) {
            return response()->json([
                'success' => false,
                'message' => 'Akun tidak terhubung dengan data warga.',
            ], 403);
        }

        $iuran = Iuran::where('id_iuran', $id_iuran)
            ->where('id_warga', $idWarga)
            ->first();

        if (!$iuran) {
            return response()->json([
                'success' => false,
                'message' => 'Data iuran tidak ditemukan.',
            ], 404);
        }

        if ($iuran->status === 'Sudah Bayar') {
            return response()->json([
                'success' => false,
                'message' => 'Iuran ini sudah lunas.',
            ], 422);
        }

        if (!$iuran->is_aktif) {
            return response()->json([
                'success' => false,
                'message' => 'Tagihan ini tidak aktif dan tidak dapat dibayar.',
            ], 422);
        }

        $menungguVerifikasi = Pembayaran::where(
            'id_iuran',
            $iuran->id_iuran
        )
            ->where('status_verifikasi', 'Menunggu')
            ->exists();

        if ($menungguVerifikasi) {
            return response()->json([
                'success' => false,
                'message' => 'Pengajuan pembayaran sebelumnya masih menunggu verifikasi panitia.',
            ], 409);
        }

        $validated = $request->validate([
            'metode' => ['required', 'string', 'max:50'],
            'nominal' => ['required', 'numeric', 'min:1'],
            'bukti_bayar' => [
                'required',
                'image',
                'mimes:jpeg,png,jpg,webp',
                'max:2048',
            ],
        ]);

        $nominalTagihan = round((float) $iuran->nominal, 2);
        $nominalAktual = round((float) $validated['nominal'], 2);

        if ($nominalAktual < $nominalTagihan) {
            return response()->json([
                'success' => false,
                'message' => 'Nominal pembayaran tidak boleh kurang dari tagihan iuran (Rp ' .
                    number_format($nominalTagihan, 0, ',', '.') . ').',
            ], 422);
        }

        // Hitung kelebihan dan sumbangan sukarela otomatis di backend; abaikan nilai dari request.
        $kelebihanBayar = round(max(0, $nominalAktual - $nominalTagihan), 2);
        $nominalSumbangan = $kelebihanBayar;

        $publicId = null;

        try {
            $upload = $this->uploadBuktiBayar(
                $request->file('bukti_bayar')->getRealPath()
            );

            $publicId = $upload['public_id'];
            $secureUrl = $upload['secure_url'];
            $format = $upload['format'];

            $pembayaran = DB::transaction(function () use (
                $iuran,
                $validated,
                $idWarga,
                $nominalAktual,
                $nominalTagihan,
                $kelebihanBayar,
                $nominalSumbangan,
                $publicId,
                $secureUrl,
                $format
            ) {
                $lockedIuran = Iuran::where('id_iuran', $iuran->id_iuran)
                    ->lockForUpdate()
                    ->firstOrFail();

                $p = Pembayaran::create([
                    'id_iuran' => $lockedIuran->id_iuran,
                    'tanggal_bayar' => now(),
                    'nominal' => $nominalAktual,
                    'nominal_tagihan' => $nominalTagihan,
                    'kelebihan_bayar' => $kelebihanBayar,
                    'nominal_sumbangan' => $nominalSumbangan,
                    'metode' => $validated['metode'],
                    'bukti_bayar' => $secureUrl,
                    'cloudinary_public_id' => $publicId,
                    'cloudinary_format' => $format,
                    'status_verifikasi' => 'Menunggu',
                    'diverifikasi_oleh' => null,
                    'tanggal_verifikasi' => null,
                ]);

                $pesanNotifikasi = 'Pembayaran iuran sebesar Rp ' .
                    number_format($nominalAktual, 0, ',', '.') .
                    ($nominalSumbangan > 0
                        ? ' (termasuk sumbangan sukarela Rp ' . number_format($nominalSumbangan, 0, ',', '.') . ')'
                        : '') .
                    ' berhasil diajukan dan sedang menunggu verifikasi panitia.';

                Notifikasi::create([
                    'id_warga' => $idWarga,
                    'judul' => 'Pengajuan Pembayaran Iuran',
                    'pesan' => $pesanNotifikasi,
                    'tipe' => 'Iuran',
                    'status_baca' => false,
                ]);

                return $p;
            });

            return response()->json([
                'success' => true,
                'message' => 'Pembayaran iuran berhasil diajukan dan sedang menunggu verifikasi panitia.',
                'data' => $pembayaran,
            ], 201);

        } catch (Throwable $e) {
            if ($publicId) {
                try {
                    (new Cloudinary())->uploadApi()->destroy($publicId, [
                        'resource_type' => 'image',
                        'type' => 'authenticated',
                    ]);
                } catch (Throwable $cleanupError) {
                    report($cleanupError);
                }
            }

            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengajukan pembayaran. Silakan coba kembali.',
            ], 500);
        }
    }

    /**
     * Mengunggah file bukti pembayaran ke Cloudinary dengan tipe authenticated.
     *
     * @return array{public_id: string, secure_url: string, format: string}
     */
    protected function uploadBuktiBayar(string $realPath): array
    {
        $cloudinary = new Cloudinary();

        $upload = $cloudinary->uploadApi()->upload($realPath, [
            'folder' => 'pad/bukti-pembayaran',
            'resource_type' => 'image',
            'type' => 'authenticated',
        ]);

        return [
            'public_id' => $upload['public_id'],
            'secure_url' => $upload['secure_url'],
            'format' => $upload['format'],
        ];
    }

        /**
     * Mengakses bukti pembayaran dengan pemeriksaan hak akses.
     *
     * @OA\Get(
     *     path="/api/pembayaran/{id_pembayaran}/bukti",
     *     operationId="getBuktiPembayaranIuran",
     *     tags={"Manajemen - Iuran & Tagihan"},
     *     summary="Mengakses bukti pembayaran iuran",
     *     description="Admin dan Panitia dapat mengakses seluruh bukti pembayaran. Warga hanya dapat mengakses bukti pembayaran miliknya sendiri.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id_pembayaran",
     *         in="path",
     *         required=true,
     *         description="ID pembayaran",
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Bukti pembayaran berhasil diakses",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(property="url", type="string", example="https://example.com/bukti.jpg"),
     *                 @OA\Property(property="expires_in", type="integer", nullable=true, example=300)
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Tidak memiliki hak akses"),
     *     @OA\Response(response=404, description="Data atau bukti pembayaran tidak ditemukan"),
     *     @OA\Response(response=500, description="Gagal mengambil bukti pembayaran")
     * )
     */
    public function buktiBayar(
        Request $request,
        int $id_pembayaran
    ): JsonResponse {
        $akun = $request->user();

        $pembayaran = Pembayaran::with('iuran')
            ->find($id_pembayaran);

        if (!$pembayaran) {
            return response()->json([
                'success' => false,
                'message' => 'Data pembayaran tidak ditemukan.',
            ], 404);
        }

        // Memuat relasi role dari database.
        $akun->load('role');

        $namaRole = strtolower(
            $akun->role?->nama_role ?? ''
        );

        // Admin dan Panitia dapat mengakses semua bukti.
        $bolehAkses = in_array(
            $namaRole,
            ['admin', 'panitia'],
            true
        );

        // Warga hanya dapat mengakses bukti miliknya sendiri.
        if (
            $namaRole === 'warga' &&
            $pembayaran->iuran &&
            (int) $pembayaran->iuran->id_warga ===
            (int) $akun->id_warga
        ) {
            $bolehAkses = true;
        }

        if (!$bolehAkses) {
            return response()->json([
                'success' => false,
                'message' => 'Kamu tidak memiliki akses ke bukti pembayaran ini.',
            ], 403);
        }

        // Mendukung bukti pembayaran lama.
        if (!$pembayaran->cloudinary_public_id) {
            if (!$pembayaran->bukti_bayar) {
                return response()->json([
                    'success' => false,
                    'message' => 'Bukti pembayaran tidak tersedia.',
                ], 404);
            }

            $url = filter_var(
                $pembayaran->bukti_bayar,
                FILTER_VALIDATE_URL
            )
                ? $pembayaran->bukti_bayar
                : asset('storage/' . $pembayaran->bukti_bayar);

            return response()->json([
                'success' => true,
                'message' => 'Bukti pembayaran berhasil ditemukan.',
                'data' => [
                    'url' => $url,
                    'expires_in' => null,
                ],
            ]);
        }

        if (!$pembayaran->cloudinary_format) {
            return response()->json([
                'success' => false,
                'message' => 'Format bukti pembayaran tidak tersedia.',
            ], 404);
        }

        try {
            $cloudinary = new Cloudinary();

            $url = $cloudinary->uploadApi()->privateDownloadUrl(
                $pembayaran->cloudinary_public_id,
                $pembayaran->cloudinary_format,
                [
                    'resource_type' => 'image',
                    'type' => 'authenticated',
                    'expires_at' => time() + 300,
                ]
            );

            return response()->json([
                'success' => true,
                'message' => 'Bukti pembayaran berhasil diakses.',
                'data' => [
                    'url' => $url,
                    'expires_in' => 300,
                ],
            ]);

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil bukti pembayaran.',
            ], 500);
        }
    }

        /**
     * Mengambil transparansi iuran seluruh warga.
     *
     * @OA\Get(
     *     path="/api/warga/iuran/transparansi",
     *     security={},
     *     operationId="getTransparansiIuran",
     *     tags={"Warga - Iuran & Transparansi"},
     *     summary="Melihat transparansi pembayaran iuran warga (Publik)",
     *     description="Dapat diakses secara publik oleh Guest tanpa autentikasi, serta oleh Warga, Panitia, dan Admin.",
     *     @OA\Parameter(
     *         name="status",
     *         in="query",
     *         required=false,
     *         description="Filter status pembayaran",
     *         @OA\Schema(
     *             type="string",
     *             enum={"Semua", "Lunas", "Belum Lunas", "Menunggu Konfirmasi"},
     *             example="Semua"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="id_periode",
     *         in="query",
     *         required=false,
     *         description="Filter berdasarkan ID Periode",
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *     @OA\Parameter(
     *         name="search",
     *         in="query",
     *         required=false,
     *         description="Pencarian berdasarkan nama kepala keluarga",
     *         @OA\Schema(type="string", example="Budi")
     *     ),
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         required=false,
     *         description="Jumlah data per halaman (1-50)",
     *         @OA\Schema(type="integer", minimum=1, maximum=50, example=10)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Transparansi iuran berhasil diambil",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *     @OA\Response(response=422, description="Parameter tidak valid")
     * )
     */
    public function transparansi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => [
                'nullable', 
                Rule::in(['Semua', 'Lunas', 'Belum Lunas', 'Menunggu Konfirmasi']),
            ],
            'id_periode' => ['nullable', 'integer', 'exists:periode,id_periode'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $status = $validated['status'] ?? 'Semua';
        $idPeriode = $validated['id_periode'] ?? null;
        $search = $validated['search'] ?? null;
        $perPage = $validated['per_page'] ?? 10;

        $query = Iuran::with([
            'warga:id_warga,nama',
            'periode:id_periode,tahun,nama_kegiatan',
            'pembayaran' => function ($q) {
                $q->orderByDesc('tanggal_bayar')
                    ->orderByDesc('id_pembayaran');
            },
        ]);

        if ($idPeriode) {
            $query->where('id_periode', $idPeriode);
        }

        if ($status === 'Lunas') {
            $query->where('status', 'Sudah Bayar');
        } elseif ($status === 'Belum Lunas') {
            $query->where('status', 'Belum Bayar');
        }

        if ($search) {
            $query->whereHas('warga', function ($q) use ($search) {
                $q->where('nama', 'like', '%' . $search . '%');
            });
        }

        $data = $query
            ->orderByDesc('id_iuran')
            ->paginate($perPage);

        $data->getCollection()->transform(function ($iuran) {
            $pembayaranTerakhir = $iuran->pembayaran->first();
            $pembayaranDiterima = $iuran->pembayaran->firstWhere('status_verifikasi', 'Diterima');
            $pembayaranAcuan = ($iuran->status === 'Sudah Bayar' && $pembayaranDiterima)
                ? $pembayaranDiterima
                : $pembayaranTerakhir;

            if ($iuran->status === 'Sudah Bayar') {
                $statusTampilan = 'Lunas';
            } elseif (
                $pembayaranTerakhir &&
                $pembayaranTerakhir->status_verifikasi === 'Menunggu'
            ) {
                $statusTampilan = 'Menunggu Konfirmasi';
            } else {
                $statusTampilan = 'Belum Lunas';
            }

            return [
                'id_iuran' => $iuran->id_iuran,
                'id_periode' => $iuran->id_periode,
                'periode' => $iuran->periode ? [
                    'id_periode' => $iuran->periode->id_periode,
                    'tahun' => $iuran->periode->tahun,
                    'nama_kegiatan' => $iuran->periode->nama_kegiatan,
                ] : null,
                'nama_kepala_keluarga' => $iuran->warga?->nama,
                'nominal' => $iuran->nominal,
                'nominal_tagihan' => $pembayaranAcuan
                    ? ($pembayaranAcuan->nominal_tagihan > 0 ? $pembayaranAcuan->nominal_tagihan : $iuran->nominal)
                    : $iuran->nominal,
                'nominal_dibayar' => $pembayaranAcuan?->nominal,
                'kelebihan_bayar' => $pembayaranAcuan?->kelebihan_bayar ?? '0.00',
                'nominal_sumbangan' => ($pembayaranAcuan && $pembayaranAcuan->status_verifikasi === 'Diterima')
                    ? $pembayaranAcuan->nominal_sumbangan
                    : '0.00',
                'status' => $statusTampilan,
                'status_verifikasi' => $pembayaranAcuan?->status_verifikasi,
                'metode' => $pembayaranAcuan?->metode,
                'waktu_pembayaran' => $pembayaranAcuan?->tanggal_bayar,
            ];
        });

        // Filter status 'Menunggu Konfirmasi' jika diminta setelah status display dihitung
        if ($status === 'Menunggu Konfirmasi') {
            $filteredCollection = $data->getCollection()->filter(function ($item) {
                return $item['status'] === 'Menunggu Konfirmasi';
            })->values();
            $data->setCollection($filteredCollection);
        }

        return response()->json([
            'success' => true,
            'message' => 'Transparansi iuran berhasil diambil.',
            'data' => $data,
        ]);
    }

    /**
     * Mengambil daftar iuran untuk kebutuhan manajemen.
     *
     * @OA\Get(
     *     path="/api/manajemen/iuran",
     *     operationId="getDaftarIuranManajemen",
     *     tags={"Manajemen - Iuran & Tagihan"},
     *     summary="Melihat daftar iuran seluruh warga",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="status",
     *         in="query",
     *         required=false,
     *         description="Filter status iuran",
     *         @OA\Schema(
     *             type="string",
     *             enum={"Semua", "Menunggu", "Lunas", "Belum Lunas"},
     *             example="Semua"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="search",
     *         in="query",
     *         required=false,
     *         description="Pencarian berdasarkan nama kepala keluarga",
     *         @OA\Schema(type="string", example="Budi")
     *     ),
     *     @OA\Parameter(
     *         name="id_periode",
     *         in="query",
     *         required=false,
     *         description="Filter berdasarkan ID Periode (default: periode aktif)",
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *     @OA\Parameter(
     *         name="semua_periode",
     *         in="query",
     *         required=false,
     *         description="Tampilkan semua periode jika bernilai 1/true (diabaikan jika id_periode diisi)",
     *         @OA\Schema(type="boolean", example=false)
     *     ),
     *     @OA\Parameter(
     *         name="sort",
     *         in="query",
     *         required=false,
     *         description="Pengurutan daftar iuran",
     *         @OA\Schema(
     *             type="string",
     *             enum={"terbaru", "terlama", "nominal_tertinggi", "nominal_terendah", "jatuh_tempo_terdekat", "status_pembayaran"},
     *             example="terbaru"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         required=false,
     *         description="Jumlah data per halaman (1-50)",
     *         @OA\Schema(type="integer", minimum=1, maximum=50, example=10)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Data manajemen iuran berhasil diambil",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=422, description="Parameter tidak valid")
     * )
     */
    
public function daftarIuranManajemen(Request $request): JsonResponse
{
    $validated = $request->validate([
        'status' => [
            'nullable',
            Rule::in(['Semua', 'Menunggu', 'Lunas', 'Belum Lunas']),
        ],
        'id_periode' => ['nullable', 'integer', 'exists:periode,id_periode'],
        'semua_periode' => [
            'nullable',
            function (string $attribute, mixed $value, \Closure $fail): void {
                if (filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === null) {
                    $fail("Parameter {$attribute} harus bernilai boolean (true/false/1/0).");
                }
            },
        ],
        'sort' => [
            'nullable',
            Rule::in(self::SORT_OPTIONS),
        ],
        'search' => ['nullable', 'string', 'max:100'],
        'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
    ]);

    $status = $validated['status'] ?? 'Semua';
    $idPeriode = $validated['id_periode'] ?? null;
    $semuaPeriode = filter_var($validated['semua_periode'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $search = $validated['search'] ?? null;
    $perPage = $validated['per_page'] ?? 10;

    $query = Iuran::with([
        'warga',
        'periode:id_periode,tahun,nama_kegiatan,status',
        'tagihan:id_tagihan,nama_tagihan',
        'pembayaran' => function ($query) {
            $query->orderByDesc('tanggal_bayar')
                  ->orderByDesc('id_pembayaran');
        },
    ]);

    // Filter periode: eksplisit id_periode, semua_periode, atau default periode aktif.
    if ($idPeriode !== null) {
        $query->where('id_periode', $idPeriode);
    } elseif (!$semuaPeriode) {
        $periodeAktif = Periode::aktif();

        if ($periodeAktif) {
            $query->where('id_periode', $periodeAktif->id_periode);
        } else {
            $query->whereRaw('1 = 0');
        }
    }

    // Filter berdasarkan status sebelum pagination.
    if ($status === 'Menunggu') {
        $query->whereHas('pembayaran', function ($query) {
            $query->where('status_verifikasi', 'Menunggu');
        });
    } elseif ($status === 'Lunas') {
        $query->where('status', 'Sudah Bayar');
    } elseif ($status === 'Belum Lunas') {
        $query->where('status', 'Belum Bayar')
              ->whereDoesntHave('pembayaran', function ($query) {
                  $query->where('status_verifikasi', 'Menunggu');
              });
    }

    // Pencarian berdasarkan nama kepala keluarga.
    if (!empty($search)) {
        $query->whereHas('warga', function ($query) use ($search) {
            $query->where(
                'nama',
                'like',
                '%' . $search . '%'
            );
        });
    }

    // Pertahankan urutan default lama jika parameter sort tidak dikirim.
    if (!empty($validated['sort'])) {
        $this->applyIuranSorting($query, $validated['sort'], 'terbaru');
    } else {
        $query->orderByDesc('iuran.id_iuran');
    }

    // Pagination dilakukan setelah seluruh filter diterapkan.
    $data = $query->paginate($perPage);

    // Rapikan format data untuk frontend (pertahankan seluruh field lama).
    $data->through(function ($iuran) {
        $pembayaran = $iuran->pembayaran->first();

        if ($iuran->status === 'Sudah Bayar') {
            $statusTampilan = 'Lunas';
        } elseif (
            $pembayaran &&
            $pembayaran->status_verifikasi === 'Menunggu'
        ) {
            $statusTampilan = 'Menunggu Konfirmasi';
        } else {
            $statusTampilan = 'Belum Lunas';
        }

        return [
            'id_iuran' => $iuran->id_iuran,
            'id_periode' => $iuran->id_periode,
            'periode' => $iuran->periode ? [
                'id_periode' => $iuran->periode->id_periode,
                'tahun' => $iuran->periode->tahun,
                'nama_kegiatan' => $iuran->periode->nama_kegiatan,
                'status' => $iuran->periode->status,
            ] : null,
            'nama_iuran' => $iuran->nama_iuran,
            'jatuh_tempo' => $iuran->jatuh_tempo,
            'id_pembayaran' => $pembayaran?->id_pembayaran,
            'nama_kepala_keluarga' => $iuran->warga?->nama,
            'nominal' => $iuran->nominal,
            'nominal_tagihan' => $pembayaran ? ($pembayaran->nominal_tagihan > 0 ? $pembayaran->nominal_tagihan : $iuran->nominal) : $iuran->nominal,
            'nominal_dibayar' => $pembayaran?->nominal,
            'kelebihan_bayar' => $pembayaran?->kelebihan_bayar ?? '0.00',
            'nominal_sumbangan' => ($pembayaran && $pembayaran->status_verifikasi === 'Diterima')
                ? $pembayaran->nominal_sumbangan
                : '0.00',
            'tanggal_bayar' => $pembayaran?->tanggal_bayar,
            'bukti_bayar_url' => $pembayaran?->bukti_bayar_url,
            'status' => $statusTampilan,
            'status_verifikasi' =>
                $pembayaran?->status_verifikasi,
        ];
    });

    return response()->json([
        'success' => true,
        'message' => 'Data manajemen iuran berhasil diambil.',
        'data' => $data,
        ]);
    }


       /**
     * Verifikasi pembayaran oleh Admin atau Panitia.
     *
     * @OA\Patch(
     *     path="/api/manajemen/pembayaran/{id_pembayaran}/verifikasi",
     *     operationId="verifikasiPembayaranIuran",
     *     tags={"Manajemen - Iuran & Tagihan"},
     *     summary="Menerima atau menolak pembayaran iuran",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id_pembayaran",
     *         in="path",
     *         required=true,
     *         description="ID pembayaran yang akan diverifikasi",
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"keputusan"},
     *             @OA\Property(
     *                 property="keputusan",
     *                 type="string",
     *                 enum={"Diterima", "Ditolak"},
     *                 example="Diterima"
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Pembayaran berhasil diverifikasi",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=404, description="Data pembayaran atau iuran tidak ditemukan"),
     *     @OA\Response(response=422, description="Keputusan tidak valid atau pembayaran sudah diverifikasi")
     * )
     */
    
    /**
     * Mengambil daftar iuran aktif milik warga untuk dropdown konfirmasi pembayaran.
     *
     * @OA\Get(
     *     path="/api/warga/iuran/aktif",
     *     operationId="getIuranAktifWarga",
     *     tags={"Warga - Iuran & Transparansi"},
     *     summary="Daftar iuran aktif untuk dropdown konfirmasi pembayaran",
     *     description="Mengembalikan iuran yang is_aktif=true dan status=Belum Bayar milik warga yang login, diurutkan berdasarkan jatuh_tempo.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Daftar iuran aktif berhasil diambil",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(
     *                     type="object",
     *                     @OA\Property(property="id_iuran", type="integer", example=1),
     *                     @OA\Property(property="nama_iuran", type="string", example="Iuran RT Agustus 2025"),
     *                     @OA\Property(property="nominal", type="number", example=50000),
     *                     @OA\Property(property="jatuh_tempo", type="string", format="date", example="2025-08-31"),
     *                     @OA\Property(property="nama_kepala_keluarga", type="string", example="Budi Santoso")
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akun tidak terhubung dengan warga")
     * )
     */
    public function iuranAktifWarga(Request $request): JsonResponse
    {
        $akun    = $request->user();
        $idWarga = $akun->id_warga;

        if (!$idWarga) {
            return response()->json([
                'success' => false,
                'message' => 'Akun tidak terhubung dengan data warga.',
            ], 403);
        }

        $periodeAktif = Periode::aktif();

        if (!$periodeAktif) {
            return response()->json([
                'success' => true,
                'message' => 'Belum ada periode kegiatan aktif.',
                'data'    => [],
            ]);
        }

        $iuranList = Iuran::with(['warga:id_warga,nama', 'tagihan', 'periode'])
            ->where('id_warga', $idWarga)
            ->where('id_periode', $periodeAktif->id_periode)
            ->where('is_aktif', true)
            ->where('status', 'Belum Bayar')
            ->orderBy('jatuh_tempo')
            ->get();

        $data = $iuranList->map(function ($iuran) {
            return [
                'id_iuran'             => $iuran->id_iuran,
                'nama_iuran'           => $iuran->nama_iuran,
                'nominal'              => $iuran->nominal,
                'jatuh_tempo'          => $iuran->jatuh_tempo,
                'nama_kepala_keluarga' => $iuran->warga?->nama,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Daftar iuran aktif berhasil diambil.',
            'data'    => $data,
        ]);
    }

    public function verifikasiPembayaran(
        Request $request,
        int $id_pembayaran
    ): JsonResponse {
        $validated = $request->validate([
            'keputusan' => [
                'required',
                Rule::in(['Diterima', 'Ditolak']),
            ],
            'nominal_aktual' => ['nullable', 'numeric', 'min:1'],
        ]);

        $keputusan = $validated['keputusan'];
        $hasNominalKoreksi = array_key_exists('nominal_aktual', $validated) && $validated['nominal_aktual'] !== null;
        $nominalKoreksiInput = $hasNominalKoreksi ? round((float) $validated['nominal_aktual'], 2) : null;
        $akun = $request->user();

        if (!$akun) {
            return response()->json([
                'success' => false,
                'message' => 'Akun belum terautentikasi. Silakan login kembali.',
            ], 401);
        }

        $idAkun = $akun->id_akun;

        $txResult = DB::transaction(function () use (
            $id_pembayaran,
            $keputusan,
            $hasNominalKoreksi,
            $nominalKoreksiInput,
            $idAkun
        ) {
            // Ambil pembayaran dan kunci selama proses verifikasi.
            $pembayaran = Pembayaran::with('iuran')
                ->where('id_pembayaran', $id_pembayaran)
                ->lockForUpdate()
                ->first();

            if (!$pembayaran) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data pembayaran tidak ditemukan.',
                ], 404);
            }

            // Pembayaran hanya boleh diverifikasi satu kali.
            if ($pembayaran->status_verifikasi !== 'Menunggu') {
                return response()->json([
                    'success' => false,
                    'message' => 'Pembayaran ini sudah diverifikasi sebelumnya.',
                    'data' => [
                        'status_verifikasi' => $pembayaran->status_verifikasi,
                    ],
                ], 422);
            }

            $iuran = Iuran::where(
                'id_iuran',
                $pembayaran->id_iuran
            )->lockForUpdate()->first();

            if (!$iuran) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data iuran tidak ditemukan.',
                ], 404);
            }

            $nominalTagihan = round(
                (float) ($pembayaran->nominal_tagihan > 0 ? $pembayaran->nominal_tagihan : $iuran->nominal),
                2
            );
            $nominalSebelumnya = round((float) $pembayaran->nominal, 2);
            $nominalAktual = $hasNominalKoreksi ? $nominalKoreksiInput : $nominalSebelumnya;

            if ($keputusan === 'Diterima' && $nominalAktual < $nominalTagihan) {
                return response()->json([
                    'success' => false,
                    'message' => 'Nominal aktual pembayaran tidak boleh kurang dari tagihan iuran (Rp ' .
                        number_format($nominalTagihan, 0, ',', '.') . ').',
                ], 422);
            }

            $kelebihanBayar = round(max(0, $nominalAktual - $nominalTagihan), 2);
            // Sumbangan otomatis tercatat sebesar kelebihan bayar jika Diterima; 0 jika Ditolak.
            $nominalSumbangan = $keputusan === 'Diterima' ? $kelebihanBayar : 0.0;

            // Perbarui status pembayaran.
            $pembayaran->update([
                'nominal' => $nominalAktual,
                'nominal_tagihan' => $nominalTagihan,
                'kelebihan_bayar' => $kelebihanBayar,
                'nominal_sumbangan' => $nominalSumbangan,
                'status_verifikasi' => $keputusan,
                'diverifikasi_oleh' => $idAkun,
                'tanggal_verifikasi' => now(),
            ]);

            // Perbarui status iuran.
            if ($keputusan === 'Diterima') {
                $iuran->update([
                    'status' => 'Sudah Bayar',
                ]);

                $judul = 'Pembayaran Iuran Diterima';
                $pesan = 'Pembayaran iuran sebesar Rp ' .
                    number_format($pembayaran->nominal, 0, ',', '.') .
                    ($nominalSumbangan > 0
                        ? ' (termasuk sumbangan sukarela Rp ' . number_format($nominalSumbangan, 0, ',', '.') . ')'
                        : '') .
                    ' telah diterima dan dikonfirmasi oleh panitia.';
            } else {
                $iuran->update([
                    'status' => 'Belum Bayar',
                ]);

                $judul = 'Pembayaran Iuran Ditolak';
                $pesan = 'Pembayaran iuran sebesar Rp ' .
                    number_format($pembayaran->nominal, 0, ',', '.') .
                    ' ditolak. Silakan periksa kembali bukti pembayaran dan ajukan ulang.';
            }

            // Kirim notifikasi kepada warga.
            Notifikasi::create([
                'id_warga' => $iuran->id_warga,
                'judul' => $judul,
                'pesan' => $pesan,
                'tipe' => 'Iuran',
                'status_baca' => false,
            ]);

            return [
                'pembayaran' => $pembayaran,
                'iuran' => $iuran,
            ];
        });

        if ($txResult instanceof JsonResponse) {
            return $txResult;
        }

        $pembayaran = $txResult['pembayaran'];
        $iuran = $txResult['iuran'];

        // Kirim WhatsApp konfirmasi hanya setelah transaksi DB berhasil commit dan keputusan Diterima.
        $whatsappStatus = null;
        if ($keputusan === 'Diterima') {
            try {
                $dispatch = $this->paymentConfirmationWhatsApp->sendForApprovedPayment($pembayaran);
                $whatsappStatus = [
                    'state' => $dispatch['action'],
                    'reason' => $dispatch['reason'] ?? null,
                ];
            } catch (Throwable $exception) {
                $whatsappStatus = [
                    'state' => 'failed',
                    'reason' => 'unexpected_exception',
                ];
                Log::error('Unexpected error while triggering payment confirmation WhatsApp.', [
                    'id_pembayaran' => $pembayaran->id_pembayaran,
                    'exception' => $exception::class,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => $keputusan === 'Diterima'
                ? 'Pembayaran berhasil diterima.'
                : 'Pembayaran berhasil ditolak.',
            'data' => [
                'id_pembayaran' => $pembayaran->id_pembayaran,
                'id_iuran' => $iuran->id_iuran,
                'nominal' => $pembayaran->nominal,
                'nominal_tagihan' => $pembayaran->nominal_tagihan,
                'kelebihan_bayar' => $pembayaran->kelebihan_bayar,
                'nominal_sumbangan' => $pembayaran->nominal_sumbangan,
                'status_verifikasi' => $pembayaran->status_verifikasi,
                'status_iuran' => $iuran->status,
                'diverifikasi_oleh' => $idAkun,
                'tanggal_verifikasi' => $pembayaran->tanggal_verifikasi,
            ],
            'whatsapp_status' => $whatsappStatus,
        ]);
    }

    /**
     * Mengambil histori gabungan tagihan iuran dan pembayaran milik warga lintas seluruh periode.
     *
     * @OA\Get(
     *     path="/api/warga/iuran/histori",
     *     operationId="getHistoriIuranWarga",
     *     tags={"Warga - Iuran & Transparansi"},
     *     summary="Histori gabungan iuran dan pembayaran warga lintas periode",
     *     description="Menampilkan seluruh tagihan iuran milik warga dari semua periode (aktif maupun selesai), termasuk tagihan nonaktif, pembayaran diterima, dan pembayaran ditolak.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id_periode",
     *         in="query",
     *         required=false,
     *         description="Filter berdasarkan ID Periode",
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *     @OA\Parameter(
     *         name="tahun",
     *         in="query",
     *         required=false,
     *         description="Filter berdasarkan tahun periode",
     *         @OA\Schema(type="integer", example=2025)
     *     ),
     *     @OA\Parameter(
     *         name="status",
     *         in="query",
     *         required=false,
     *         description="Filter status histori iuran",
     *         @OA\Schema(
     *             type="string",
     *             enum={"Semua", "Lunas", "Menunggu Konfirmasi", "Ditolak", "Belum Bayar", "Dinonaktifkan"},
     *             example="Semua"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="sort",
     *         in="query",
     *         required=false,
     *         description="Pengurutan histori iuran",
     *         @OA\Schema(
     *             type="string",
     *             enum={"terbaru", "terlama", "nominal_tertinggi", "nominal_terendah", "jatuh_tempo_terdekat", "status_pembayaran"},
     *             example="terbaru"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         required=false,
     *         description="Jumlah data per halaman (1-50)",
     *         @OA\Schema(type="integer", minimum=1, maximum=50, example=15)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Histori iuran dan pembayaran berhasil diambil",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akun tidak terhubung dengan warga"),
     *     @OA\Response(response=422, description="Parameter tidak valid")
     * )
     */
    public function historiWarga(Request $request): JsonResponse
    {
        $idWarga = $request->user()->id_warga;

        if (!$idWarga) {
            return response()->json([
                'success' => false,
                'message' => 'Akun tidak terhubung dengan data warga.',
            ], 403);
        }

        $validated = $request->validate([
            'id_periode' => ['nullable', 'integer', 'exists:periode,id_periode'],
            'tahun' => ['nullable', 'integer', 'between:1900,2200'],
            'status' => [
                'nullable',
                Rule::in(['Semua', 'Lunas', 'Menunggu Konfirmasi', 'Ditolak', 'Belum Bayar', 'Dinonaktifkan']),
            ],
            'sort' => ['nullable', Rule::in(self::SORT_OPTIONS)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $perPage = $validated['per_page'] ?? 15;

        $query = Iuran::with([
            'periode:id_periode,tahun,nama_kegiatan,status',
            'tagihan:id_tagihan,nama_tagihan',
            'pembayaran' => function ($q) {
                $q->with('verifikator:id_akun,username')
                    ->orderByDesc('tanggal_bayar')
                    ->orderByDesc('id_pembayaran');
            },
        ])->where('id_warga', $idWarga);

        if (!empty($validated['id_periode'])) {
            $query->where('id_periode', $validated['id_periode']);
        }

        if (!empty($validated['tahun'])) {
            $tahun = $validated['tahun'];
            $query->whereHas('periode', function ($q) use ($tahun) {
                $q->where('tahun', $tahun);
            });
        }

        $this->applyHistoriStatusFilter($query, $validated['status'] ?? 'Semua');
        $this->applyIuranSorting($query, $validated['sort'] ?? null, 'terbaru');

        $data = $query->paginate($perPage);
        $data->through(fn (Iuran $iuran) => $this->formatHistoriItem($iuran, false));

        return response()->json([
            'success' => true,
            'message' => 'Histori iuran dan pembayaran berhasil diambil.',
            'data' => $data,
        ]);
    }

    /**
     * Mengambil histori gabungan tagihan iuran dan pembayaran seluruh warga untuk Admin/Panitia.
     *
     * @OA\Get(
     *     path="/api/manajemen/iuran/histori",
     *     operationId="getHistoriIuranManajemen",
     *     tags={"Manajemen - Iuran & Tagihan"},
     *     summary="Histori gabungan iuran dan pembayaran seluruh warga lintas periode",
     *     description="Menampilkan seluruh tagihan iuran dan riwayat pembayaran seluruh warga dari semua periode (aktif maupun selesai), termasuk tagihan nonaktif, pembayaran diterima, dan pembayaran ditolak.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id_periode",
     *         in="query",
     *         required=false,
     *         description="Filter berdasarkan ID Periode",
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *     @OA\Parameter(
     *         name="tahun",
     *         in="query",
     *         required=false,
     *         description="Filter berdasarkan tahun periode",
     *         @OA\Schema(type="integer", example=2025)
     *     ),
     *     @OA\Parameter(
     *         name="id_warga",
     *         in="query",
     *         required=false,
     *         description="Filter berdasarkan ID Warga",
     *         @OA\Schema(type="integer", example=5)
     *     ),
     *     @OA\Parameter(
     *         name="status",
     *         in="query",
     *         required=false,
     *         description="Filter status histori iuran",
     *         @OA\Schema(
     *             type="string",
     *             enum={"Semua", "Lunas", "Menunggu Konfirmasi", "Ditolak", "Belum Bayar", "Dinonaktifkan"},
     *             example="Semua"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="search",
     *         in="query",
     *         required=false,
     *         description="Pencarian nama kepala keluarga atau nama tagihan",
     *         @OA\Schema(type="string", example="Budi")
     *     ),
     *     @OA\Parameter(
     *         name="sort",
     *         in="query",
     *         required=false,
     *         description="Pengurutan histori iuran",
     *         @OA\Schema(
     *             type="string",
     *             enum={"terbaru", "terlama", "nominal_tertinggi", "nominal_terendah", "jatuh_tempo_terdekat", "status_pembayaran"},
     *             example="terbaru"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         required=false,
     *         description="Jumlah data per halaman (1-50)",
     *         @OA\Schema(type="integer", minimum=1, maximum=50, example=15)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Histori manajemen iuran berhasil diambil",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Tidak memiliki hak akses"),
     *     @OA\Response(response=422, description="Parameter tidak valid")
     * )
     */
    public function historiManajemen(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_periode' => ['nullable', 'integer', 'exists:periode,id_periode'],
            'tahun' => ['nullable', 'integer', 'between:1900,2200'],
            'id_warga' => ['nullable', 'integer', 'exists:warga,id_warga'],
            'status' => [
                'nullable',
                Rule::in(['Semua', 'Lunas', 'Menunggu Konfirmasi', 'Ditolak', 'Belum Bayar', 'Dinonaktifkan']),
            ],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(self::SORT_OPTIONS)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $perPage = $validated['per_page'] ?? 15;

        $query = Iuran::with([
            'warga:id_warga,nama',
            'periode:id_periode,tahun,nama_kegiatan,status',
            'tagihan:id_tagihan,nama_tagihan',
            'pembayaran' => function ($q) {
                $q->with('verifikator:id_akun,username')
                    ->orderByDesc('tanggal_bayar')
                    ->orderByDesc('id_pembayaran');
            },
        ]);

        if (!empty($validated['id_periode'])) {
            $query->where('id_periode', $validated['id_periode']);
        }

        if (!empty($validated['tahun'])) {
            $tahun = $validated['tahun'];
            $query->whereHas('periode', function ($q) use ($tahun) {
                $q->where('tahun', $tahun);
            });
        }

        if (!empty($validated['id_warga'])) {
            $query->where('id_warga', $validated['id_warga']);
        }

        if (!empty($validated['search'])) {
            $search = trim($validated['search']);
            $query->where(function ($q) use ($search) {
                $q->whereHas('warga', function ($warga) use ($search) {
                    $warga->where('nama', 'like', '%' . $search . '%');
                })->orWhere('nama_iuran', 'like', '%' . $search . '%')
                    ->orWhereHas('tagihan', function ($tagihan) use ($search) {
                        $tagihan->where('nama_tagihan', 'like', '%' . $search . '%');
                    });
            });
        }

        $this->applyHistoriStatusFilter($query, $validated['status'] ?? 'Semua');
        $this->applyIuranSorting($query, $validated['sort'] ?? null, 'terbaru');

        $data = $query->paginate($perPage);
        $data->through(fn (Iuran $iuran) => $this->formatHistoriItem($iuran, true));

        return response()->json([
            'success' => true,
            'message' => 'Histori manajemen iuran dan pembayaran berhasil diambil.',
            'data' => $data,
        ]);
    }

    /**
     * Menerapkan pengurutan iuran berdasarkan whitelist parameter sort.
     */
    private function applyIuranSorting($query, ?string $sort, string $default): void
    {
        $selected = $sort ?: $default;

        switch ($selected) {
            case 'terlama':
                $query->orderBy('iuran.created_at')
                    ->orderBy('iuran.id_iuran');
                break;

            case 'nominal_tertinggi':
                $query->orderByDesc('iuran.nominal')
                    ->orderByDesc('iuran.id_iuran');
                break;

            case 'nominal_terendah':
                $query->orderBy('iuran.nominal')
                    ->orderByDesc('iuran.id_iuran');
                break;

            case 'jatuh_tempo_terdekat':
                $query->orderBy('iuran.jatuh_tempo')
                    ->orderByDesc('iuran.id_iuran');
                break;

            case 'status_pembayaran':
                $query->orderByRaw(
                    "CASE " .
                    "WHEN iuran.status = 'Sudah Bayar' THEN 3 " .
                    "WHEN EXISTS (SELECT 1 FROM pembayaran p WHERE p.id_iuran = iuran.id_iuran AND p.status_verifikasi = 'Menunggu') THEN 2 " .
                    "ELSE 1 END ASC"
                )
                    ->orderBy('iuran.jatuh_tempo')
                    ->orderByDesc('iuran.id_iuran');
                break;

            case 'terbaru':
            default:
                $query->orderByDesc('iuran.created_at')
                    ->orderByDesc('iuran.id_iuran');
                break;
        }
    }

    /**
     * Menerapkan filter status untuk endpoint histori iuran & pembayaran.
     */
    private function applyHistoriStatusFilter($query, string $status): void
    {
        if ($status === 'Lunas') {
            $query->where('status', 'Sudah Bayar');
        } elseif ($status === 'Dinonaktifkan') {
            $query->where('is_aktif', false)
                ->where('status', '!=', 'Sudah Bayar');
        } elseif ($status === 'Menunggu Konfirmasi') {
            $query->where('is_aktif', true)
                ->where('status', 'Belum Bayar')
                ->whereHas('pembayaran', function ($q) {
                    $q->where('status_verifikasi', 'Menunggu');
                });
        } elseif ($status === 'Ditolak') {
            $query->whereHas('pembayaran', function ($q) {
                $q->where('status_verifikasi', 'Ditolak');
            });
        } elseif ($status === 'Belum Bayar') {
            $query->where('is_aktif', true)
                ->where('status', 'Belum Bayar')
                ->whereDoesntHave('pembayaran', function ($q) {
                    $q->where('status_verifikasi', 'Menunggu');
                });
        }
    }

    /**
     * Memformat satu item histori iuran dan seluruh riwayat pembayarannya berdasarkan data aktual database.
     */
    private function formatHistoriItem(Iuran $iuran, bool $includeWarga): array
    {
        $pembayaranList = $iuran->pembayaran;
        $pembayaranTerakhir = $pembayaranList->first();
        $pembayaranDiterima = $pembayaranList->firstWhere('status_verifikasi', 'Diterima');
        $pembayaranAcuan = ($iuran->status === 'Sudah Bayar' && $pembayaranDiterima)
            ? $pembayaranDiterima
            : $pembayaranTerakhir;

        if ($iuran->status === 'Sudah Bayar') {
            $statusPembayaran = 'Lunas';
        } elseif (!$iuran->is_aktif) {
            $statusPembayaran = 'Dinonaktifkan';
        } elseif ($pembayaranTerakhir && $pembayaranTerakhir->status_verifikasi === 'Menunggu') {
            $statusPembayaran = 'Menunggu Konfirmasi';
        } elseif ($pembayaranTerakhir && $pembayaranTerakhir->status_verifikasi === 'Ditolak') {
            $statusPembayaran = 'Ditolak';
        } else {
            $statusPembayaran = 'Belum Bayar';
        }

        $jumlahDitolak = $pembayaranList->where('status_verifikasi', 'Ditolak')->count();

        $item = [
            'id_iuran' => $iuran->id_iuran,
            'id_tagihan' => $iuran->id_tagihan,
            'id_periode' => $iuran->id_periode,
            'periode' => $iuran->periode ? [
                'id_periode' => $iuran->periode->id_periode,
                'tahun' => $iuran->periode->tahun,
                'nama_kegiatan' => $iuran->periode->nama_kegiatan,
                'status' => $iuran->periode->status,
            ] : null,
            'nama_tagihan' => $iuran->nama_iuran,
            'nominal' => $iuran->nominal,
            'nominal_dibayar' => $pembayaranAcuan?->nominal,
            'kelebihan_bayar' => $pembayaranAcuan?->kelebihan_bayar ?? '0.00',
            'nominal_sumbangan' => ($pembayaranAcuan && $pembayaranAcuan->status_verifikasi === 'Diterima')
                ? $pembayaranAcuan->nominal_sumbangan
                : '0.00',
            'jatuh_tempo' => $iuran->jatuh_tempo,
            'is_aktif' => (bool) $iuran->is_aktif,
            'status_tagihan' => $iuran->status,
            'status_pembayaran' => $statusPembayaran,
            'status_verifikasi_terakhir' => $pembayaranAcuan?->status_verifikasi,
            'tanggal_bayar' => $pembayaranAcuan?->tanggal_bayar,
            'tanggal_verifikasi' => $pembayaranAcuan?->tanggal_verifikasi,
            'diverifikasi_oleh' => $pembayaranAcuan?->verifikator?->username,
            'ada_pembayaran_ditolak' => $jumlahDitolak > 0,
            'jumlah_pembayaran_ditolak' => $jumlahDitolak,
            'riwayat_pembayaran' => $pembayaranList->map(function (Pembayaran $pembayaran) use ($iuran) {
                return [
                    'id_pembayaran' => $pembayaran->id_pembayaran,
                    'tanggal_bayar' => $pembayaran->tanggal_bayar,
                    'nominal' => $pembayaran->nominal,
                    'nominal_tagihan' => $pembayaran->nominal_tagihan > 0 ? $pembayaran->nominal_tagihan : $iuran->nominal,
                    'kelebihan_bayar' => $pembayaran->kelebihan_bayar ?? '0.00',
                    'nominal_sumbangan' => $pembayaran->status_verifikasi === 'Ditolak'
                        ? '0.00'
                        : ($pembayaran->nominal_sumbangan ?? '0.00'),
                    'metode' => $pembayaran->metode,
                    'status_verifikasi' => $pembayaran->status_verifikasi,
                    'tanggal_verifikasi' => $pembayaran->tanggal_verifikasi,
                    'diverifikasi_oleh' => $pembayaran->verifikator?->username,
                    'bukti_bayar_url' => $pembayaran->bukti_bayar_url,
                ];
            })->values()->all(),
        ];

        if ($includeWarga) {
            return array_merge([
                'id_warga' => $iuran->id_warga,
                'nama_kepala_keluarga' => $iuran->warga?->nama,
            ], $item);
        }

        return $item;
    }


}


