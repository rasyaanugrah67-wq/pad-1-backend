<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BannerHutRi;
use App\Models\Periode;
use Carbon\CarbonImmutable;
use Cloudinary\Cloudinary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use OpenApi\Annotations as OA;
use Throwable;

class BannerHutRiController extends Controller
{
    /**
     * Menampilkan banner HUT RI yang sedang aktif untuk Beranda publik.
     *
     * @OA\Get(
     *     path="/api/banner-hut-ri/aktif",
     *     security={},
     *     operationId="getBannerHutRiAktif",
     *     tags={"Publik & Beranda"},
     *     summary="Melihat banner HUT RI yang sedang aktif (Publik)",
     *     description="Mengambil satu banner HUT RI yang berstatus Aktif untuk ditampilkan pada halaman Beranda. Dapat diakses publik tanpa login.",
     *     @OA\Response(
     *         response=200,
     *         description="Banner HUT RI aktif berhasil diambil",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Banner HUT RI aktif berhasil diambil."),
     *             @OA\Property(property="data", type="object", nullable=true)
     *         )
     *     )
     * )
     */
    public function active(): JsonResponse
    {
        $banner = BannerHutRi::aktif();

        return response()->json([
            'success' => true,
            'message' => $banner
                ? 'Banner HUT RI aktif berhasil diambil.'
                : 'Belum ada banner HUT RI yang aktif.',
            'data' => $banner,
        ]);
    }

