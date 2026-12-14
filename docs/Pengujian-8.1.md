# Pengujian 8.1 · Data Pengepul Mitra (PPLTIMB-147)

Skenario uji black-box untuk pengelolaan mitra oleh admin dan pengaturan layanan oleh pengepul.

## Persiapan

- Jalankan `php artisan migrate --seed` di lokal.
- Akun demo (kata sandi `password`): `admin@reloop.test`, `hijaulestari@reloop.test`, `pembeli@reloop.test`.

## Skenario

| No | Peran | Langkah | Hasil yang diharapkan | Hasil |
|----|-------|---------|-----------------------|-------|
| 1 | Tamu | Buka `/admin/mitra` | Diarahkan ke halaman masuk | |
| 2 | Pengguna biasa | Buka `/admin/mitra` | Akses ditolak (403) | |
| 3 | Admin | Buka Kelola mitra pengepul, cari nama usaha, saring per status | Daftar sesuai pencarian dan status; yang menunggu verifikasi di atas | |
| 4 | Admin | Tambah mitra dengan data lengkap | Mitra dan akun pengepul dibuat, status Menunggu verifikasi | |
| 5 | Admin | Tambah mitra dengan email yang sudah dipakai atau nomor HP salah | Pesan kesalahan tampil, data tidak tersimpan | |
| 6 | Admin | Pilih lokasi lapak: provinsi, kota, kecamatan, kelurahan | Tiap daftar terisi sesuai pilihan sebelumnya | |
| 7 | Admin | Ubah data mitra tanpa mengisi kata sandi | Data berubah, kata sandi lama tetap berlaku | |
| 8 | Admin | Tolak mitra tanpa alasan | Diminta mengisi alasan | |
| 9 | Admin | Verifikasi mitra, lalu cari sebagai pembeli di `/pengepul` | Mitra muncul di pencarian | |
| 10 | Admin | Hapus mitra | Mitra hilang, akunnya kembali jadi pengguna biasa | |
| 11 | Pengepul | Buka Pengaturan Mitra | Area hanya kecamatan di kota lapak dan yang sudah dipilih | |
| 12 | Pengepul | Simpan area, harga per kg, jam operasional, dan layanan | Pengaturan tersimpan dan tampil lagi saat dibuka | |
| 13 | Pengepul | Matikan Jemput dan Antar Sendiri, lalu simpan | Ditolak: minimal satu layanan | |
| 14 | Pengepul | Isi jam tutup lebih awal dari jam buka | Ditolak dengan pesan jam tutup harus setelah jam buka | |

## Tes otomatis

```bash
php artisan test --filter=MitraPengepulTest
```
