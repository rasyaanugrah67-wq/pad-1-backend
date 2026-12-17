<?php

namespace App\OpenApi;

use OpenApi\Annotations as OA;

/**
 * Dokumentasi untuk operasi yang tidak memiliki anotasi pada controller.
 * File ini hanya berisi metadata OpenAPI dan tidak dipanggil oleh runtime API.
 *
 * @OA\Get(
 *     path="/api/warga/beranda",
 *     operationId="getWargaBerandaLegacy",
 *     tags={"Publik & Beranda"},
 *     security={},
 *     summary="Beranda publik (URL legacy)",
 *     @OA\Response(response=200, description="Beranda berhasil diambil", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope"))
 * )
 * @OA\Get(
 *     path="/api/warga/lomba",
 *     operationId="getWargaLombaLegacy",
 *     tags={"Publik & Beranda"},
 *     security={},
 *     summary="Daftar lomba publik (URL legacy)",
 *     @OA\Parameter(name="search", in="query", required=false, @OA\Schema(type="string", example="Futsal")),
 *     @OA\Response(response=200, description="Daftar lomba berhasil diambil", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope"))
 * )
 * @OA\Get(
 *     path="/api/warga/lomba/{id}",
 *     operationId="getWargaLombaDetailLegacy",
 *     tags={"Publik & Beranda"},
 *     security={},
 *     summary="Detail lomba publik (URL legacy)",
 *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
 *     @OA\Response(response=200, description="Detail lomba berhasil diambil", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=404, ref="#/components/responses/NotFound")
 * )
 * @OA\Get(
 *     path="/api/iuran/transparansi",
 *     operationId="getIuranTransparencyLegacy",
 *     tags={"Publik & Beranda"},
 *     security={},
 *     summary="Transparansi iuran (URL legacy)",
 *     @OA\Parameter(name="page", in="query", required=false, @OA\Schema(type="integer", minimum=1, example=1)),
 *     @OA\Parameter(name="per_page", in="query", required=false, @OA\Schema(type="integer", minimum=1, maximum=50, example=15)),
 *     @OA\Response(response=200, description="Transparansi iuran berhasil diambil", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope"))
 * )
 * @OA\Patch(
 *     path="/api/admin/warga/{warga}",
 *     operationId="updateAdminWargaPatch",
 *     tags={"Admin - Master Data & Pengaturan"},
 *     security={{"bearerAuth":{}}},
 *     summary="Memperbarui data warga (PATCH)",
 *     @OA\Parameter(name="warga", in="path", required=true, @OA\Schema(type="integer", example=1)),
 *     @OA\RequestBody(required=true, @OA\JsonContent(type="object", @OA\Property(property="nama", type="string", example="Budi Santoso"), @OA\Property(property="no_hp", type="string", nullable=true, example="081234567890"), @OA\Property(property="status", type="string", enum={"Aktif", "Nonaktif"}, example="Aktif"))),
 *     @OA\Response(response=200, description="Data warga berhasil diubah", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=422, ref="#/components/responses/ValidationError")
 * )
 * @OA\Get(
 *     path="/api/jadwal/manage",
 *     operationId="getManagedSchedules",
 *     tags={"Manajemen - Dashboard & Pertandingan"},
 *     security={{"bearerAuth":{}}},
 *     summary="Daftar jadwal lomba",
 *     @OA\Parameter(name="id_lomba", in="query", required=true, @OA\Schema(type="integer", example=1)),
 *     @OA\Response(response=200, description="Jadwal berhasil diambil", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=422, ref="#/components/responses/ValidationError")
 * )
 * @OA\Post(
 *     path="/api/jadwal/manage",
 *     operationId="createManagedSchedule",
 *     tags={"Manajemen - Dashboard & Pertandingan"},
 *     security={{"bearerAuth":{}}},
 *     summary="Membuat jadwal lomba",
 *     @OA\RequestBody(required=true, @OA\JsonContent(type="object", required={"id_lomba", "tanggal"}, @OA\Property(property="id_lomba", type="integer", example=1), @OA\Property(property="tanggal", type="string", format="date", example="2026-08-17"), @OA\Property(property="waktu_mulai", type="string", nullable=true, example="09:00"), @OA\Property(property="waktu_selesai", type="string", nullable=true, example="10:00"), @OA\Property(property="lokasi", type="string", nullable=true, example="Lapangan RW 01"))),
 *     @OA\Response(response=201, description="Jadwal berhasil dibuat", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=422, ref="#/components/responses/ValidationError")
 * )
 * @OA\Put(
 *     path="/api/jadwal/manage/{id_jadwal}",
 *     operationId="updateManagedSchedule",
 *     tags={"Manajemen - Dashboard & Pertandingan"},
 *     security={{"bearerAuth":{}}},
 *     summary="Memperbarui jadwal lomba",
 *     @OA\Parameter(name="id_jadwal", in="path", required=true, @OA\Schema(type="integer", example=1)),
 *     @OA\RequestBody(required=true, @OA\JsonContent(type="object", @OA\Property(property="tanggal", type="string", format="date", example="2026-08-17"), @OA\Property(property="waktu_mulai", type="string", nullable=true, example="09:00"), @OA\Property(property="waktu_selesai", type="string", nullable=true, example="10:00"), @OA\Property(property="lokasi", type="string", nullable=true, example="Lapangan RW 01"))),
 *     @OA\Response(response=200, description="Jadwal berhasil diperbarui", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
 *     @OA\Response(response=422, ref="#/components/responses/ValidationError")
 * )
 * @OA\Delete(
 *     path="/api/jadwal/manage/{id_jadwal}",
 *     operationId="deleteManagedSchedule",
 *     tags={"Manajemen - Dashboard & Pertandingan"},
 *     security={{"bearerAuth":{}}},
 *     summary="Menghapus jadwal lomba",
 *     @OA\Parameter(name="id_jadwal", in="path", required=true, @OA\Schema(type="integer", example=1)),
 *     @OA\Response(response=200, description="Jadwal berhasil dihapus", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=404, ref="#/components/responses/NotFound")
 * )
 * @OA\Get(
 *     path="/api/lomba/manage",
 *     operationId="getManagedLomba",
 *     tags={"Manajemen - Lomba & Pendaftaran"},
 *     security={{"bearerAuth":{}}},
 *     summary="Daftar lomba untuk manajemen",
 *     @OA\Parameter(name="search", in="query", required=false, @OA\Schema(type="string", example="Futsal")),
 *     @OA\Parameter(name="status", in="query", required=false, @OA\Schema(type="string", enum={"Dibuka", "Ditutup", "Diarsipkan"}, example="Dibuka")),
 *     @OA\Parameter(name="page", in="query", required=false, @OA\Schema(type="integer", minimum=1, example=1)),
 *     @OA\Parameter(name="per_page", in="query", required=false, @OA\Schema(type="integer", minimum=1, maximum=50, example=15)),
 *     @OA\Response(response=200, description="Daftar lomba berhasil diambil", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden")
 * )
 * @OA\Post(
 *     path="/api/lomba/manage",
 *     operationId="createManagedLomba",
 *     tags={"Manajemen - Lomba & Pendaftaran"},
 *     security={{"bearerAuth":{}}},
 *     summary="Membuat lomba",
 *     @OA\RequestBody(required=true, @OA\JsonContent(type="object", required={"id_kategori", "nama_lomba", "jenis_pendaftaran"}, @OA\Property(property="id_kategori", type="integer", example=1), @OA\Property(property="nama_lomba", type="string", example="Futsal Antar RT"), @OA\Property(property="jenis_pendaftaran", type="string", enum={"Individu", "Beregu"}, example="Beregu"), @OA\Property(property="kapasitas_peserta", type="integer", example=32), @OA\Property(property="batas_anggota_tim", type="integer", nullable=true, example=5), @OA\Property(property="status", type="string", enum={"Dibuka", "Ditutup"}, example="Dibuka"))),
 *     @OA\Response(response=201, description="Lomba berhasil dibuat", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=422, ref="#/components/responses/ValidationError")
 * )
 * @OA\Put(
 *     path="/api/lomba/manage/{id_lomba}",
 *     operationId="updateManagedLomba",
 *     tags={"Manajemen - Lomba & Pendaftaran"},
 *     security={{"bearerAuth":{}}},
 *     summary="Memperbarui lomba",
 *     @OA\Parameter(name="id_lomba", in="path", required=true, @OA\Schema(type="integer", example=1)),
 *     @OA\RequestBody(required=true, @OA\JsonContent(type="object", @OA\Property(property="nama_lomba", type="string", example="Futsal Antar RT"), @OA\Property(property="status", type="string", enum={"Dibuka", "Ditutup"}, example="Ditutup"), @OA\Property(property="kapasitas_peserta", type="integer", example=32))),
 *     @OA\Response(response=200, description="Lomba berhasil diperbarui", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
 *     @OA\Response(response=422, ref="#/components/responses/ValidationError")
 * )
 * @OA\Delete(
 *     path="/api/lomba/manage/{id_lomba}",
 *     operationId="deleteManagedLomba",
 *     tags={"Manajemen - Lomba & Pendaftaran"},
 *     security={{"bearerAuth":{}}},
 *     summary="Menghapus lomba",
 *     @OA\Parameter(name="id_lomba", in="path", required=true, @OA\Schema(type="integer", example=1)),
 *     @OA\Response(response=200, description="Lomba berhasil dihapus", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=409, description="Lomba masih memiliki data terkait", @OA\JsonContent(ref="#/components/schemas/ApiErrorEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=404, ref="#/components/responses/NotFound")
 * )
 * @OA\Patch(
 *     path="/api/manajemen/pembayaran/{id_pembayaran}/verifikasi",
 *     operationId="verifyPayment",
 *     tags={"Manajemen - Iuran & Tagihan"},
 *     security={{"bearerAuth":{}}},
 *     summary="Memverifikasi pembayaran",
 *     @OA\Parameter(name="id_pembayaran", in="path", required=true, @OA\Schema(type="integer", example=1)),
 *     @OA\RequestBody(required=true, @OA\JsonContent(type="object", required={"keputusan"}, @OA\Property(property="keputusan", type="string", enum={"Diterima", "Ditolak"}, example="Diterima"), @OA\Property(property="catatan", type="string", nullable=true, example="Bukti pembayaran sesuai."))),
 *     @OA\Response(response=200, description="Pembayaran berhasil diverifikasi", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
 *     @OA\Response(response=422, ref="#/components/responses/ValidationError")
 * )
 * @OA\Get(
 *     path="/api/pertandingan/manage",
 *     operationId="getManagedMatches",
 *     tags={"Manajemen - Dashboard & Pertandingan"},
 *     security={{"bearerAuth":{}}},
 *     summary="Daftar pertandingan",
 *     @OA\Parameter(name="id_lomba", in="query", required=true, @OA\Schema(type="integer", example=1)),
 *     @OA\Response(response=200, description="Pertandingan berhasil diambil", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=422, ref="#/components/responses/ValidationError")
 * )
 * @OA\Post(
 *     path="/api/pertandingan/manage",
 *     operationId="createManagedMatch",
 *     tags={"Manajemen - Dashboard & Pertandingan"},
 *     security={{"bearerAuth":{}}},
 *     summary="Membuat pertandingan",
 *     @OA\RequestBody(required=true, @OA\JsonContent(type="object", required={"id_lomba", "peserta_1", "peserta_2", "waktu_mulai"}, @OA\Property(property="id_lomba", type="integer", example=1), @OA\Property(property="id_jadwal", type="integer", nullable=true, example=1), @OA\Property(property="peserta_1", type="string", example="RT 01"), @OA\Property(property="peserta_2", type="string", example="RT 02"), @OA\Property(property="babak", type="string", nullable=true, example="Semifinal"), @OA\Property(property="waktu_mulai", type="string", format="date-time", example="2026-08-17 09:00:00"), @OA\Property(property="waktu_selesai", type="string", format="date-time", nullable=true, example="2026-08-17 10:00:00"), @OA\Property(property="status", type="string", enum={"Dijadwalkan", "Berlangsung", "Selesai"}, example="Dijadwalkan"))),
 *     @OA\Response(response=201, description="Pertandingan berhasil dibuat", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=422, ref="#/components/responses/ValidationError")
 * )
 * @OA\Put(
 *     path="/api/pertandingan/manage/{id_pertandingan}",
 *     operationId="updateManagedMatch",
 *     tags={"Manajemen - Dashboard & Pertandingan"},
 *     security={{"bearerAuth":{}}},
 *     summary="Memperbarui pertandingan",
 *     @OA\Parameter(name="id_pertandingan", in="path", required=true, @OA\Schema(type="integer", example=1)),
 *     @OA\RequestBody(required=true, @OA\JsonContent(type="object", @OA\Property(property="peserta_1", type="string", example="RT 01"), @OA\Property(property="peserta_2", type="string", example="RT 02"), @OA\Property(property="status", type="string", enum={"Dijadwalkan", "Berlangsung", "Selesai"}, example="Selesai"))),
 *     @OA\Response(response=200, description="Pertandingan berhasil diperbarui", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=404, ref="#/components/responses/NotFound"),
 *     @OA\Response(response=422, ref="#/components/responses/ValidationError")
 * )
 * @OA\Delete(
 *     path="/api/pertandingan/manage/{id_pertandingan}",
 *     operationId="deleteManagedMatch",
 *     tags={"Manajemen - Dashboard & Pertandingan"},
 *     security={{"bearerAuth":{}}},
 *     summary="Menghapus pertandingan",
 *     @OA\Parameter(name="id_pertandingan", in="path", required=true, @OA\Schema(type="integer", example=1)),
 *     @OA\Response(response=200, description="Pertandingan berhasil dihapus", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, ref="#/components/responses/Unauthenticated"),
 *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
 *     @OA\Response(response=404, ref="#/components/responses/NotFound")
 * )
 * @OA\Post(
 *     path="/api/internal/scheduler/run",
 *     operationId="runSchedulerWebhook",
 *     tags={"Manajemen - Dashboard & Pertandingan"},
 *     security={},
 *     summary="Menjalankan scheduler internal",
 *     description="Endpoint internal yang diproteksi oleh header X-Scheduler-Token dan throttle.",
 *     @OA\Parameter(name="X-Scheduler-Token", in="header", required=true, @OA\Schema(type="string", format="password", example="scheduler-token")),
 *     @OA\Response(response=200, description="Scheduler berhasil dijalankan", @OA\JsonContent(ref="#/components/schemas/ApiSuccessEnvelope")),
 *     @OA\Response(response=401, description="Token scheduler tidak valid", @OA\JsonContent(ref="#/components/schemas/ApiErrorEnvelope")),
 *     @OA\Response(response=429, description="Terlalu banyak request", @OA\JsonContent(ref="#/components/schemas/ApiErrorEnvelope"))
 * )
 */
class AdditionalEndpoints
{
}
