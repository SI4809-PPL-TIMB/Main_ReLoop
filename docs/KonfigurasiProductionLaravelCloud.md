# Checklist Konfigurasi Production di Laravel Cloud (Task 12.2.1)

Panduan dan hasil audit konfigurasi aplikasi ReLoop untuk deployment production di **Laravel Cloud**.

---

## 1. HTTPS Aktif di Domain Production

### Kesiapan Kode
- **`bootstrap/app.php`**: `$middleware->trustProxies(at: '*')` sudah aktif agar header `X-Forwarded-Proto: https` dan IP klien asli dari reverse proxy Laravel Cloud terbaca dengan benar oleh Laravel, Livewire, dan rate limiter.
- **`app/Providers/AppServiceProvider.php`**: `URL::forceScheme('https')` aktif otomatis saat `APP_ENV=production` atau `APP_URL` diawali `https://`, sehingga seluruh URL rute, aset Vite, dan redirect selalu memakai HTTPS (tanpa *mixed content*).

### Pengecekan di Dashboard Laravel Cloud
- Pastikan domain production (`https://<domain-anda>.laravel.cloud` atau custom domain) berstatus **SSL/HTTPS Active** dan redirect otomatis dari `http://` ke `https://`.
- Pastikan variabel `APP_URL` menggunakan `https://` dan `SESSION_SECURE_COOKIE=true`.

---

## 2. Variabel `.env` Production (Tanpa Kunci Bocor ke Repo)

### Hasil Audit Repo
- File `.env` dan `.env.production` sudah masuk `.gitignore` dan **tidak ter-track di Git**.
- Tidak ada kredensial sungguhan (`APP_KEY`, `DB_PASSWORD`, `MAIL_PASSWORD`, `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`) di `.env.example` maupun kode sumber.
- `.env.example` sudah disesuaikan dengan Laravel 12 (`MAIL_SCHEME`, `SESSION_SECURE_COOKIE`, serta seluruh kunci `MIDTRANS_*` dan `MAIL_*` dalam keadaan kosong).

### Daftar Variabel Wajib di Environment Laravel Cloud
Isi variabel berikut melalui menu **Environment → Variables** di dashboard Laravel Cloud (jangan pernah commit ke Git):

| Kategori | Variabel | Contoh / Ketentuan Production |
|---|---|---|
| **Aplikasi & HTTPS** | `APP_NAME` | `ReLoop` |
| | `APP_ENV` | `production` |
| | `APP_DEBUG` | `false` |
| | `APP_KEY` | Kunci 32-byte (`base64:...`) dari Laravel Cloud / `php artisan key:generate` |
| | `APP_URL` | `https://<domain-production>` (tanpa garis miring di akhir) |
| | `SESSION_SECURE_COOKIE` | `true` |
| **Database** | `DB_CONNECTION` | Diatur otomatis oleh database Laravel Cloud (`mysql` / `pgsql`) |
| | `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Diisi dari koneksi database production Laravel Cloud |
| **Midtrans Sandbox** | `MIDTRANS_SERVER_KEY` | `SB-Mid-server-...` (kunci sandbox dari Dashboard Midtrans) |
| | `MIDTRANS_CLIENT_KEY` | `SB-Mid-client-...` (kunci sandbox dari Dashboard Midtrans) |
| | `MIDTRANS_IS_PRODUCTION` | `false` (mode sandbox) |
| | `MIDTRANS_IS_SANITIZED` | `true` |
| | `MIDTRANS_IS_3DS` | `true` |
| **Mail (OTP & Reset Sandi)** | `MAIL_MAILER` | `smtp` |
| | `MAIL_SCHEME` | Kosong untuk port `587` (STARTTLS), atau `smtps` untuk port `465` |
| | `MAIL_HOST` | `smtp.gmail.com` (atau host SMTP production) |
| | `MAIL_PORT` | `587` |
| | `MAIL_USERNAME` | Alamat email pengirim SMTP |
| | `MAIL_PASSWORD` | App Password SMTP (bukan sandi akun biasa) |
| | `MAIL_FROM_ADDRESS` | Alamat email pengirim resmi |
| | `MAIL_FROM_NAME` | `ReLoop` |

> Untuk webhook Midtrans di production, pastikan **Payment Notification URL** di Dashboard Midtrans Sandbox diarahkan ke:
> `https://<domain-production>/api/midtrans/webhook`

---

## 3. Migration Terbaru di Production

Total terdapat **35 file migration** di `database/migrations/` hingga `2026_12_08_000001_create_badges_tables.php`.

