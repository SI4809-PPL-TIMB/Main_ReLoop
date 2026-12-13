# ReLoop

ReLoop adalah platform web mobile-first untuk **jual-beli barang bekas lokal** (dilengkapi chat, tawar harga, pembayaran Midtrans Snap dengan skema escrow, serta rating/ulasan) dan **setor sampah daur ulang ke mitra pengepul terverifikasi** (jemput ke rumah atau antar sendiri, penimbangan aktual, bebas komisi platform, serta fitur streak harian & badge).

---

## Prasyarat

Pastikan perangkat lokal memiliki perangkat lunak berikut sebelum instalasi:

- **PHP `>= 8.2`** dengan ekstensi: `pdo_sqlite` (atau `pdo_mysql`/`pdo_pgsql`), `gd`, `exif`, `mbstring`, `openssl`, `fileinfo`, `ctype`, `json`, `tokenizer`, `xml`
- **Composer `>= 2.x`**
- **Node.js `>= 18`** dan **npm**
- **Git**

Teknologi utama proyek: Laravel 12, Livewire 4, Tailwind CSS v4, Vite 7, dan PHPUnit 11.

---

## Cara Instal dan Menjalankan di Lokal

1. **Clone repositori dan masuk ke folder proyek**
   ```bash
   git clone https://github.com/SI4809-PPL-TIMB/Main_ReLoop.git
   cd Main_ReLoop
   ```

2. **Pasang dependensi PHP dan frontend**
   ```bash
   composer install
   npm install
   ```

3. **Salin file konfigurasi lingkungan dan buat `APP_KEY`**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Siapkan database lokal (default SQLite)**
   - **Linux / macOS:**
     ```bash
     touch database/database.sqlite
     ```
   - **Windows PowerShell:**
     ```powershell
     New-Item -ItemType File -Path database/database.sqlite -Force
     ```
   *(Jika memakai MySQL/MariaDB, ubah `DB_CONNECTION=mysql` dan isi `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` di `.env`.)*

5. **Buat symlink storage publik, jalankan migrasi, dan isi data demo**
   ```bash
   php artisan storage:link
   php artisan migrate --seed
   ```
   Seeder bersifat idempoten: aman dijalankan berulang tanpa membuat data ganda atau menimpa perubahan saat demo.

6. **Jalankan server aplikasi dan Vite**
   - Jalankan di dua terminal terpisah:
     ```bash
     php artisan serve
     ```
     ```bash
     npm run dev
     ```
   - Atau jalankan sekaligus:
     ```bash
     composer run dev
     ```
   - Untuk build aset produksi lokal tanpa `npm run dev`:
     ```bash
     npm run build
     ```

   Aplikasi dapat diakses di `http://127.0.0.1:8000`.

7. **Menjalankan pengujian otomatis (PHPUnit)**
   ```bash
   php artisan test
   ```

---

## Konfigurasi Midtrans Sandbox (Tanpa Kunci Asli)

ReLoop menggunakan **Midtrans Snap (mode Sandbox)** untuk pembayaran pesanan jual-beli barang bekas maupun pembayaran setoran (transfer). **Jangan pernah memasukkan atau meng-commit kunci Midtrans asli ke repositori Git.**

