# Laporan Uji Cepat Alur Utama di Production (Task 12.2.4)

Dokumen pencatatan hasil **Task 12.2.4 · Uji cepat alur utama di production** sebagai dasar serah terima agar tim **12.1** dapat mulai melakukan pengujian di lingkungan production Laravel Cloud.

---

## Ringkasan Eksekusi

- **Cakupan Uji**:
  1. Alur belanja barang bekas (*end-to-end*) menggunakan akun demo (`pembeli@reloop.test` & `penjual@reloop.test`).
  2. Alur setor sampah ke pengepul (*end-to-end*) menggunakan akun demo (`pembeli@reloop.test` & `hijaulestari@reloop.test`).
  3. Verifikasi **scheduler** (`orders:process-auto` & `streak:reset`), **webhook Midtrans** (`POST /api/midtrans/webhook`), dan **foto / storage permanen** (`assets/demo/barang/*` & `media_disk=s3`).
- **Perintah Smoke Test**: `php artisan test --filter="ProductionSmokeTest|ProductionConfigTest" --testdox` (**12 test, 256 assertions — 0 FAIL**)
- **Uji Regresi Terkait**: `php artisan test --filter="ProductionSmokeTest|ProductionConfigTest|DemoResetTest|PembayaranSetorTest|RiwayatSetorRatingTest|ProsesOrderSetor"` (**49 test, 616 assertions — 0 FAIL**)
- **Lingkungan Pengujian Otomatis**: PHP 8.2.12, PHPUnit 11.5.57, Laravel 12 (`DatabaseSeeder` akun demo lengkap, simulasi konfigurasi production HTTPS + Midtrans Sandbox + storage `s3`).
- **Hasil Keseluruhan**: **15 / 15 Skenario PASS, 0 FAIL**
- **Status Bug Jira**: Tidak ada Bug yang perlu dibuat dari hasil smoke test. Apabila ditemukan `FAIL` saat pengujian langsung di domain production oleh tim 12.1, buat Bug di Jira (tautkan ke story) lalu tes ulang setelah diperbaiki.
- **Kesiapan untuk Tim 12.1**: **SIAP MULAI PENGUJIAN DI PRODUCTION** (setelah verifikasi checklist live domain di bagian akhir dokumen ini).

---

## Tabel Hasil Uji Cepat per Skenario (PASS / FAIL)

### A. Alur Belanja Barang Bekas (Akun Demo)

| No | Skenario Pengujian | Akun Demo / Aksi | Ekspektasi | Hasil | Status |
|---|---|---|---|---|---|
| 1 | **Login & jelajah katalog demo** | Login `pembeli@reloop.test` (`password`) di `/masuk`, buka `/beranda`, `/cari?q=Laptop`, dan detail barang *Laptop Bekas ASUS VivoBook 14 — Mulus*. | Autentikasi berhasil, halaman beranda, pencarian, dan detail barang tampil (`200 OK`). | Pembeli terautentikasi dan seluruh halaman tampil normal dengan data listing demo. | **PASS** |
| 2 | **Checkout & kunci barang** | Buka `/barang/{listing}/checkout`, kirim `POST /barang/{listing}/pesan` (`delivery_method = cod`). | Order berstatus `menunggu_bayar`, barang terkunci menjadi `dipesan`, komisi platform 3% tercatat di `payments`. | Order `RL-*` terbentuk (`201`), status barang `dipesan`, komisi 3% akurat. | **PASS** |
| 3 | **Snap token & pelunasan via webhook Midtrans** | Minta Snap token (`POST /pesanan/{orderNumber}/snap-token`), lalu kirim webhook `settlement` SHA-512 valid ke `POST /api/midtrans/webhook`. | Token Snap returned (`200 OK`); webhook tanpa CSRF memperbarui order menjadi `dibayar` dan payment menjadi `berhasil`. | Token Snap diterima; status order menjadi `dibayar` dan payment `berhasil`. | **PASS** |
| 4 | **Serah terima & konfirmasi selesai** | `penjual@reloop.test` buka `/aktivitas` → `POST /pesanan/{orderNumber}/diserahkan`; `pembeli@reloop.test` → `POST /pesanan/{orderNumber}/terima`. | Status order berubah `diserahkan` (`auto_complete_at` terisi) lalu `selesai`, status barang menjadi `terjual`. | Transisi status lengkap hingga `selesai` dan barang berstatus `terjual`. | **PASS** |
| 5 | **Rating & ulasan penjual** | `pembeli@reloop.test` buka `/pesanan/{orderNumber}/ulasan` dan kirim rating bintang 5 + ulasan. | Ulasan tersimpan 1 kali di tabel `reviews` untuk pesanan selesai. | Ulasan tersimpan di database dan redirect normal ke detail pesanan. | **PASS** |

