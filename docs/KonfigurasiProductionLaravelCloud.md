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
   Pastikan seluruh baris (`HTTPS (APP_URL)`, `Mode Production`, `APP_KEY`, `Database`, `Midtrans Sandbox`, `Mail`, `Migration Terbaru`) berstatus **PASS**.