    /**
     * Menampilkan daftar seluruh banner HUT RI.
     *
     * @OA\Get(
     *     path="/api/admin/banner-hut-ri",
     *     operationId="getDaftarBannerHutRi",
     *     tags={"Admin - Master Data & Pengaturan"},
     *     summary="Menampilkan daftar banner HUT RI",
     *     description="Mengambil seluruh data banner HUT RI, diurutkan dari tahun terbaru. Hanya dapat diakses oleh Admin.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="search",
     *         in="query",
     *         required=false,
     *         description="Cari berdasarkan judul, deskripsi, atau tahun",
     *         @OA\Schema(type="string", example="81")
     *     ),
     *     @OA\Parameter(
     *         name="status",
     *         in="query",
     *         required=false,
     *         description="Filter berdasarkan status banner",
     *         @OA\Schema(type="string", enum={"Aktif", "Nonaktif"})
     *     ),
     *     @OA\Parameter(
     *         name="id_periode",
     *         in="query",
     *         required=false,
     *         description="Filter berdasarkan ID periode",
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Daftar banner HUT RI berhasil diambil",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Daftar banner HUT RI berhasil diambil."),
     *             @OA\Property(property="data", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akses ditolak (Hanya Admin)")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['Aktif', 'Nonaktif'])],
            'id_periode' => ['nullable', 'integer', 'exists:periode,id_periode'],
        ]);

        $query = BannerHutRi::with([
            'periode:id_periode,tahun,nama_kegiatan,status',
            'logoHutRi:id_logo,tahun,nama_logo,gambar,status',
        ]);

        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (!empty($validated['id_periode'])) {
            $query->where('id_periode', $validated['id_periode']);
        }

        if (!empty($validated['search'])) {
            $search = trim($validated['search']);
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                    ->orWhere('deskripsi', 'like', "%{$search}%")
                    ->orWhere('tahun', 'like', "%{$search}%");
            });
        }

        $banners = $query
            ->orderByDesc('tahun')
            ->orderByDesc('id_banner')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar banner HUT RI berhasil diambil.',
            'data' => $banners,
        ]);
    }

    /**
     * Menambahkan banner HUT RI baru.
     *
     * @OA\Post(
     *     path="/api/admin/banner-hut-ri",
     *     operationId="storeBannerHutRi",
     *     tags={"Admin - Master Data & Pengaturan"},
     *     summary="Menambahkan banner HUT RI baru",
     *     description="Admin menambahkan banner HUT RI. Dapat mengunggah file gambar ke Cloudinary folder pad/banner-hut-ri dan/atau menautkan id_logo dari Logo HUT RI serta id_periode terkait.",
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 required={"judul", "tanggal_pelaksanaan"},
     *                 @OA\Property(property="id_periode", type="integer", nullable=true, example=1),
     *                 @OA\Property(property="id_logo", type="integer", nullable=true, example=1, description="Opsional: tautkan ke Logo HUT RI yang sudah ada"),
     *                 @OA\Property(property="tahun", type="integer", example=2026, description="Wajib jika id_periode tidak diisi; otomatis mengikuti tahun periode jika id_periode diisi"),
     *                 @OA\Property(property="judul", type="string", maxLength=150, example="Semarak HUT RI ke-81"),
     *                 @OA\Property(property="deskripsi", type="string", nullable=true, example="Nusantara Baru, Indonesia Maju"),
     *                 @OA\Property(property="tanggal_pelaksanaan", type="string", format="date", example="2026-08-17"),
     *                 @OA\Property(property="gambar", type="string", format="binary", description="Opsional: file gambar banner (JPEG, JPG, PNG, WebP), maks 5 MB"),
     *                 @OA\Property(property="status", type="string", enum={"Aktif", "Nonaktif"}, example="Nonaktif")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=201, description="Banner HUT RI berhasil ditambahkan"),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akses ditolak (Hanya Admin)"),
     *     @OA\Response(response=422, description="Validasi gagal"),
     *     @OA\Response(response=500, description="Gagal mengunggah gambar ke Cloudinary")
     * )
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_periode' => ['nullable', 'integer', 'exists:periode,id_periode'],
            'id_logo' => ['nullable', 'integer', 'exists:logo_hut_ri,id_logo'],
            'tahun' => ['required_without:id_periode', 'nullable', 'integer', 'min:1945', 'max:2100'],
            'judul' => ['required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'tanggal_pelaksanaan' => ['required', 'date'],
            'gambar' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'status' => ['sometimes', Rule::in(['Aktif', 'Nonaktif'])],
        ]);

        $resolvedYear = $this->resolveAndValidateTahunAndTanggal(
            $validated['id_periode'] ?? null,
            $validated['tahun'] ?? null,
            $validated['tanggal_pelaksanaan']
        );

        if ($resolvedYear instanceof JsonResponse) {
            return $resolvedYear;
        }

        $status = $validated['status'] ?? 'Nonaktif';
        $uploaded = null;

        if ($request->hasFile('gambar')) {
            try {
                $uploaded = $this->uploadToCloudinary($request->file('gambar'));
            } catch (Throwable $e) {
                $this->logCloudinaryError('Gagal mengunggah banner HUT RI ke Cloudinary.', $e, $request->file('gambar'));

                return response()->json([
                    'success' => false,
                    'message' => 'Gagal mengunggah gambar banner ke penyimpanan cloud. Silakan coba kembali.',
                ], 500);
            }
        }

        try {
            $banner = DB::transaction(function () use ($validated, $resolvedYear, $uploaded, $status) {
                if ($status === 'Aktif') {
                    BannerHutRi::where('status', 'Aktif')->update(['status' => 'Nonaktif']);
                }

                return BannerHutRi::create([
                    'id_periode' => $validated['id_periode'] ?? null,
                    'id_logo' => $validated['id_logo'] ?? null,
                    'tahun' => $resolvedYear,
                    'judul' => $validated['judul'],
                    'deskripsi' => $validated['deskripsi'] ?? null,
                    'tanggal_pelaksanaan' => CarbonImmutable::parse($validated['tanggal_pelaksanaan'])->toDateString(),
                    'gambar' => $uploaded['secure_url'] ?? null,
                    'status' => $status,
                ]);
            });
        } catch (Throwable $e) {
            if ($uploaded && !empty($uploaded['public_id'])) {
                $this->destroyCloudinaryByPublicId($uploaded['public_id']);
            }
            throw $e;
        }

        $banner->load(['periode:id_periode,tahun,nama_kegiatan,status', 'logoHutRi:id_logo,tahun,nama_logo,gambar,status']);

        return response()->json([
            'success' => true,
            'message' => 'Banner HUT RI berhasil ditambahkan.',
            'data' => $banner,
        ], 201);
    }

    /**
     * Menampilkan detail satu banner HUT RI.
     *
     * @OA\Get(
     *     path="/api/admin/banner-hut-ri/{id}",
     *     operationId="showBannerHutRi",
     *     tags={"Admin - Master Data & Pengaturan"},
     *     summary="Menampilkan detail banner HUT RI",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Response(response=200, description="Detail banner HUT RI berhasil diambil"),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akses ditolak (Hanya Admin)"),
     *     @OA\Response(response=404, description="Banner HUT RI tidak ditemukan")
     * )
     */
    public function show(int $id): JsonResponse
    {
        $banner = BannerHutRi::with([
            'periode:id_periode,tahun,nama_kegiatan,status',
            'logoHutRi:id_logo,tahun,nama_logo,gambar,status',
        ])->find($id);

        if (!$banner) {
            return response()->json([
                'success' => false,
                'message' => 'Banner HUT RI tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail banner HUT RI berhasil diambil.',
            'data' => $banner,
        ]);
    }

    /**
     * Mengubah konten dan/atau gambar banner HUT RI.
     *
     * @OA\Put(
     *     path="/api/admin/banner-hut-ri/{id}",
     *     operationId="updateBannerHutRi",
     *     tags={"Admin - Master Data & Pengaturan"},
     *     summary="Mengubah konten banner HUT RI (PUT)",
     *     description="Admin dapat mengubah judul, deskripsi, tanggal_pelaksanaan, tahun, id_periode, id_logo, status, maupun gambar banner.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\RequestBody(
     *         required=false,
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 @OA\Property(property="id_periode", type="integer", nullable=true),
     *                 @OA\Property(property="id_logo", type="integer", nullable=true),
     *                 @OA\Property(property="tahun", type="integer", example=2026),
     *                 @OA\Property(property="judul", type="string", maxLength=150, example="Semarak HUT RI ke-81"),
     *                 @OA\Property(property="deskripsi", type="string", nullable=true),
     *                 @OA\Property(property="tanggal_pelaksanaan", type="string", format="date", example="2026-08-17"),
     *                 @OA\Property(property="gambar", type="string", format="binary"),
     *                 @OA\Property(property="status", type="string", enum={"Aktif", "Nonaktif"})
     *             )
     *         )
     *     ),
     *     @OA\Response(response=200, description="Banner HUT RI berhasil diperbarui"),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akses ditolak (Hanya Admin)"),
     *     @OA\Response(response=404, description="Banner HUT RI tidak ditemukan"),
     *     @OA\Response(response=422, description="Validasi gagal"),
     *     @OA\Response(response=500, description="Gagal mengunggah gambar ke Cloudinary")
     * )
     *
     * @OA\Post(
     *     path="/api/admin/banner-hut-ri/{id}",
     *     operationId="updateBannerHutRiPost",
     *     tags={"Admin - Master Data & Pengaturan"},
     *     summary="Mengubah konten dan upload gambar banner HUT RI (POST multipart/form-data)",
     *     description="Alternatif POST multipart/form-data untuk memperbarui data dan mengunggah file gambar banner agar kompatibel dengan parsing file PHP.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\RequestBody(
     *         required=false,
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 @OA\Property(property="id_periode", type="integer", nullable=true),
     *                 @OA\Property(property="id_logo", type="integer", nullable=true),
     *                 @OA\Property(property="tahun", type="integer", example=2026),
     *                 @OA\Property(property="judul", type="string", maxLength=150),
     *                 @OA\Property(property="deskripsi", type="string", nullable=true),
     *                 @OA\Property(property="tanggal_pelaksanaan", type="string", format="date", example="2026-08-17"),
     *                 @OA\Property(property="gambar", type="string", format="binary"),
     *                 @OA\Property(property="status", type="string", enum={"Aktif", "Nonaktif"})
     *             )
     *         )
     *     ),
     *     @OA\Response(response=200, description="Banner HUT RI berhasil diperbarui"),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akses ditolak (Hanya Admin)"),
     *     @OA\Response(response=404, description="Banner HUT RI tidak ditemukan"),
     *     @OA\Response(response=422, description="Validasi gagal"),
     *     @OA\Response(response=500, description="Gagal mengunggah gambar ke Cloudinary")
     * )
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $banner = BannerHutRi::find($id);

        if (!$banner) {
            return response()->json([
                'success' => false,
                'message' => 'Banner HUT RI tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'id_periode' => ['sometimes', 'nullable', 'integer', 'exists:periode,id_periode'],
            'id_logo' => ['sometimes', 'nullable', 'integer', 'exists:logo_hut_ri,id_logo'],
            'tahun' => ['sometimes', 'required', 'integer', 'min:1945', 'max:2100'],
            'judul' => ['sometimes', 'required', 'string', 'max:150'],
            'deskripsi' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'tanggal_pelaksanaan' => ['sometimes', 'required', 'date'],
            'gambar' => ['sometimes', 'nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'status' => ['sometimes', 'required', Rule::in(['Aktif', 'Nonaktif'])],
        ]);

        $targetIdPeriode = array_key_exists('id_periode', $validated)
            ? $validated['id_periode']
            : $banner->id_periode;
        $targetTahun = array_key_exists('tahun', $validated)
            ? $validated['tahun']
            : (array_key_exists('id_periode', $validated) && $validated['id_periode'] !== null ? null : $banner->tahun);
        $targetTanggal = $validated['tanggal_pelaksanaan']
            ?? $banner->tanggal_pelaksanaan?->toDateString();

        $resolvedYear = $this->resolveAndValidateTahunAndTanggal(
            $targetIdPeriode,
            $targetTahun,
            $targetTanggal
        );

        if ($resolvedYear instanceof JsonResponse) {
            return $resolvedYear;
        }

        $validated['tahun'] = $resolvedYear;
        if (isset($validated['tanggal_pelaksanaan'])) {
            $validated['tanggal_pelaksanaan'] = CarbonImmutable::parse($validated['tanggal_pelaksanaan'])->toDateString();
        }

        $oldImageUrl = $banner->gambar;
        $uploaded = null;

        if ($request->hasFile('gambar')) {
            try {
                $uploaded = $this->uploadToCloudinary($request->file('gambar'));
                $validated['gambar'] = $uploaded['secure_url'];
            } catch (Throwable $e) {
                $this->logCloudinaryError('Gagal mengunggah pembaruan banner HUT RI ke Cloudinary.', $e, $request->file('gambar'));

                return response()->json([
                    'success' => false,
                    'message' => 'Gagal mengunggah gambar banner ke penyimpanan cloud. Silakan coba kembali.',
                ], 500);
            }
        } else {
            unset($validated['gambar']);
        }

        try {
            DB::transaction(function () use ($banner, $validated) {
                if (($validated['status'] ?? null) === 'Aktif') {
                    BannerHutRi::where('id_banner', '!=', $banner->id_banner)
                        ->where('status', 'Aktif')
                        ->update(['status' => 'Nonaktif']);
                }

                $banner->update($validated);
            });
        } catch (Throwable $e) {
            if ($uploaded && !empty($uploaded['public_id'])) {
                $this->destroyCloudinaryByPublicId($uploaded['public_id']);
            }
            throw $e;
        }

        if ($uploaded && $oldImageUrl && $oldImageUrl !== $uploaded['secure_url']) {
            $this->deleteCloudinaryImageByUrl($oldImageUrl);
        }

        $fresh = $banner->fresh(['periode:id_periode,tahun,nama_kegiatan,status', 'logoHutRi:id_logo,tahun,nama_logo,gambar,status']);

        return response()->json([
            'success' => true,
            'message' => 'Banner HUT RI berhasil diperbarui.',
            'data' => $fresh,
        ]);
    }

    /**
     * Mengaktifkan satu banner HUT RI dan otomatis menonaktifkan banner lainnya.
     *
     * @OA\Patch(
     *     path="/api/admin/banner-hut-ri/{id}/aktif",
     *     operationId="activateBannerHutRi",
     *     tags={"Admin - Master Data & Pengaturan"},
     *     summary="Mengaktifkan banner HUT RI",
     *     description="Mengubah status banner terpilih menjadi Aktif dan otomatis menonaktifkan banner aktif sebelumnya.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=2)),
     *     @OA\Response(response=200, description="Banner HUT RI berhasil diaktifkan"),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akses ditolak (Hanya Admin)"),
     *     @OA\Response(response=404, description="Banner HUT RI tidak ditemukan")
     * )
     */
    public function activate(int $id): JsonResponse
    {
        $banner = BannerHutRi::find($id);

        if (!$banner) {
            return response()->json([
                'success' => false,
                'message' => 'Banner HUT RI tidak ditemukan.',
            ], 404);
        }

        DB::transaction(function () use ($banner) {
            BannerHutRi::where('id_banner', '!=', $banner->id_banner)
                ->where('status', 'Aktif')
                ->update(['status' => 'Nonaktif']);

            $banner->status = 'Aktif';
            $banner->save();
        });

        $fresh = $banner->fresh(['periode:id_periode,tahun,nama_kegiatan,status', 'logoHutRi:id_logo,tahun,nama_logo,gambar,status']);

        return response()->json([
            'success' => true,
            'message' => 'Banner HUT RI berhasil diaktifkan.',
            'data' => $fresh,
        ]);
    }

    /**
     * Menghapus banner HUT RI (banner aktif tidak dapat dihapus langsung).
     *
     * @OA\Delete(
     *     path="/api/admin/banner-hut-ri/{id}",
     *     operationId="destroyBannerHutRi",
     *     tags={"Admin - Master Data & Pengaturan"},
     *     summary="Menghapus banner HUT RI",
     *     description="Menghapus banner HUT RI yang berstatus Nonaktif. Banner yang sedang Aktif tidak dapat dihapus sebelum banner lain diaktifkan.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Response(response=200, description="Banner HUT RI berhasil dihapus"),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Akses ditolak (Hanya Admin)"),
     *     @OA\Response(response=404, description="Banner HUT RI tidak ditemukan"),
     *     @OA\Response(response=422, description="Banner yang sedang aktif tidak dapat dihapus")
     * )
     */
    public function destroy(int $id): JsonResponse
    {
        $banner = BannerHutRi::find($id);

        if (!$banner) {
            return response()->json([
                'success' => false,
                'message' => 'Banner HUT RI tidak ditemukan.',
            ], 404);
        }

        if ($banner->status === 'Aktif') {
            return response()->json([
                'success' => false,
                'message' => 'Banner yang sedang aktif tidak dapat dihapus. Aktifkan banner lain terlebih dahulu.',
            ], 422);
        }

        $imageUrl = $banner->gambar;
        $banner->delete();

        if ($imageUrl) {
            $this->deleteCloudinaryImageByUrl($imageUrl);
        }

        return response()->json([
            'success' => true,
            'message' => 'Banner HUT RI berhasil dihapus.',
        ]);
    }

    private function resolveAndValidateTahunAndTanggal(?int $idPeriode, ?int $tahunInput, string $tanggalPelaksanaan): int|JsonResponse
    {
        $resolvedYear = $tahunInput;

        if ($idPeriode !== null) {
            $periode = Periode::find($idPeriode);
            if ($periode) {
                if ($resolvedYear !== null && (int) $resolvedYear !== (int) $periode->tahun) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Tahun banner harus sesuai dengan tahun periode yang dipilih.',
                        'errors' => [
                            'tahun' => ['Tahun banner harus sesuai dengan tahun periode (' . $periode->tahun . ').'],
                        ],
                    ], 422);
                }
                $resolvedYear = (int) $periode->tahun;
            }
        }

        $tanggalYear = (int) CarbonImmutable::parse($tanggalPelaksanaan)->year;

        if ((int) $resolvedYear !== $tanggalYear) {
            return response()->json([
                'success' => false,
                'message' => 'Tahun pada tanggal pelaksanaan harus sesuai dengan tahun banner.',
                'errors' => [
                    'tanggal_pelaksanaan' => ['Tahun pada tanggal pelaksanaan harus sama dengan tahun banner (' . $resolvedYear . ').'],
                ],
            ], 422);
        }

        return (int) $resolvedYear;
    }

    /**
     * @return array{secure_url: string, public_id: ?string}
     */
    protected function uploadToCloudinary(UploadedFile $file): array
    {
        $cloudinary = new Cloudinary();
        $upload = $cloudinary->uploadApi()->upload(
            $file->getRealPath(),
            [
                'folder' => 'pad/banner-hut-ri',
                'resource_type' => 'image',
            ]
        );

        return [
            'secure_url' => (string) ($upload['secure_url'] ?? $upload['url']),
            'public_id' => $upload['public_id'] ?? null,
        ];
    }

    protected function destroyCloudinaryByPublicId(string $publicId): void
    {
        try {
            $cloudinary = new Cloudinary();
            $cloudinary->uploadApi()->destroy($publicId, [
                'resource_type' => 'image',
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    protected function deleteCloudinaryImageByUrl(string $url): void
    {
        $publicId = $this->extractCloudinaryPublicId($url);
        if ($publicId) {
            $this->destroyCloudinaryByPublicId($publicId);
        }
    }

    public function extractCloudinaryPublicId(?string $url): ?string
    {
        if (!$url) {
            return null;
        }

        $parsed = parse_url($url);
        if (($parsed['host'] ?? '') !== 'res.cloudinary.com') {
            return null;
        }

        $path = $parsed['path'] ?? '';
        if (!preg_match('#/image/upload/(?:v\d+/)?(.+?)(?:\.[^./]+)?$#', $path, $matches)) {
            return null;
        }

        return $matches[1] ?? null;
    }

    private function logCloudinaryError(string $message, Throwable $e, ?UploadedFile $file): void
    {
        $safeMessage = preg_replace(
            '/(cloudinary:\/\/[^:]+:)[^@]+(@)/i',
            '$1[REDACTED]$2',
            $e->getMessage()
        );

        Log::error($message, [
            'exception_class' => $e::class,
            'exception_message' => $safeMessage,
            'file_name' => $file?->getClientOriginalName(),
            'file_mime' => $file?->getMimeType(),
            'file_size' => $file?->getSize(),
        ]);
    }
}