### 1. Variabel `.env`
Tambahkan atau isi variabel berikut di `.env` lokal maupun di **Environment Variables** Laravel Cloud (ambil nilainya dari [Midtrans Sandbox Dashboard](https://dashboard.sandbox.midtrans.com) → **Settings → Access Keys**):

```env
MIDTRANS_SERVER_KEY=<isi-server-key-sandbox-anda>
MIDTRANS_CLIENT_KEY=<isi-client-key-sandbox-anda>
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_IS_SANITIZED=true
MIDTRANS_IS_3DS=true
```

### 2. Pengaturan Webhook Notifikasi
Endpoint webhook Midtrans di aplikasi: `POST /api/midtrans/webhook` (sudah dikecualikan dari CSRF dan dilindungi verifikasi `signature_key` SHA-512 serta idempotensi).

- **Production (Laravel Cloud)**:
  Di Midtrans Sandbox Dashboard → **Settings → Configuration** → isi **Payment Notification URL** dengan domain production HTTPS (bukan `ngrok`):
  ```text
  https://<domain-production>/api/midtrans/webhook
  ```
- **Lokal (opsional saat butuh webhook langsung)**:
  Gunakan tunnel `ngrok http 8000` dan isi sementara URL `https://<url-ngrok>/api/midtrans/webhook`. *(Tanpa ngrok, halaman status/detail pesanan lokal tetap melakukan pengecekan status otomatis ke Midtrans API saat halaman dibuka.)*

### 3. Simulasi Pembayaran
Gunakan [Midtrans Payment Simulator](https://simulator.sandbox.midtrans.com/) untuk mensimulasikan pelunasan Virtual Account (BCA, BNI, BRI, Mandiri), QRIS, atau E-Wallet tanpa uang sungguhan. Detail teknis lengkap ada di [docs/SpikeMidtrans.md](docs/SpikeMidtrans.md).

---

## Cara Deploy ke Laravel Cloud

Panduan ringkas deployment ke **Laravel Cloud** (rincian checklist lengkap tersedia di [docs/KonfigurasiProductionLaravelCloud.md](docs/KonfigurasiProductionLaravelCloud.md)):

1. **Buat Project & Hubungkan Repositori**
   - Masuk ke Laravel Cloud, pilih repositori `SI4809-PPL-TIMB/Main_ReLoop`, dan pilih branch `main`.
2. **Aktifkan HTTPS & Domain Production**
   - Pastikan SSL/HTTPS aktif pada domain production (`https://<domain-production>`). Aplikasi sudah menyertakan `trustProxies(at: '*')` (`bootstrap/app.php`) dan `URL::forceScheme('https')` (`AppServiceProvider`).
3. **Tambahkan Database & Object Storage Permanen**
   - Pasang **Database** (MySQL / PostgreSQL) di environment production.
   - Pasang **Object Storage Bucket** (S3 / Cloudflare R2) dengan akses publik agar foto barang dan avatar **tidak hilang saat deploy ulang**.
4. **Isi Environment Variables Production**
   Atur melalui **Environment → Variables** di dashboard Laravel Cloud (tanpa kunci yang bocor di repo):
   - **Aplikasi & HTTPS**: `APP_NAME=ReLoop`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `APP_URL=https://<domain-production>`, `SESSION_SECURE_COOKIE=true`
   - **Database**: `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
   - **Storage Permanen**: `FILESYSTEM_DISK=s3`, `MEDIA_DISK=s3`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_URL`, `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT`
   - **Midtrans Sandbox**: `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_IS_PRODUCTION=false`, `MIDTRANS_IS_SANITIZED=true`, `MIDTRANS_IS_3DS=true`
   - **Mail (OTP & Reset Sandi)**: `MAIL_MAILER=smtp`, `MAIL_SCHEME=` (kosong untuk port `587`, atau `smtps` untuk port `465`), `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME=ReLoop`
5. **Atur Deploy Commands & Aktifkan Scheduler**
   - Pastikan **Build Commands** menjalankan `npm ci && npm run build` (atau default Vite build Laravel Cloud).
   - Pastikan **Deploy Commands** menjalankan:
     ```bash
     php artisan migrate --force
     ```
   - Aktifkan toggle **Laravel Scheduler** di environment Laravel Cloud agar jadwal `orders:process-auto` (tiap jam) dan `streak:reset` (tiap 00.00 WIB) berjalan otomatis.
6. **Verifikasi Kesiapan Production**
   Jalankan melalui menu **Commands** di Laravel Cloud:
   ```bash
   php artisan production:check
   php artisan schedule:list
   ```
   Pastikan seluruh baris pada `production:check` berstatus **PASS**.

---

## Daftar Akun Demo

Seluruh akun demo dibuat oleh `php artisan db:seed` dengan kata sandi yang sama: **`password`**.

### Pengguna & Admin

| Peran | Nama | Email | Lokasi | Kegunaan Utama |
|---|---|---|---|---|
| **Pembeli** | Demo Pembeli | `pembeli@reloop.test` | Beji, Kec. Beji, Kota Depok | Belanja barang bekas, chat/tawar, setor sampah ke pengepul, lihat streak & badge |
| **Penjual** | Demo Penjual | `penjual@reloop.test` | Paledang, Kec. Bogor Tengah, Kota Bogor | Pasang barang bekas, terima/tolak tawaran, serahkan pesanan |
| **Admin** | Demo Admin | `admin@reloop.test` | — | Dashboard admin, kelola & verifikasi mitra pengepul, moderasi laporan, aturan streak & badge |

### Pengepul (Mitra Daur Ulang)

| Email | Nama Usaha | Lokasi Lapak | Status Awal | Layanan | Area Layanan |
|---|---|---|---|---|---|
| `hijaulestari@reloop.test` | Bank Sampah Hijau Lestari | Kukusan, Beji | Terverifikasi | Jemput, Antar | Beji, Pancoran Mas, Sukmajaya |
| `daurjaya@reloop.test` | CV Daur Jaya | Depok Jaya, Pancoran Mas | Terverifikasi | Jemput, Antar | Pancoran Mas, Beji |
| `berkah@reloop.test` | Lapak Berkah Sukmajaya | Mekarjaya, Sukmajaya | Terverifikasi | Antar | Sukmajaya |
| `kertasbogor@reloop.test` | Pengepul Kertas Bogor Tengah | Pabaton, Bogor Tengah | Terverifikasi | Jemput | Bogor Tengah, Bogor Utara, Bogor Selatan |
| `pengepul@reloop.test` | Bank Sampah Demo Beji | Beji, Beji | Menunggu verifikasi | Jemput, Antar | Beji |
| `cibinongbersih@reloop.test` | Bank Sampah Cibinong Bersih | Nanggewer, Cibinong | Menunggu verifikasi | Jemput | Cibinong |

Detail harga per kg dan jam operasional tiap mitra tersedia di [docs/DataDemoPengepul.md](docs/DataDemoPengepul.md).

### Reset Data Demo

Kembalikan seluruh database dan folder unggahan pengguna (`listings`, `avatars`) ke kondisi awal sebelum sesi demo:

```bash
php artisan demo:reset            # lokal (meminta konfirmasi)
php artisan demo:reset --force    # Laravel Cloud / server (non-interaktif)
```

> **Peringatan:** Perintah ini menghapus seluruh data di database beserta file unggahan pengguna. Jangan dijalankan pada database dengan data asli.

---

## Panduan Demo Dua Alur Utama

Panduan langkah demi langkah lengkap (termasuk tips dua browser, simulasi Midtrans, dan verifikasi admin) tersedia di **[docs/PanduanDemo.md](docs/PanduanDemo.md)**:

1. **Alur 1 — Belanja Barang Bekas** (`pembeli@reloop.test` & `penjual@reloop.test`):
   Jelajah/cari barang → chat & tawar harga → checkout (COD / Ambil / Kirim) → bayar lewat Midtrans Sandbox Simulator → penjual serahkan barang → pembeli konfirmasi terima → pesanan selesai, streak bertambah, dan beri ulasan penjual.
2. **Alur 2 — Setor Sampah ke Pengepul** (`pembeli@reloop.test` & `hijaulestari@reloop.test`):
   Cari pengepul terdekat → buat order setor (pilih jenis sampah dengan harga terkunci, perkiraan berat, Jemput / Antar Sendiri) → pengepul buka **Aktivitas** lalu **Proses** → terima order & atur jadwal jemput → input berat aktual (nilai bayar otomatis = `berat aktual × harga terkunci`, bebas komisi) → pembayaran tunai/transfer → penyetor konfirmasi uang diterima → selesai & beri rating pengepul.

---

## Dokumentasi Lainnya

- [docs/PanduanDemo.md](docs/PanduanDemo.md) — Skenario lengkap demo dua alur + peran admin
- [docs/KonfigurasiProductionLaravelCloud.md](docs/KonfigurasiProductionLaravelCloud.md) — Checklist production Laravel Cloud (HTTPS, `.env`, scheduler, webhook, storage S3/R2, `demo:reset`)
- [docs/DataDemoPengepul.md](docs/DataDemoPengepul.md) — Rincian harga, area layanan, dan jam operasional mitra contoh
- [docs/SpikeMidtrans.md](docs/SpikeMidtrans.md) — Spesifikasi integrasi Midtrans Snap, webhook signature, dan simulator
- [docs/ProsesOrderSetorTesting.md](docs/ProsesOrderSetorTesting.md) — Laporan pengujian proses order setor
