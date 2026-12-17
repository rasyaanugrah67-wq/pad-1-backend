# PAD Backend

Backend REST API untuk Sistem Pengelolaan Kegiatan dan Perlombaan 17 Agustus tingkat RT/RW.

Project ini menggunakan Laravel 10, MySQL, Laravel Sanctum, L5-Swagger/OpenAPI 3.0, PHPUnit, Cloudinary, dan Fonnte WhatsApp API.

## Fitur

- Autentikasi dan otorisasi role Admin, Panitia, dan Warga.
- Manajemen RT, RW, warga, akun, periode, kepanitiaan, kategori, dan pengaturan kegiatan.
- Lomba individu/beregu, kuota, deadline, tim, jadwal, pertandingan, dan pendaftaran.
- Iuran, tagihan, pembayaran fleksibel, sumbangan sukarela, dan transparansi iuran.
- Upload bukti pembayaran serta dokumentasi foto/video melalui Cloudinary.
- Notifikasi in-app dan WhatsApp dengan pencatatan status pengiriman.
- Dokumentasi REST API melalui Swagger UI.

## Persiapan lokal

Pastikan PHP 8.1+, Composer, Node.js/npm, dan MySQL tersedia.

```bash
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve
```

Atur database dan layanan eksternal pada `.env` lokal. Jangan menyalin credential production ke repository, dokumentasi, issue, atau log.

API lokal tersedia di `http://127.0.0.1:8000`.

## Dokumentasi API

Swagger UI lokal:

```text
http://127.0.0.1:8000/api/documentation
```

Generate ulang OpenAPI setelah mengubah anotasi:

```bash
php artisan l5-swagger:generate
```

Spec tersimpan di `storage/api-docs/api-docs.json` dan `storage/api-docs/api-docs.yaml`.

Endpoint yang membutuhkan autentikasi menggunakan:

```text
Authorization: Bearer <token>
```

Token diperoleh melalui `POST /api/auth/login`.

Daftar route API:

```bash
php artisan route:list --path=api
```

## WhatsApp

Konfigurasi WhatsApp dibaca dari environment variable. Gunakan test mode dan nomor testing untuk pengujian lokal. Untuk UAT/production, nonaktifkan test mode hanya setelah token Fonnte dan nomor penerima diverifikasi.

Jangan menulis token, password, connection string, private key, atau credential lain ke README, log, screenshot, maupun Git.

## Pengujian

```bash
php artisan test
```

Test WhatsApp menggunakan `Http::fake()` agar tidak mengirim pesan sungguhan.

## Struktur penting

```text
app/                 Controller, model, service, request, dan OpenAPI
config/              Konfigurasi aplikasi dan layanan
database/migrations/ Skema database
database/seeders/    Data awal untuk lingkungan lokal
routes/api.php       Route REST API
storage/api-docs/    Spec OpenAPI hasil generate
tests/               Test PHPUnit
```

## Keamanan repository

- Gunakan `.env.example` sebagai template konfigurasi.
- Jangan commit `.env`, backup environment, token, password, private key, atau data production.
- Gunakan credential berbeda untuk lokal, UAT, dan production.
- Jika credential pernah terpublikasi, segera rotasi credential pada layanan terkait.

Perubahan harus menjaga kontrak API yang sudah digunakan frontend. Sebelum pull request, jalankan test, generate ulang OpenAPI, dan periksa perubahan route serta response.
