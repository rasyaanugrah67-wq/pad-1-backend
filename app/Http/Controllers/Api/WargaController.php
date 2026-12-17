<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Akun;
use App\Models\Role;
use App\Models\Warga;
use App\Services\AccountCreatedWhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class WargaController extends Controller
{
    public function __construct(
        private readonly AccountCreatedWhatsAppService $accountCreatedWhatsApp
    ) {
    }
    /**
     * @OA\Get(
     *     path="/api/admin/warga",
     *     security={{"bearerAuth":{}}},
     *     tags={"Admin - Master Data & Pengaturan"},
     *     summary="Menampilkan daftar warga",
     *     @OA\Parameter(name="search", in="query", required=false, @OA\Schema(type="string")),
     *     @OA\Parameter(name="id_rt", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="status", in="query", required=false, @OA\Schema(type="string", enum={"Aktif", "Nonaktif"})),
     *     @OA\Response(response=200, description="Daftar warga berhasil ditampilkan"),
     *     @OA\Response(response=401, description="Belum login"),
     *     @OA\Response(response=403, description="Tidak memiliki akses")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $query = Warga::with('rt.rw');

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%")
                    ->orWhere('no_hp', 'like', "%{$search}%");
            });
        }

        if ($request->filled('id_rt')) {
            $query->where('id_rt', $request->id_rt);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        return response()->json([
            'success' => true,
            'message' => 'Daftar warga berhasil ditampilkan.',
            'data' => $query->orderBy('nama')->paginate($perPage),
        ]);
    }

    /**
     * @OA\Post(
     *     path="/api/admin/warga",
     *     security={{"bearerAuth":{}}},
     *     tags={"Admin - Master Data & Pengaturan"},
     *     summary="Menambahkan warga sekaligus membuat akun login",
         *     description="Admin menambahkan data warga. Sistem otomatis membuat akun dengan username unik dan password awal yang sama.",
         *     @OA\RequestBody(
         *         required=true,
         *         @OA\JsonContent(
         *             required={"id_rt", "nik", "nama", "jenis_kelamin"},
         *             @OA\Property(property="id_rt", type="integer", example=1),
         *             @OA\Property(property="nik", type="string", example="3276010101900001"),
         *             @OA\Property(property="nama", type="string", example="Budi Santoso"),
         *             @OA\Property(property="tempat_lahir", type="string", example="Yogyakarta"),
         *             @OA\Property(property="no_hp", type="string", example="081234567890"),
         *             @OA\Property(property="alamat", type="string", example="Jalan Melati"),
         *             @OA\Property(property="jenis_kelamin", type="string", enum={"L", "P"}, example="L"),
         *             @OA\Property(property="tanggal_lahir", type="string", format="date", example="1990-01-01"),
         *             @OA\Property(property="status", type="string", enum={"Aktif", "Nonaktif"}, example="Aktif")
         *         )
         *     ),
         *     @OA\Response(response=201, description="Data warga dan akun berhasil dibuat"),
         *     @OA\Response(response=422, description="Validasi gagal"),
         *     @OA\Response(response=500, description="Gagal membuat data warga atau akun")
         * )
         */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_rt' => ['required', 'integer', 'exists:rt,id_rt'],
            'nik' => ['required', 'string', 'digits:16', 'unique:warga,nik'],
            'nama' => ['required', 'string', 'max:150'],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'no_hp' => ['nullable', 'string', 'max:20'],
            'alamat' => ['nullable', 'string'],
            'jenis_kelamin' => ['required', Rule::in(['L', 'P'])],
            'tanggal_lahir' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(['Aktif', 'Nonaktif'])],
        ]);

        $statusWarga = $validated['status'] ?? 'Aktif';

        // Password awal yang digunakan untuk akun warga baru (disimpan dalam bentuk hash).
        $passwordAwal = AccountCreatedWhatsAppService::DEFAULT_INITIAL_PASSWORD;

        $result = DB::transaction(function () use ($validated, $statusWarga, $passwordAwal) {

            // 1. Membuat data warga.
            $warga = Warga::create(array_merge($validated, [
                'status' => $statusWarga,
            ]));

            // 2. Membuat username dari nama warga: gabungkan kata, hilangkan spasi & titik,
            //    pertahankan kapitalisasi asli.
            $usernameDasar = preg_replace('/[^A-Za-z0-9]/', '', (string) $warga->nama) ?? '';

            if ($usernameDasar === '') {
                $usernameDasar = 'Warga';
            }

            $username = $usernameDasar;
            $nomor = 2;

            // 3. Memastikan username tidak digunakan akun lain tanpa mengubah akun lama.
            while (Akun::where('username', $username)->exists()) {
                $username = $usernameDasar . $nomor;
                $nomor++;
            }

            // 4. Mengambil role Warga.
            $roleWarga = Role::where('nama_role', 'Warga')->firstOrFail();

            // 5. Membuat akun login warga secara otomatis.
            $akun = Akun::create([
                'id_warga' => $warga->id_warga,
                'id_role' => $roleWarga->id_role,
                'username' => $username,
                'password' => Hash::make($passwordAwal),
                'status' => $statusWarga,
            ]);

            // 6. Memuat relasi RT dan RW.
            $warga->load('rt.rw');

            return [
                'warga' => $warga,
                'akun' => $akun,
            ];
        });

        // Kirim informasi akun via WhatsApp hanya setelah transaksi DB berhasil.
        // Password teks biasa hanya digunakan sementara untuk pengiriman WhatsApp dan tidak disimpan di log.
        $whatsappStatus = [
            'state' => 'skipped',
            'reason' => 'empty_phone_number',
        ];

        if (!empty($result['warga']->no_hp)) {
            try {
                $dispatch = $this->accountCreatedWhatsApp->sendForNewAccount($result['akun'], $passwordAwal);
                $whatsappStatus = [
                    'state' => $dispatch['action'],
                    'reason' => $dispatch['reason'] ?? null,
                ];
            } catch (Throwable $exception) {
                $whatsappStatus = [
                    'state' => 'failed',
                    'reason' => 'unexpected_exception',
                ];
                Log::error('Unexpected error while dispatching WhatsApp account notification.', [
                    'id_warga' => $result['warga']->id_warga,
                    'exception' => $exception::class,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Data warga dan akun berhasil ditambahkan.',
            'data' => [
                'warga' => $result['warga'],
                'akun' => [
                    'id_akun' => $result['akun']->id_akun,
                    'username' => $result['akun']->username,
                    'role' => 'Warga',
                    'status' => $result['akun']->status,
                ],
            ],
            'whatsapp_status' => $whatsappStatus,
        ], 201);
    }

    /**
     * @OA\Get(
     *     path="/api/admin/warga/{warga}",
     *     security={{"bearerAuth":{}}},
         *     tags={"Admin - Master Data & Pengaturan"},
         *     summary="Menampilkan detail warga",
         *     @OA\Parameter(name="warga", in="path", required=true, @OA\Schema(type="integer")),
         *     @OA\Response(response=200, description="Detail warga berhasil ditampilkan"),
         *     @OA\Response(response=404, description="Warga tidak ditemukan")
         * )
         */
    public function show(Warga $warga): JsonResponse
    {
        $warga->load('rt.rw');

        return response()->json([
            'success' => true,
            'message' => 'Detail warga berhasil ditampilkan.',
            'data' => $warga,
        ]);
    }

    /**
     * @OA\Put(
     *     path="/api/admin/warga/{warga}",
         *     security={{"bearerAuth":{}}},
         *     tags={"Admin - Master Data & Pengaturan"},
         *     summary="Mengubah data warga",
         *     @OA\Parameter(name="warga", in="path", required=true, @OA\Schema(type="integer")),
         *     @OA\RequestBody(
         *         required=true,
         *         @OA\JsonContent(
         *             @OA\Property(property="id_rt", type="integer", example=1),
             *             @OA\Property(property="nik", type="string", example="3276010101900001"),
             *             @OA\Property(property="nama", type="string", example="Budi Santoso"),
             *             @OA\Property(property="tempat_lahir", type="string", example="Yogyakarta"),
             *             @OA\Property(property="no_hp", type="string", example="081234567890"),
             *             @OA\Property(property="alamat", type="string", example="Jalan Melati"),
             *             @OA\Property(property="jenis_kelamin", type="string", enum={"L", "P"}),
             *             @OA\Property(property="tanggal_lahir", type="string", format="date"),
             *             @OA\Property(property="status", type="string", enum={"Aktif", "Nonaktif"})
         *         )
         *     ),
         *     @OA\Response(response=200, description="Data warga berhasil diubah"),
         *     @OA\Response(response=422, description="Validasi gagal")
         * )
         */
    public function update(Request $request, Warga $warga): JsonResponse
    {
        $validated = $request->validate([
            'id_rt' => ['sometimes', 'required', 'integer', 'exists:rt,id_rt'],
            'nik' => [
                'sometimes',
                'required',
                'string',
                'digits:16',
                Rule::unique('warga', 'nik')->ignore($warga->id_warga, 'id_warga'),
            ],
            'nama' => ['sometimes', 'required', 'string', 'max:150'],
            'tempat_lahir' => ['sometimes', 'nullable', 'string', 'max:100'],
            'no_hp' => ['sometimes', 'nullable', 'string', 'max:20'],
            'alamat' => ['sometimes', 'nullable', 'string'],
            'jenis_kelamin' => ['sometimes', 'required', Rule::in(['L', 'P'])],
            'tanggal_lahir' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', 'required', Rule::in(['Aktif', 'Nonaktif'])],
        ]);

        $warga->update($validated);
        $warga->load('rt.rw');

        return response()->json([
            'success' => true,
            'message' => 'Data warga berhasil diperbarui.',
            'data' => $warga,
        ]);
    }

    /**
     * @OA\Delete(
     *     path="/api/admin/warga/{warga}",
         *     security={{"bearerAuth":{}}},
         *     tags={"Admin - Master Data & Pengaturan"},
         *     summary="Menonaktifkan warga",
         *     @OA\Parameter(name="warga", in="path", required=true, @OA\Schema(type="integer")),
         *     @OA\Response(response=200, description="Warga berhasil dinonaktifkan"),
         *     @OA\Response(response=404, description="Warga tidak ditemukan")
         * )
         */
    public function destroy(Warga $warga): JsonResponse
    {
        $warga->update([
            'status' => 'Nonaktif',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Warga berhasil dinonaktifkan.',
            'data' => $warga,
        ]);
    }
}
