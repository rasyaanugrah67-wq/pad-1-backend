<?php

namespace App\OpenApi;

/**
 * @OA\OpenApi(
 *     security={{"bearerAuth":{}}}
 * )
 *
 * @OA\Info(
 *     version="1.0.0",
 *     title="PAD API",
 *     description="REST API Laravel untuk autentikasi, data warga, iuran, pembayaran, perlombaan, pendaftaran, pertandingan, dokumentasi, dan notifikasi WhatsApp pada sistem PAD tingkat RT/RW.",
 *     contact=@OA\Contact(name="Tim Backend PAD", url="https://github.com/rasyaanugrah67-wq/pad-1-backend")
 * )
 *
 * @OA\Server(
 *     url="https://pad-1-backend.wasmer.app",
 *     description="Production Server - Wasmer"
 * )
 *
 * @OA\Server(
 *     url="http://127.0.0.1:8000",
 *     description="Local Development Server"
 * )
 *
 * @OA\SecurityScheme(
 *     securityScheme="bearerAuth",
 *     type="http",
 *     scheme="bearer",
 *     bearerFormat="Sanctum / JWT",
 *     description="Masukkan token Sanctum dari hasil login."
 * )
 *
 * @OA\Tag(name="Auth & Akun", description="Autentikasi dan pengaturan akun")
 * @OA\Tag(name="Publik & Beranda", description="Endpoint publik dan data landing page")
 * @OA\Tag(name="Warga - Lomba & Pendaftaran", description="Lomba dan pendaftaran warga")
 * @OA\Tag(name="Warga - Iuran & Transparansi", description="Iuran warga dan transparansi pembayaran")
 * @OA\Tag(name="Warga - Notifikasi", description="Notifikasi milik warga")
 * @OA\Tag(name="Manajemen - Dashboard & Pertandingan", description="Dashboard, jadwal, dan pertandingan")
 * @OA\Tag(name="Manajemen - Lomba & Pendaftaran", description="Manajemen lomba dan pendaftaran")
 * @OA\Tag(name="Manajemen - Iuran & Tagihan", description="Manajemen iuran, pembayaran, dan tagihan")
 * @OA\Tag(name="Manajemen - Pesan", description="Manajemen pesan dan pengumuman")
 * @OA\Tag(name="Histori & Dokumentasi", description="Histori, pemenang, dan dokumentasi")
 * @OA\Tag(name="Admin - Master Data & Pengaturan", description="Master data dan pengaturan admin")
 *
 * @OA\Schema(
 *     schema="ApiSuccessEnvelope",
 *     type="object",
 *     required={"success", "message"},
 *     @OA\Property(property="success", type="boolean", example=true),
 *     @OA\Property(property="message", type="string", example="Data berhasil diproses."),
 *     @OA\Property(property="data", type="object", nullable=true, additionalProperties=true)
 * )
 *
 * @OA\Schema(
 *     schema="ApiErrorEnvelope",
 *     type="object",
 *     required={"success", "message"},
 *     @OA\Property(property="success", type="boolean", example=false),
 *     @OA\Property(property="message", type="string", example="Validasi gagal."),
 *     @OA\Property(property="errors", type="object", nullable=true, additionalProperties=true)
 * )
 *
 * @OA\Schema(
 *     schema="PaginationMeta",
 *     type="object",
 *     @OA\Property(property="current_page", type="integer", example=1),
 *     @OA\Property(property="last_page", type="integer", example=3),
 *     @OA\Property(property="per_page", type="integer", example=15),
 *     @OA\Property(property="total", type="integer", example=42)
 * )
 *
 * @OA\Schema(
 *     schema="IuranPaymentSummary",
 *     type="object",
 *     @OA\Property(property="nominal", type="number", format="float", example=50000),
 *     @OA\Property(property="nominal_tagihan", type="number", format="float", example=50000),
 *     @OA\Property(property="nominal_dibayar", type="number", format="float", example=50000),
 *     @OA\Property(property="kelebihan_bayar", type="number", format="float", example=0),
 *     @OA\Property(property="nominal_sumbangan", type="number", format="float", example=0),
 *     @OA\Property(property="status", type="string", enum={"Belum Bayar", "Menunggu", "Lunas"}, example="Menunggu"),
 *     @OA\Property(property="status_verifikasi", type="string", nullable=true, enum={"Menunggu", "Diterima", "Ditolak"}, example="Menunggu"),
 *     @OA\Property(property="metode", type="string", nullable=true, example="Transfer")
 * )
 *
 * @OA\Response(
 *     response="Unauthenticated",
 *     description="Token tidak ada atau tidak valid.",
 *     @OA\JsonContent(ref="#/components/schemas/ApiErrorEnvelope")
 * )
 * @OA\Response(
 *     response="Forbidden",
 *     description="Akses ditolak oleh middleware role.",
 *     @OA\JsonContent(ref="#/components/schemas/ApiErrorEnvelope")
 * )
 * @OA\Response(
 *     response="NotFound",
 *     description="Resource tidak ditemukan.",
 *     @OA\JsonContent(ref="#/components/schemas/ApiErrorEnvelope")
 * )
 * @OA\Response(
 *     response="ValidationError",
 *     description="Request tidak lolos validasi.",
 *     @OA\JsonContent(ref="#/components/schemas/ApiErrorEnvelope")
 * )
 */
class OpenApiSpec
{
}
