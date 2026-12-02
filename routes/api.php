<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BannerHutRiController;
use App\Http\Controllers\Api\BerandaController;
use App\Http\Controllers\Api\LombaController;
use App\Http\Controllers\Api\PendaftaranController;
use App\Http\Controllers\Api\PendaftaranManagementController;
use App\Http\Controllers\Api\IuranController;
use App\Http\Controllers\Api\NotifikasiController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\WargaController;
use App\Http\Controllers\Api\RtController;
use App\Http\Controllers\Api\RwController;
use App\Http\Controllers\Api\ProfilController;
use App\Http\Controllers\Api\AkunController;
use App\Http\Controllers\Api\LombaManagementController;
use App\Http\Controllers\Api\JadwalManagementController;
use App\Http\Controllers\Api\PertandinganManagementController;
use App\Http\Controllers\Api\DokumentasiController;
use App\Http\Controllers\Api\HistoriController;
use App\Http\Controllers\Api\PengaturanPembayaranController;
use App\Http\Controllers\Api\UmumController;
use App\Http\Controllers\Api\TagihanIuranController;
use App\Http\Controllers\Api\KontakPengurusController;
use App\Http\Controllers\Api\LogoHutRiController;
use App\Http\Controllers\Api\PesanController;
use App\Http\Controllers\Api\SchedulerWebhookController;
use App\Http\Controllers\Api\WhatsappTemplateController;

// ==============================
// AUTHENTICATION
// ==============================

Route::prefix('auth')->group(function () {

    Route::post('/login', [
        AuthController::class,
        'login'
    ]);

    Route::middleware('auth:sanctum')->group(function () {

        Route::get('/me', [
            AuthController::class,
            'me'
        ]);

        Route::post('/logout', [
            AuthController::class,
            'logout'
        ]);

    });

});


// ==============================
// PROFIL & PENGATURAN AKUN (SEMUA ROLE)
// ==============================

Route::middleware('auth:sanctum')->group(function () {

    Route::put('/akun/profil', [
        ProfilController::class,
        'update'
    ]);

    Route::put('/akun/username', [
        ProfilController::class,
        'updateUsername'
    ]);

    Route::put('/akun/ubah-password', [
        ProfilController::class,
        'updatePassword'
    ]);

});


// ==============================
// ADMIN
// ==============================

Route::middleware([
    'auth:sanctum',
    'role:Admin',
])->prefix('admin')->group(function () {

    // Dashboard Admin

    Route::get('/dashboard', [
        DashboardController::class,
        'admin'
    ]);

    // AD-01: Data Warga dan Struktur RT/RW

    Route::apiResource('warga', WargaController::class);

    Route::apiResource('rt', RtController::class);

    Route::apiResource('rw', RwController::class);


    // AD-02: Manajemen Akun dan Role

    Route::get('/akun', [
        AkunController::class,
        'index'
    ]);

    Route::get('/akun/{id_akun}', [
        AkunController::class,
        'show'
    ])->whereNumber('id_akun');

    Route::patch('/akun/{id_akun}/role', [
        AkunController::class,
        'updateRole'
    ])->whereNumber('id_akun');

    Route::patch('/akun/{id_akun}/status', [
        AkunController::class,
        'updateStatus'
    ])->whereNumber('id_akun');


    // PB-04: Pengelolaan Pendaftaran

    Route::get('/pendaftaran', [
        PendaftaranManagementController::class,
        'index'
    ]);

    Route::get('/pendaftaran/{id}', [
        PendaftaranManagementController::class,
        'show'
    ])->whereNumber('id');

    Route::patch('/pendaftaran/{id}/status', [
        PendaftaranManagementController::class,
        'updateStatus'
    ])->whereNumber('id');

    Route::get('/lomba/{id}/pendaftaran', [
        PendaftaranManagementController::class,
        'byLomba'
    ])->whereNumber('id');

    Route::get('/lomba/{id}/kuota', [
        PendaftaranManagementController::class,
        'kuota'
    ])->whereNumber('id');

    // Pengaturan Template WhatsApp (Khusus Admin)
    Route::get('/whatsapp-templates', [WhatsappTemplateController::class, 'index']);
    Route::get('/whatsapp-templates/{key}', [WhatsappTemplateController::class, 'show']);
    Route::put('/whatsapp-templates/{key}', [WhatsappTemplateController::class, 'update']);
    Route::patch('/whatsapp-templates/{key}/status', [WhatsappTemplateController::class, 'updateStatus']);
    Route::post('/whatsapp-templates/{key}/preview', [WhatsappTemplateController::class, 'preview']);

    // Manajemen Logo HUT RI per Tahun (Khusus Admin)
    Route::get('/logo-hut-ri', [LogoHutRiController::class, 'index']);
    Route::post('/logo-hut-ri', [LogoHutRiController::class, 'store']);
    Route::get('/logo-hut-ri/{id}', [LogoHutRiController::class, 'show'])->whereNumber('id');
    Route::put('/logo-hut-ri/{id}', [LogoHutRiController::class, 'update'])->whereNumber('id');
    Route::post('/logo-hut-ri/{id}', [LogoHutRiController::class, 'update'])->whereNumber('id');
    Route::delete('/logo-hut-ri/{id}', [LogoHutRiController::class, 'destroy'])->whereNumber('id');
    Route::patch('/logo-hut-ri/{id}/aktif', [LogoHutRiController::class, 'activate'])->whereNumber('id');

    // Pengaturan Banner HUT RI (Khusus Admin)
    Route::get('/banner-hut-ri', [BannerHutRiController::class, 'index']);
    Route::post('/banner-hut-ri', [BannerHutRiController::class, 'store']);
    Route::get('/banner-hut-ri/{id}', [BannerHutRiController::class, 'show'])->whereNumber('id');
    Route::put('/banner-hut-ri/{id}', [BannerHutRiController::class, 'update'])->whereNumber('id');
    Route::post('/banner-hut-ri/{id}', [BannerHutRiController::class, 'update'])->whereNumber('id');
    Route::delete('/banner-hut-ri/{id}', [BannerHutRiController::class, 'destroy'])->whereNumber('id');
    Route::patch('/banner-hut-ri/{id}/aktif', [BannerHutRiController::class, 'activate'])->whereNumber('id');

});


