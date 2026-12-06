# Akun dan Data Demo — ReLoop

Semua akun di bawah dibuat oleh seeder. **Kata sandi semua akun: `password`.**

## Menyiapkan data demo

Data yang diisi: wilayah, kategori, akun, barang, pesanan, dan pengepul.

```bash
php artisan migrate
php artisan db:seed
```

Seeder idempoten: aman dijalankan berulang, tidak membuat data dobel, dan tidak menimpa perubahan yang dibuat saat demo.

## Reset data demo

Perintah ini mengembalikan **semua** data ke kondisi awal. Database dikosongkan lalu diisi ulang, dan file unggahan foto barang serta avatar dihapus.

```bash
php artisan demo:reset            # lokal, akan minta konfirmasi
php artisan demo:reset --force    # Laravel Cloud / server: jalankan dari menu Commands, tanpa konfirmasi
```

> Perintah ini menghapus semua data, termasuk akun dan barang yang dibuat manual. Jangan dijalankan di database yang berisi data asli.

## Daftar akun

### Pengguna dan admin

| Peran | Nama | Email | No. HP | Lokasi | Dipakai untuk |
|---|---|---|---|---|---|
| Pengguna (pembeli) | Demo Pembeli | `pembeli@reloop.test` | 081200000001 | Beji, Kec. Beji, Kota Depok | Beli barang, setor sampah, cari pengepul, streak |
| Pengguna (penjual) | Demo Penjual | `penjual@reloop.test` | 081200000002 | Paledang, Kec. Bogor Tengah, Kota Bogor | Pasang dan jual barang, terima pesanan |
| Admin | Demo Admin | `admin@reloop.test` | — | — | Kelola dan verifikasi mitra, moderasi laporan, aturan streak |

### Mitra pengepul

| Email | Pemilik | Nama usaha | Lokasi lapak | Status awal | Layanan | Area layanan (kecamatan) |
|---|---|---|---|---|---|---|
| `hijaulestari@reloop.test` | Siti Aminah | Bank Sampah Hijau Lestari | Kukusan, Beji | Terverifikasi | Jemput, Antar | Beji, Pancoran Mas, Sukmajaya |
| `daurjaya@reloop.test` | Andi Wijaya | CV Daur Jaya | Depok Jaya, Pancoran Mas | Terverifikasi | Jemput, Antar | Pancoran Mas, Beji |
| `berkah@reloop.test` | Rudi Hartono | Lapak Berkah Sukmajaya | Mekarjaya, Sukmajaya | Terverifikasi | Antar | Sukmajaya |
| `kertasbogor@reloop.test` | Dewi Kartika | Pengepul Kertas Bogor Tengah | Pabaton, Bogor Tengah | Terverifikasi | Jemput | Bogor Tengah, Bogor Utara, Bogor Selatan |
| `pengepul@reloop.test` | Demo Pengepul | Bank Sampah Demo Beji | Beji, Beji | **Menunggu** | Jemput, Antar | Beji |
| `cibinongbersih@reloop.test` | Bambang Saputra | Bank Sampah Cibinong Bersih | Nanggewer, Cibinong | **Menunggu** | Jemput | Cibinong |

Mitra yang statusnya **menunggu** belum muncul di pencarian pengguna. Verifikasi dulu lewat akun admin di menu **Akun → Kelola mitra pengepul**.

Harga per kg dan jam operasional tiap mitra ada di [docs/DataDemoPengepul.md](../docs/DataDemoPengepul.md).

## Akun mana untuk skenario apa

| Skenario | Masuk sebagai |
|---|---|
| Jual beli barang (chat, tawar, checkout, bayar Midtrans) | `pembeli@reloop.test` dan `penjual@reloop.test` di dua browser |
| Cari pengepul dari Beji | `pembeli@reloop.test`. Yang muncul Hijau Lestari dan CV Daur Jaya |
| Setor sampah sampai dibayar | `pembeli@reloop.test` (penyetor) dan akun pengepul tujuan, misalnya `hijaulestari@reloop.test` |
| Verifikasi mitra | `admin@reloop.test`, lalu verifikasi Bank Sampah Demo Beji atau Cibinong Bersih |
| Moderasi laporan | Buat laporan dari akun pengguna, lalu tinjau dengan `admin@reloop.test` |
| Pencarian kosong (empty state) | Pengguna yang lokasinya di Cibinong, karena di sana hanya ada mitra menunggu |
