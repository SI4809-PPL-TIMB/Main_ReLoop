# Pengujian 8.2 · Data Simulasi Pengepul (PPLTIMB-149)

Skenario uji untuk seeder data demo dan perintah `demo:reset`.

## Persiapan

- Gunakan database lokal. `demo:reset` **menghapus semua data**, jadi jangan dijalankan di database yang datanya masih dipakai.
- Akun demo memakai kata sandi `password`.

## Skenario

| No | Langkah | Hasil yang diharapkan | Hasil |
|----|---------|-----------------------|-------|
| 1 | Jalankan `php artisan migrate --seed` | Ada 6 mitra contoh: 4 terverifikasi dan 2 menunggu | |
| 2 | Periksa data tiap mitra contoh | Lapak, area, harga, jam, dan layanan terisi; harga hanya untuk kategori daur ulang | |
| 3 | Masuk sebagai `daurjaya@reloop.test` | Diarahkan ke Pengaturan Mitra dan datanya tampil | |
| 4 | Masuk sebagai admin, buka daftar mitra, saring status Menunggu | Hanya mitra yang menunggu verifikasi yang tampil | |
| 5 | Masuk sebagai `pembeli@reloop.test`, buka Beranda | Pengepul terverifikasi yang melayani Beji tampil; yang masih menunggu tidak | |
| 6 | Pengguna di daerah tanpa mitra terverifikasi membuka Beranda | Tampil pesan "Belum ada pengepul di daerahmu" | |
| 7 | Ubah harga atau jam mitra, lalu jalankan `php artisan db:seed` lagi | Perubahan tidak tertimpa dan mitra tidak dobel | |
| 8 | Jalankan `php artisan demo:reset`, jawab `no` | Dibatalkan, data tidak berubah | |
| 9 | Jalankan `php artisan demo:reset`, jawab `yes` | Data kembali ke kondisi awal | |
| 10 | Unggah foto, lalu jalankan `php artisan demo:reset --force` | Berjalan tanpa konfirmasi, foto unggahan dan avatar terhapus | |

## Tes otomatis

```bash
php artisan test --filter="MitraPengepulSeederTest|DemoResetTest"
```