### B. Alur Setor Sampah ke Pengepul (Akun Demo)

| No | Skenario Pengujian | Akun Demo / Aksi | Ekspektasi | Hasil | Status |
|---|---|---|---|---|---|
| 6 | **Cari pengepul terverifikasi di area penyetor** | `pembeli@reloop.test` (Beji) buka `/pengepul`, profil *Bank Sampah Hijau Lestari*, dan form setor. | Mitra terverifikasi (*Bank Sampah Hijau Lestari*) tampil; mitra berstatus `menunggu` (*Bank Sampah Demo Beji*) tidak tampil. | Daftar pengepul terfilter akurat dan form setor tampil normal (`200 OK`). | **PASS** |
| 7 | **Buat order setor & kunci harga** | Kirim `POST /pengepul/{mitra}/setor` untuk kategori **Plastik**, perkiraan `5 kg`, metode `jemput`. | Order setor `ST-*` berstatus `menunggu`, harga per kg dikunci (`Rp 3.500/kg`), `total_estimasi = Rp 17.500`. | Order setor tersimpan dengan harga terkunci dan estimasi sesuai. | **PASS** |
| 8 | **Terima, jadwal jemput, & timbang berat aktual** | `hijaulestari@reloop.test` cek `/aktivitas` → `/mitra/order-setor/{orderNumber}` → `terima` → `jadwal` → `timbang` (`5,2 kg`, `metode_bayar = transfer`). | Status berubah `diterima` → jadwal jemput tersimpan → `ditimbang` dengan `total_aktual = 5,2 × 3.500 = Rp 18.200`. | Semua tahap dan nilai bayar aktual tercatat sesuai harga terkunci. | **PASS** |
| 9 | **Pembayaran setor via Midtrans Snap & webhook `ST-*`** | Pengepul kirim `POST /mitra/order-setor/{orderNumber}/bayar`, lalu webhook `settlement` SHA-512 valid masuk ke `POST /api/midtrans/webhook`. | Snap token returned (`midtrans_order_id` berawalan `ST-`); webhook memperbarui `SetorPayment` menjadi `berhasil`. | Snap token berhasil dan status pembayaran setoran menjadi `berhasil`. | **PASS** |
| 10 | **Konfirmasi penyetor, riwayat setoran, & rating mitra** | `pembeli@reloop.test` buka detail setor → `POST /setor/{orderNumber}/konfirmasi` → cek riwayat selesai di `/aktivitas` → kirim rating bintang 5 di `POST /setor/{orderNumber}/rating`. | Status order setor menjadi `selesai`, tampil di riwayat filter `selesai`, dan ulasan mitra tersimpan di `mitra_reviews`. | Konfirmasi, riwayat, dan rating pengepul berjalan tanpa kendala. | **PASS** |

### C. Scheduler, Webhook Midtrans, Foto & Kesiapan Production

| No | Skenario Pengujian | Aksi / Pengecekan | Ekspektasi | Hasil | Status |
|---|---|---|---|---|---|
| 11 | **Scheduler terdaftar & dapat dijalankan** | Cek registrasi `Schedule` di `routes/console.php` dan jalankan `php artisan orders:process-auto` serta `php artisan streak:reset`. | `orders:process-auto` (per jam, `withoutOverlapping`) & `streak:reset` (`00:00 Asia/Jakarta`, `withoutOverlapping`) terdaftar dan exit code `0`. | Kedua jadwal terdaftar benar dan kedua command sukses dijalankan. | **PASS** |
| 12 | **Keamanan & idempotensi webhook Midtrans** | Uji `POST /api/midtrans/webhook` dengan payload tidak lengkap, signature salah, `settlement` valid, lalu `settlement` duplikat dan `expire` susulan. | Payload kurang → `400`; signature palsu → `403`; `settlement` valid → `200 dibayar`; pengiriman duplikat/susulan tidak membatalkan status lunas. | Semua respons sesuai ekspektasi dan status lunas tetap terjaga. | **PASS** |
| 13 | **Ketersediaan foto barang demo** | Verifikasi seluruh `ListingPhoto` demo (`assets/demo/barang/*.jpg`) di folder `public/`. | Setiap file foto yang direferensikan seeder ada di disk dan berukuran > 0 byte. | Seluruh file foto barang demo tersedia dan non-kosong. | **PASS** |
| 14 | **Penyimpanan foto & avatar permanen (S3/R2)** | Simulasi `filesystems.media_disk = s3` dengan `Storage::fake('s3')`, simpan sampel foto listing dan avatar, cek URL publik yang dihasilkan. | `ListingPhotos::disk()` mengarah ke `s3`; `ListingPhoto->url` dan `User::avatarUrl()` menghasilkan URL HTTPS storage permanen. | File tersimpan di disk `s3` dan menghasilkan URL HTTPS permanen. | **PASS** |
| 15 | **Konfigurasi production, `demo:reset`, & akses admin** | Jalankan `ProductionConfigTest`, `DemoResetTest`, dan cek akses `/admin/dashboard` serta `/admin/mitra` dengan `admin@reloop.test`. | HTTPS proxy aktif, tidak ada secret bocor, `production:check` & `demo:reset --force` sukses, halaman admin tampil (`200 OK`). | Seluruh pemeriksaan konfigurasi, reset demo, dan panel admin lulus. | **PASS** |