### Perintah di Laravel Cloud (Deploy Commands / Menu Commands)
1. Pastikan **Deploy Commands** di Laravel Cloud menjalankan:
   ```bash
   php artisan migrate --force
   ```
2. Verifikasi seluruh migrasi sudah berstatus `Ran`:
   ```bash
   php artisan migrate:status
   ```
3. Jalankan perintah verifikasi otomatis (read-only, tidak mencetak kunci rahasia) di menu **Commands** Laravel Cloud:
   ```bash
   php artisan production:check
   ```
   Pastikan seluruh baris (`HTTPS (APP_URL)`, `Mode Production`, `APP_KEY`, `Database`, `Midtrans Sandbox`, `Webhook Midtrans`, `Mail`, `Migration Terbaru`, `Scheduler`, `Penyimpanan Foto`, `Perintah demo:reset`) berstatus **PASS**.

---

## 4. Scheduler, Webhook Midtrans, Penyimpanan Foto Permanen, & `demo:reset` (Task 12.2.2)

### A. Scheduler di Laravel Cloud
- Jadwal otomatis aplikasi didefinisikan di `routes/console.php`:
  - `orders:process-auto` — berjalan tiap jam (`hourly()->withoutOverlapping()`), membatalkan pesanan belum dibayar > 24 jam dan menyelesaikan pesanan diserahkan > 3 hari.
  - `streak:reset` (10.2) — berjalan tiap `00:00` WIB (`dailyAt('00:00')->timezone('Asia/Jakarta')->withoutOverlapping()`).
- **Aktifkan di Laravel Cloud**: buka menu **Environment → Settings / Scheduler** lalu aktifkan toggle **Laravel Scheduler** (Laravel Cloud otomatis menjalankan `php artisan schedule:run` setiap menit).
- Cek daftar jadwal aktif lewat menu **Commands**:
  ```bash
  php artisan schedule:list
  ```

### B. URL Notifikasi Webhook Midtrans Sandbox (Domain Production, Bukan ngrok)
- Endpoint webhook tersedia di `POST /api/midtrans/webhook` (sudah dikecualikan dari CSRF di `bootstrap/app.php` dan memverifikasi signature SHA-512).
- **Langkah di Midtrans Sandbox Dashboard** (`https://dashboard.sandbox.midtrans.com`):
  1. Buka **Settings → Configuration**.
  2. Ganti **Payment Notification URL** dari URL `ngrok` lokal menjadi URL production HTTPS:
     ```
     https://<domain-production>/api/midtrans/webhook
     ```
  3. Klik **Save Changes**, lalu uji menggunakan **Midtrans Payment Simulator** atau tombol *Check Notification*.

### C. Penyimpanan Foto Permanen (Tidak Hilang Saat Deploy Ulang)
- Filesystem kontainer Laravel Cloud bersifat sementara (*ephemeral*) — folder lokal `storage/app/public` terhapus tiap redeploy.
- Kode unggah foto barang (`ListingPhotos`, `ListingPhoto`), foto profil (`ProfilController`, `User::avatarUrl()`), dan `ResetDemo` sudah menggunakan `config('filesystems.media_disk')` (bawaan `public` di lokal, otomatis beralih ke `s3` saat `FILESYSTEM_DISK=s3` atau `MEDIA_DISK=s3`), lengkap dengan paket `league/flysystem-aws-s3-v3`.
- **Langkah di Laravel Cloud**:
  1. Tambahkan **Object Storage Bucket** (Cloudflare R2 / S3) pada environment production Laravel Cloud dengan akses publik untuk foto.
  2. Pastikan variabel environment berikut terhubung/terisi:
     - `FILESYSTEM_DISK=s3` (atau `MEDIA_DISK=s3`)
     - `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_URL`, `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT`
  3. Uji unggah foto barang, lakukan redeploy, dan pastikan foto tetap tampil normal.

### D. Menjalankan `php artisan demo:reset` (8.2) di Production
- Perintah `demo:reset` sudah mendukung `--force` agar dapat dijalankan secara non-interaktif di Laravel Cloud, sekaligus membersihkan folder `listings` dan `avatars` pada disk permanen (`media_disk`) sebelum mengisi ulang data demo.
- **Langkah di Laravel Cloud**: buka menu **Commands** pada environment production dan jalankan:
  ```bash
  php artisan demo:reset --force
  ```
  > Hanya jalankan saat memang ingin mereset seluruh database dan unggahan pengguna kembali ke data demo awal.