// ==============================
// PANITIA
// ==============================

Route::middleware([
    "auth:sanctum",
    "role:Panitia",
])->prefix('panitia')->group(function () {

    // Dashboard Panitia

    Route::get('/dashboard', [
        DashboardController::class,
        'panitia'
    ]);


    // PB-04: Pengelolaan Pendaftaran

    Route::get('/pendaftaran', [
        PendaftaranManagementController::class,
        'index'
    ]);

    Route::get('/pendaftaran/{id}', [
        PendaftaranManagementController::class,
        'show'
    ])->whereNumber('id');

    Route::patch('/pendaftaran/{id}/status', [
        PendaftaranManagementController::class,
        'updateStatus'
    ])->whereNumber('id');

    Route::get('/lomba/{id}/pendaftaran', [
        PendaftaranManagementController::class,
        'byLomba'
    ])->whereNumber('id');

    Route::get('/lomba/{id}/kuota', [
        PendaftaranManagementController::class,
        'kuota'
    ])->whereNumber('id');

});


// ==============================
// WARGA
// ==============================

// Data publik yang tetap memakai URL legacy FE dengan prefix /warga.
Route::get('/warga/beranda', [
    BerandaController::class,
    'index'
]);

Route::get('/warga/lomba', [
    LombaController::class,
    'index'
]);

Route::get('/warga/lomba/{id}', [
    LombaController::class,
    'show'
])->whereNumber('id');

Route::middleware([
    "auth:sanctum",
    "role:Warga",
])->prefix('warga')->group(function () {

    // Dashboard Warga

    Route::get('/dashboard', [
        DashboardController::class,
        'warga'
    ]);

    Route::get('/kontak-pengurus', [KontakPengurusController::class, 'show']);


    // PB-04: Pendaftaran

    Route::get('/pendaftaran', [
        PendaftaranController::class,
        'index'
    ]);

    Route::post('/pendaftaran', [
        PendaftaranController::class,
        'store'
    ]);

    Route::get('/pendaftaran/{id}', [
        PendaftaranController::class,
        'show'
    ])->whereNumber('id');

    Route::delete('/pendaftaran/{id}', [
        PendaftaranController::class,
        'destroy'
    ])->whereNumber('id');


    // PB-05: Iuran Pribadi

    // PENTING: Route statis /iuran/aktif dan /iuran/histori harus sebelum /iuran/{id_iuran}
    Route::get('/iuran/aktif', [
        IuranController::class,
        'iuranAktifWarga',
    ]);

    Route::get('/iuran/histori', [
        IuranController::class,
        'historiWarga',
    ]);

    Route::get('/iuran', [
        IuranController::class,
        'index'
    ]);

    Route::get('/iuran/{id_iuran}', [
        IuranController::class,
        'show'
    ])->whereNumber('id_iuran');

    Route::post('/iuran/{id_iuran}/pembayaran', [
        IuranController::class,
        'bayar'
    ])->whereNumber('id_iuran');


    // PB-06: Notifikasi

    Route::get('/notifikasi', [
        NotifikasiController::class,
        'index'
    ]);

    Route::get('/notifikasi/unread-count', [
        NotifikasiController::class,
        'unreadCount'
    ]);

    Route::patch('/notifikasi/{id_notifikasi}/read', [
        NotifikasiController::class,
        'markAsRead'
    ])->whereNumber('id_notifikasi');

    Route::patch('/notifikasi/read-all', [
        NotifikasiController::class,
        'markAllAsRead'
    ]);

});

