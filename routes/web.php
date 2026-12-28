<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\MitraController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BarangController;
use App\Http\Controllers\BerandaController;
use App\Http\Controllers\CariController;
use App\Http\Controllers\KategorisasiController;
use App\Http\Controllers\LokasiController;
use App\Http\Controllers\MitraOrderSetorController;
use App\Http\Controllers\MitraPengaturanController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderLifecycleController;
use App\Http\Controllers\OrderSetorController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PengepulController;
use App\Http\Controllers\ProfilController;
use Illuminate\Support\Facades\Route;

// 1. Halaman Welcome
Route::middleware('guest')->group(function () {
    Route::get('/masuk', [AuthController::class, 'create'])->name('login');
    Route::post('/masuk', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('/lupa-sandi', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/lupa-sandi', [PasswordResetController::class, 'send'])->middleware('throttle:5,1,password-email:')->name('password.email');
    Route::get('/lupa-sandi/terkirim', [PasswordResetController::class, 'sent'])->name('password.sent');
    Route::post('/lupa-sandi/verifikasi', [PasswordResetController::class, 'verify'])->middleware('throttle:5,1,password-verify:')->name('password.verify');
    Route::get('/atur-ulang-sandi/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/atur-ulang-sandi', [PasswordResetController::class, 'update'])->middleware('throttle:5,1,password-update:')->name('password.update');
    Route::view('/kata-sandi-diperbarui', 'auth.password', ['step' => 4])->name('password.complete');
});

Route::middleware('auth')->group(function () {
    Route::get('/pilih-kategori', [KategorisasiController::class, 'index'])->name('kategori.index');
    Route::post('/pilih-kategori', [KategorisasiController::class, 'pilih'])->name('kategori.pilih');
    Route::get('/pasang-barang', [KategorisasiController::class, 'pasangBarang'])->name('barang.pasang');
    Route::get('/pengepul/sementara', [KategorisasiController::class, 'pengepul'])->name('pengepul.sementara');
    // 8.3 · Cari pengepul per daerah dan jenis sampah (PPLTIMB-150)
    Route::get('/pengepul', [PengepulController::class, 'index'])->name('pengepul.index');
    Route::get('/pengepul/{mitra}', [PengepulController::class, 'show'])->whereNumber('mitra')->name('pengepul.show');
    // 9.1 · Buat order setor: Jemput atau Antar Sendiri (PPLTIMB-151)
    Route::get('/pengepul/{mitra}/setor', [OrderSetorController::class, 'create'])->whereNumber('mitra')->name('setor.create');
    Route::post('/pengepul/{mitra}/setor', [OrderSetorController::class, 'store'])->whereNumber('mitra')->name('setor.store');
    Route::get('/setor/{orderNumber}', [OrderSetorController::class, 'show'])->name('setor.show');
    Route::post('/setor/{orderNumber}/batal', [OrderSetorController::class, 'cancel'])->name('setor.batal');
    // 9.4 · Riwayat setoran dan rating pengepul (PPLTIMB-182)
    Route::post('/setor/{orderNumber}/rating', [\App\Http\Controllers\MitraReviewController::class, 'store'])->name('setor.rating.store');
    Route::post('/setor/{orderNumber}/konfirmasi', [OrderSetorController::class, 'konfirmasi'])->name('setor.konfirmasi');
    Route::get('/profil', [ProfilController::class, 'show'])->name('account');
    Route::get('/profil/ubah', [ProfilController::class, 'edit'])->name('account.edit');
    // 8.1 · Info pendaftaran pengepul mitra (akun mitra dibuat admin)
    Route::view('/jadi-mitra', 'mitra.jadi-mitra')->name('jadi-mitra');
    Route::match(['post', 'put'], '/profil', [ProfilController::class, 'update'])->name('account.update');
    Route::post('/profil/avatar', [ProfilController::class, 'uploadAvatar'])->name('account.avatar.upload');
    Route::delete('/profil/avatar', [ProfilController::class, 'hapusAvatar'])->name('account.avatar.delete');
    Route::get('/beranda', [BerandaController::class, 'index'])->name('beranda');
    Route::get('/cari', [CariController::class, 'index'])->name('cari');
    Route::get('/aktivitas', [\App\Http\Controllers\AktivitasController::class, 'index'])->name('aktivitas');
    Route::get('/streak', [\App\Http\Controllers\StreakController::class, 'show'])->name('streak');
    Route::get('/barang-saya', [BarangController::class, 'index'])->name('barang.index');
    Route::get('/jual', [BarangController::class, 'create'])->name('barang.create');
    Route::post('/jual', [BarangController::class, 'store'])->name('barang.store');
    Route::get('/barang/{listing}/ubah', [BarangController::class, 'edit'])->name('barang.edit');
    Route::put('/barang/{listing}', [BarangController::class, 'update'])->name('barang.update');
    Route::delete('/barang/{listing}', [BarangController::class, 'destroy'])->name('barang.destroy');
    Route::post('/barang/{listing}/terjual', [BarangController::class, 'terjual'])->name('barang.terjual');
    // 5.2.2 — Detail barang (harus setelah semua route /barang/{listing}/... agar tidak bentrok)
    Route::get('/barang/{listing}', [\App\Http\Controllers\BarangDetailController::class, 'show'])->name('barang.detail');
    // 5.2 — Profil penjual (berdasarkan penjual.html)
    Route::get('/penjual/{user}', [\App\Http\Controllers\PenjualController::class, 'show'])->name('penjual.show');

    // 6.1 · Chat per barang antara pembeli dan penjual (6.1.2)
    Route::get('/pesan', [\App\Http\Controllers\ChatController::class, 'index'])->name('pesan.index');
    Route::match(['get', 'post'], '/barang/{listing}/chat', [\App\Http\Controllers\ChatController::class, 'open'])->name('pesan.mulai');
    Route::get('/pesan/{conversation}', [\App\Http\Controllers\ChatController::class, 'show'])->name('pesan.show');
    Route::post('/pesan/{conversation}', [\App\Http\Controllers\ChatController::class, 'storeMessage'])->name('pesan.kirim');

    // 6.2 · Tawar harga: ajukan, terima, tolak, kedaluwarsa (PPLTIMB-63)
    Route::post('/pesan/{conversation}/tawar', [\App\Http\Controllers\OfferController::class, 'store'])->name('tawar.store');
    Route::post('/pesan/{conversation}/tawar/{offer}/respons', [\App\Http\Controllers\OfferController::class, 'respond'])->name('tawar.respons');

    // 7.1 · Checkout dan Pembayaran (PPLTIMB-64)
    Route::get('/barang/{listing}/checkout', [OrderController::class, 'checkout'])->name('order.checkout');
    Route::post('/barang/{listing}/pesan', [OrderController::class, 'store'])->name('order.store');
    Route::get('/pesanan/{orderNumber}', [OrderController::class, 'show'])->name('order.show');
    Route::get('/pesanan/{orderNumber}/status', [OrderController::class, 'paymentStatus'])->name('order.status');
    Route::post('/pesanan/{orderNumber}/snap-token', [OrderController::class, 'getSnapToken'])->name('order.snap_token');

    // 7.2 · Kelola Pesanan: status, dana tertahan, serah terima, komisi, pembatalan (PPLTIMB-65)
    Route::post('/pesanan/{orderNumber}/diserahkan', [OrderLifecycleController::class, 'markDiserahkan'])->name('order.diserahkan');
    Route::post('/pesanan/{orderNumber}/terima', [OrderLifecycleController::class, 'markDiterima'])->name('order.terima');
    Route::post('/pesanan/{orderNumber}/batal', [OrderLifecycleController::class, 'cancel'])->name('order.batal');

    // 10.1 · Rating dan ulasan penjual setelah pesanan selesai (PPLTIMB-148)
    Route::get('/pesanan/{orderNumber}/ulasan', [\App\Http\Controllers\ReviewController::class, 'create'])->name('ulasan.create');
    Route::post('/pesanan/{orderNumber}/ulasan', [\App\Http\Controllers\ReviewController::class, 'store'])->name('ulasan.store');

    // 11.1 · Lapor masalah (pengguna)
    Route::get('/laporan', [\App\Http\Controllers\ReportController::class, 'index'])->name('laporan.index');
    Route::get('/laporkan', [\App\Http\Controllers\ReportController::class, 'create'])->name('lapor.create');
    Route::post('/laporkan', [\App\Http\Controllers\ReportController::class, 'store'])->name('lapor.store');

    // 11.2 · Notifikasi dalam aplikasi
    Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifikasi.index');
    Route::get('/notifikasi/belum-dibaca', [NotificationController::class, 'unreadCount'])->name('notifikasi.unread_count');
    Route::post('/notifikasi/baca-semua', [NotificationController::class, 'markAllAsRead'])->name('notifikasi.baca_semua');
    Route::get('/notifikasi/{notification}/buka', [NotificationController::class, 'open'])->name('notifikasi.open');
    Route::post('/notifikasi/{notification}/baca', [NotificationController::class, 'markAsRead'])->name('notifikasi.baca');

    Route::get('/lokasi', [LokasiController::class, 'edit'])->name('lokasi');
    Route::post('/lokasi', [LokasiController::class, 'update'])->name('lokasi.update');
    Route::post('/lokasi/gps', [LokasiController::class, 'gps'])->middleware('throttle:20,1')->name('lokasi.gps');
    Route::get('/wilayah/cari', [LokasiController::class, 'cari'])->name('wilayah.cari');
    Route::get('/wilayah/{level}', [LokasiController::class, 'anak'])->name('wilayah.anak');
    Route::post('/keluar', [AuthController::class, 'destroy'])->name('logout');
});

// 8.1 · Data pengepul mitra (PPLTIMB-147), 11.1 · Moderasi Laporan (PPLTIMB-152), 11.3 · Dashboard Admin
Route::middleware(['auth', 'peran:admin'])->prefix('admin')->name('admin.')->group(function () {
    // 11.3 · Dashboard admin: statistik transaksi dan setoran
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/statistik', [AdminDashboardController::class, 'stats'])->name('dashboard.stats');
    Route::get('/dashboard/ekspor', [AdminDashboardController::class, 'exportCsv'])->name('dashboard.export');

    Route::get('/aturan-streak', [\App\Http\Controllers\StreakController::class, 'edit'])->name('streak.edit');
    Route::put('/aturan-streak', [\App\Http\Controllers\StreakController::class, 'update'])->name('streak.update');
    Route::get('/mitra', [MitraController::class, 'index'])->name('mitra.index');
    Route::get('/mitra/tambah', [MitraController::class, 'create'])->name('mitra.create');
    Route::post('/mitra', [MitraController::class, 'store'])->name('mitra.store');
    Route::get('/mitra/{mitra}', [MitraController::class, 'show'])->name('mitra.show');
    Route::get('/mitra/{mitra}/ubah', [MitraController::class, 'edit'])->name('mitra.edit');
    Route::put('/mitra/{mitra}', [MitraController::class, 'update'])->name('mitra.update');
    Route::post('/mitra/{mitra}/verifikasi', [MitraController::class, 'verifikasi'])->name('mitra.verifikasi');
    Route::delete('/mitra/{mitra}', [MitraController::class, 'destroy'])->name('mitra.destroy');

    // 10.3 · Badge dan kriterianya (PPLTIMB-183)
    Route::resource('badge', \App\Http\Controllers\Admin\BadgeController::class)->except('show');

    // 11.1 · Moderasi & Sengketa Admin
    Route::get('/moderasi', [\App\Http\Controllers\Admin\ModerasiController::class, 'index'])->name('moderasi.index');
    Route::get('/moderasi/{report}', [\App\Http\Controllers\Admin\ModerasiController::class, 'show'])->name('moderasi.show');
    Route::post('/moderasi/{report}/nonaktifkan-barang', [\App\Http\Controllers\Admin\ModerasiController::class, 'deactiveListing'])->name('moderasi.deactive_listing');
    Route::post('/moderasi/{report}/nonaktifkan-akun', [\App\Http\Controllers\Admin\ModerasiController::class, 'deactiveUser'])->name('moderasi.deactive_user');
    Route::post('/moderasi/{report}/putusan-sengketa', [\App\Http\Controllers\Admin\ModerasiController::class, 'resolveDispute'])->name('moderasi.resolve_dispute');
    Route::post('/moderasi/{report}/abaikan', [\App\Http\Controllers\Admin\ModerasiController::class, 'dismiss'])->name('moderasi.dismiss');
});

Route::middleware(['auth', 'peran:pengepul'])->prefix('mitra')->name('mitra.')->group(function () {
    Route::get('/pengaturan', [MitraPengaturanController::class, 'edit'])->name('pengaturan');
    Route::put('/pengaturan', [MitraPengaturanController::class, 'update'])->name('pengaturan.update');

    // 9.2.2 · Backend proses order setor sisi pengepul (PPLTIMB-189)
    Route::get('/order-setor', [MitraOrderSetorController::class, 'index'])->name('order-setor.index');
    Route::get('/order-setor/{orderNumber}', [MitraOrderSetorController::class, 'show'])->name('order-setor.show');
    Route::post('/order-setor/{orderNumber}/terima', [MitraOrderSetorController::class, 'terima'])->name('order-setor.terima');
    Route::post('/order-setor/{orderNumber}/tolak', [MitraOrderSetorController::class, 'tolak'])->name('order-setor.tolak');
    Route::post('/order-setor/{orderNumber}/jadwal', [MitraOrderSetorController::class, 'jadwal'])->name('order-setor.jadwal');
    Route::post('/order-setor/{orderNumber}/timbang', [MitraOrderSetorController::class, 'timbang'])->name('order-setor.timbang');
    // 9.3.2 · Pembayaran setoran ke penyetor (PPLTIMB-201)
    Route::post('/order-setor/{orderNumber}/bayar', [MitraOrderSetorController::class, 'bayar'])->name('order-setor.bayar');
});

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('beranda');
    }

    return view('welcome');
})->name('home');

