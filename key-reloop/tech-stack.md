# Tech Stack — ReLoop

## Ringkasan

| Lapisan | Teknologi |
|---|---|
| Bahasa | PHP 8.2+ (dikembangkan di PHP 8.5), JavaScript |
| Framework | Laravel 12 |
| UI interaktif | Livewire 4 |
| Template | Blade (komponen `x-…`, layout `layouts.app`) |
| CSS | Tailwind CSS v4 lewat Vite (`resources/css/app.css`) |
| Build front-end | Vite 7 + `laravel-vite-plugin` |
| Database | SQLite (lokal), struktur lewat migration Laravel |
| Pembayaran | Midtrans Snap (sandbox) + webhook |
| Email | SMTP (kode OTP dan reset kata sandi) |
| Antrean / session / cache | Driver `database` |
| Penjadwal | Laravel Scheduler (`routes/console.php`) |
| Testing | PHPUnit 11 (feature test, SQLite in-memory) |
| Versi kode | Git + GitHub (`SI4809-PPL-TIMB/Main_ReLoop`) |
| Manajemen proyek | Jira (proyek PPLTIMB), PR tertaut lewat kode issue di judul |

## Backend

- **Laravel 12**: routing (`routes/web.php`), controller, Form Request untuk validasi, Eloquent ORM.
- **Middleware `peran`** (`App\Http\Middleware\EnsureRole`): membatasi halaman untuk `pengguna`, `pengepul`, atau `admin`.
- **Service class** di `app/Services`:
  - `MidtransService`: membuat Snap token, verifikasi signature, memproses webhook untuk pesanan dan setoran.
  - `NotificationService`: semua notifikasi in-app.
  - `DailyStreak`: pencatatan dan perhitungan streak.
- **Transaksi database** (`DB::transaction` + `lockForUpdate`) untuk perubahan status pesanan dan pembayaran.
- **Rate limiting** untuk login, OTP, dan reset kata sandi.

## Frontend

- **Blade** dengan pola `@component('layouts.app')` dan `@push('scripts')` (harus ditaruh sebelum `@endcomponent`).
- **Livewire 4** untuk halaman yang interaktif: ruang chat (`wire:poll` 2 detik), pemilih kategori, filter kategori, dashboard pengepul, dan proses order setor.
- **Tailwind CSS v4** lewat Vite. Desain mobile-first dengan lebar maksimal 420px.
- **JavaScript biasa** untuk dialog (`<dialog>`), dan `resources/js/loading.js` untuk mengunci tombol form lewat atribut `data-loading-text`.
- Mockup HTML statis ada di folder `ui/`.

## Integrasi pihak ketiga

| Layanan | Dipakai untuk | Konfigurasi `.env` |
|---|---|---|
| Midtrans Snap (sandbox) | Pembayaran pesanan dan setoran: QRIS, virtual account, e-wallet | `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_IS_PRODUCTION`, `MIDTRANS_IS_SANITIZED`, `MIDTRANS_IS_3DS` |
| SMTP | Kirim kode OTP dan reset kata sandi | `MAIL_*` |
| Data wilayah BPS | Provinsi sampai kelurahan | diimpor dengan `php artisan wilayah:impor` |

Webhook Midtrans: `POST /api/midtrans/webhook` (tanpa CSRF). Satu endpoint dipakai untuk pesanan jual beli dan order setor.

## Perintah artisan khusus

| Perintah | Fungsi | Jadwal |
|---|---|---|
| `orders:process-auto` | Batalkan pesanan tak dibayar > 24 jam, selesaikan pesanan diserahkan > 3 hari | tiap jam |
| `streak:reset` | Putus streak pengguna yang tidak aktif kemarin | tiap 00.00 WIB |
| `wilayah:impor` | Impor data wilayah BPS | manual |
| `demo:reset` | Kosongkan database dan isi ulang data demo | manual |

## Menjalankan di lokal

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed

php artisan serve   # http://127.0.0.1:8000
npm run dev         # Vite
```

Akun demo ada di [DataDemoPengepul.md](../docs/DataDemoPengepul.md). Semua akun demo memakai kata sandi `password`.

## Testing

```bash
php artisan test                         # semua test
php artisan test --filter=NamaTest       # satu file test
```

Test memakai SQLite in-memory dan `RefreshDatabase`, kecuali `DemoResetTest`.

## Paket

**Composer**
| Paket | Fungsi |
|---|---|
| `laravel/framework` ^12 | framework |
| `livewire/livewire` ^4.4 | komponen interaktif |
| `laravel/tinker` | REPL |
| dev: `phpunit/phpunit`, `mockery/mockery`, `fakerphp/faker` | testing |
| dev: `laravel/pint` | format kode |
| dev: `laravel/pail`, `nunomaduro/collision` | log dan tampilan error |
| dev: `laravel/sail` | Docker (opsional) |

**npm**
| Paket | Fungsi |
|---|---|
| `vite`, `laravel-vite-plugin` | build aset |
| `tailwindcss`, `@tailwindcss/vite` | CSS |
| `axios` | request HTTP dari JS |
| `concurrently` | menjalankan beberapa proses dev sekaligus |