// ==============================
// ADMIN + PANITIA
// ==============================

Route::middleware([
    "auth:sanctum",
    "role:Admin,Panitia",
])->group(function () {

    // PB-03: Manajemen Lomba

   Route::get('/lomba/manage', [
    LombaManagementController::class,
    'index'
]);

Route::get('/lomba/manage/arsip', [
    LombaManagementController::class,
    'arsipIndex'
]);

Route::post('/lomba/manage', [
    LombaManagementController::class,
    'store'
]);

Route::patch('/lomba/manage/{id_lomba}/arsip', [
    LombaManagementController::class,
    'arsip'
])->whereNumber('id_lomba');

Route::patch('/lomba/manage/{id_lomba}/pulihkan', [
    LombaManagementController::class,
    'pulihkan'
])->whereNumber('id_lomba');

Route::patch('/lomba/manage/{id_lomba}/tutup-pendaftaran', [
    LombaManagementController::class,
    'tutupPendaftaran'
])->whereNumber('id_lomba');

Route::post('/lomba/manage/{id_lomba}/pemerataan-tim', [
    LombaManagementController::class,
    'pemerataanTim'
])->whereNumber('id_lomba');


Route::put('/lomba/manage/{id_lomba}', [
    LombaManagementController::class,
    'update'
]);


Route::delete('/lomba/manage/{id_lomba}', [
    LombaManagementController::class,
    'destroy'
]);

// PB-03: Kelola Pertandingan
Route::get('/pertandingan/manage', [
    PertandinganManagementController::class,
    'index'
]);

Route::post('/pertandingan/manage', [
    PertandinganManagementController::class,
    'store'
]);

Route::put('/pertandingan/manage/{id_pertandingan}', [
    PertandinganManagementController::class,
    'update'
]);

Route::delete('/pertandingan/manage/{id_pertandingan}', [
    PertandinganManagementController::class,
    'destroy'
]);

    // PB-05: Manajemen Iuran

    Route::get('/manajemen/pesan', [PesanController::class, 'index']);
    Route::get('/manajemen/pesan/{id}', [PesanController::class, 'show'])->whereNumber('id');
    Route::post('/manajemen/pesan', [PesanController::class, 'store']);
    Route::put('/manajemen/pesan/{id}', [PesanController::class, 'update'])->whereNumber('id');
    Route::delete('/manajemen/pesan/{id}', [PesanController::class, 'destroy'])->whereNumber('id');
    Route::patch('/manajemen/pesan/{id}/kirim', [PesanController::class, 'kirim'])->whereNumber('id');

    Route::get('/manajemen/iuran', [
        IuranController::class,
        'daftarIuranManajemen'
    ]);

    Route::get('/manajemen/iuran/histori', [
        IuranController::class,
        'historiManajemen'
    ]);

    Route::patch('/manajemen/pembayaran/{id_pembayaran}/verifikasi', [
        IuranController::class,
        'verifikasiPembayaran'
    ])->whereNumber('id_pembayaran');

    // PB-05: Manajemen Tagihan Iuran
    Route::get('/manajemen/tagihan', [TagihanIuranController::class, 'index']);
    Route::post('/manajemen/tagihan', [TagihanIuranController::class, 'store']);
    Route::get('/manajemen/tagihan/{id_tagihan}', [TagihanIuranController::class, 'show'])->whereNumber('id_tagihan');
    Route::put('/manajemen/tagihan/{id_tagihan}', [TagihanIuranController::class, 'update'])->whereNumber('id_tagihan');
    Route::patch('/manajemen/tagihan/{id_tagihan}/nonaktifkan', [TagihanIuranController::class, 'nonaktifkan'])->whereNumber('id_tagihan');
    Route::get('/manajemen/tagihan/{id_tagihan}/pembayaran', [TagihanIuranController::class, 'statusPembayaranWarga'])->whereNumber('id_tagihan');


Route::get('/jadwal/manage', [
    JadwalManagementController::class,
    'index'
]);

Route::post('/jadwal/manage', [
    JadwalManagementController::class,
    'store'
]);

Route::put('/jadwal/manage/{id_jadwal}', [
    JadwalManagementController::class,
    'update'
]);

Route::delete('/jadwal/manage/{id_jadwal}', [
    JadwalManagementController::class,
    'destroy'
]);


});
// ==============================
// AKSES BUKTI PEMBAYARAN
// ==============================
// Admin dan Panitia dapat mengakses semua bukti.
// Warga hanya dapat mengakses bukti miliknya sendiri.
// Pemeriksaan kepemilikan dilakukan di IuranController.