// 2. Halaman Daftar
Route::get('/daftar', [RegisterController::class, 'create'])->name('daftar');
Route::post('/daftar', [RegisterController::class, 'store'])->name('daftar.store');

// PPLTIMB-135 · Syarat & Ketentuan dan Kebijakan Privasi sebagai halaman terpisah (bisa dibuka tanpa login)
Route::view('/syarat-ketentuan', 'legal.syarat')->name('syarat');
Route::view('/kebijakan-privasi', 'legal.privasi')->name('privasi');

// 3. Halaman Verifikasi
Route::get('/verifikasi', [RegisterController::class, 'showVerification'])->name('verifikasi');
Route::post('/verifikasi', [RegisterController::class, 'storeVerification'])->name('verifikasi.store');
Route::post('/verifikasi/resend', [RegisterController::class, 'resendVerification'])->name('verifikasi.resend');

// 4. Halaman Selesai (Akun Siap)
Route::get('/selesai', [RegisterController::class, 'showComplete'])->name('selesai');

// 7.1.5 · Webhook Midtrans (PPLTIMB-131)
Route::post('/api/midtrans/webhook', [\App\Http\Controllers\MidtransWebhookController::class, 'handle'])->name('midtrans.webhook');
Route::post('/midtrans/webhook', [\App\Http\Controllers\MidtransWebhookController::class, 'handle']);