---

## Log Output Pengujian Otomatis

```text
Production Config (Tests\Feature\ProductionConfig)
 ✔ Trusted proxy mengenali request https dari laravel cloud
 ✔ Url helper menghasilkan https ketika skema https dipaksa
 ✔ Env dan file rahasia tidak bocor ke repo
 ✔ Scheduler mendaftarkan orders process auto tanpa overlap
 ✔ Penyimpanan foto mendukung storage permanen dan demo lokal
 ✔ Command production check pass jika semua konfigurasi production lengkap
 ✔ Command production check fail jika masih ngrok atau storage lokal

Production Smoke (Tests\Feature\ProductionSmoke)
 ✔ Alur belanja barang bekas end to end dengan akun demo
 ✔ Alur setor sampah ke pengepul end to end dengan akun demo
 ✔ Scheduler orders process auto dan streak reset terdaftar dan berjalan
 ✔ Webhook midtrans aman terhadap signature palsu dan idempoten
 ✔ Foto demo tersedia dan penyimpanan foto permanen production berjalan

OK (12 tests, 256 assertions)
```

---

## Checklist Verifikasi Live Domain Production (Serah Terima ke Tim 12.1)

Sebelum tim **12.1** memulai sesi pengujian penuh di domain production Laravel Cloud (`https://<domain-production>`), jalankan verifikasi singkat berikut pada environment live dan catat hasilnya:

| No | Pengecekan Live di Laravel Cloud | Cara Cek | Hasil Live (PASS / FAIL) | Catatan / Link Bug Jira |
|---|---|---|---|---|
| 1 | **Konfigurasi & HTTPS aktif** | Jalankan `php artisan production:check` di menu **Commands** Laravel Cloud; buka `https://<domain-production>` dan pastikan gembok SSL aktif. | *(isi saat cek live)* | |
| 2 | **Alur belanja 1× dengan akun demo** | Ikuti [PanduanDemo.md](PanduanDemo.md) bagian 3 (`pembeli@reloop.test` & `penjual@reloop.test`), lunasi VA/QRIS di [Midtrans Payment Simulator](https://simulator.sandbox.midtrans.com/). | *(isi saat cek live)* | |
| 3 | **Alur setor 1× dengan akun demo** | Ikuti [PanduanDemo.md](PanduanDemo.md) bagian 4 (`pembeli@reloop.test` & `hijaulestari@reloop.test`), selesaikan pembayaran tunai/transfer hingga rating mitra. | *(isi saat cek live)* | |
| 4 | **Scheduler aktif di Laravel Cloud** | Pastikan toggle **Laravel Scheduler** aktif dan cek `php artisan schedule:list` menampilkan `orders:process-auto` & `streak:reset`. | *(isi saat cek live)* | |
| 5 | **Webhook Midtrans masuk ke production** | Cek riwayat notifikasi di Midtrans Sandbox Dashboard mengarah ke `https://<domain-production>/api/midtrans/webhook` dengan status `200 OK`. | *(isi saat cek live)* | |
| 6 | **Foto unggahan permanen setelah redeploy** | Unggah 1 foto barang atau avatar baru, cek URL mengarah ke bucket Object Storage, lalu pastikan foto tetap tampil setelah redeploy. | *(isi saat cek live)* | |

> **Aturan Tindak Lanjut**: Jika ada item berstatus **FAIL**, segera buat tiket **Bug** di Jira dan tautkan ke story terkait, perbaiki masalahnya, lalu uji ulang hingga berstatus **PASS** sebelum menutup pengujian 12.1.