Route::middleware('auth:sanctum')->get(
    '/pembayaran/{id_pembayaran}/bukti',
    [IuranController::class, 'buktiBayar']
)->whereNumber('id_pembayaran');


// ==============================
// TRANSPARANSI IURAN (PUBLIK / GUEST)
// ==============================
// Dapat diakses secara publik tanpa login oleh semua orang (Guest, Warga, Panitia, Admin).
Route::get('/warga/iuran/transparansi', [
    IuranController::class,
    'transparansi'
]);
Route::get('/iuran/transparansi', [
    IuranController::class,
    'transparansi'
]);

// API Umum / guest: data publik untuk landing page.
Route::get('/beranda', [BerandaController::class, 'index']);
Route::get('/lomba', [LombaController::class, 'index']);
Route::get('/lomba/{id}', [LombaController::class, 'show'])->whereNumber('id');
Route::get('/jadwal', [UmumController::class, 'jadwal']);
Route::get('/pengumuman', [UmumController::class, 'pengumuman']);
Route::get('/logo-hut-ri/aktif', [LogoHutRiController::class, 'active']);
Route::get('/banner-hut-ri/aktif', [BannerHutRiController::class, 'active']);

// PT-04: Dokumentasi. Semua role dapat membaca; Admin dan Panitia dapat mengelola.
Route::middleware(['auth:sanctum', 'role:Admin,Panitia,Warga'])->group(function () {
    Route::get('/dokumentasi', [DokumentasiController::class, 'index']);
    Route::get('/dokumentasi/{id_album}', [DokumentasiController::class, 'show'])->whereNumber('id_album');
});

Route::middleware(['auth:sanctum', 'role:Admin,Panitia'])->group(function () {
    Route::post('/dokumentasi', [DokumentasiController::class, 'store']);
    Route::put('/dokumentasi/{id_album}', [DokumentasiController::class, 'update'])->whereNumber('id_album');
    Route::delete('/dokumentasi/{id_album}', [DokumentasiController::class, 'destroy'])->whereNumber('id_album');
    Route::post('/dokumentasi/{id_album}/media', [DokumentasiController::class, 'uploadMedia'])->whereNumber('id_album');
    Route::delete('/dokumentasi/{id_album}/media/{id_dokumentasi}', [DokumentasiController::class, 'destroyMedia'])->whereNumber(['id_album', 'id_dokumentasi']);
});

// PT-03: Pengaturan rekening dan QRIS.
Route::middleware(['auth:sanctum', 'role:Admin,Panitia,Warga'])->group(function () {
    Route::get('/pengaturan-pembayaran', [PengaturanPembayaranController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'role:Admin,Panitia'])->group(function () {
    Route::post('/pengaturan-pembayaran', [PengaturanPembayaranController::class, 'update']);
    Route::put('/pengaturan-pembayaran', [PengaturanPembayaranController::class, 'update']);
});

// PT-04: Histori. Semua role dapat membaca; Admin dan Panitia dapat mengelola.
Route::middleware(['auth:sanctum', 'role:Admin,Panitia,Warga'])->group(function () {
    Route::get('/histori', [HistoriController::class, 'index']);
    Route::get('/histori/{id_periode}', [HistoriController::class, 'show'])->whereNumber('id_periode');
});

Route::middleware(['auth:sanctum', 'role:Admin,Panitia'])->group(function () {
    Route::put('/histori/{id_periode}', [HistoriController::class, 'update'])->whereNumber('id_periode');
    Route::post('/histori/{id_periode}/lomba/{id_lomba}/pemenang', [HistoriController::class, 'storeWinner'])->whereNumber(['id_periode', 'id_lomba']);
    Route::put('/pemenang/{id_pemenang}', [HistoriController::class, 'updateWinner'])->whereNumber('id_pemenang');
    Route::delete('/pemenang/{id_pemenang}', [HistoriController::class, 'destroyWinner'])->whereNumber('id_pemenang');
});

// Internal HTTP Cron Webhook untuk menjalankan Laravel Scheduler (diproteksi X-Scheduler-Token).
Route::post('/internal/scheduler/run', [SchedulerWebhookController::class, 'run'])
    ->middleware('throttle:12,1');
