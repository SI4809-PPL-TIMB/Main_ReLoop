# Pengujian 10.3 · Badge dan Level (PPLTIMB-183)

Skenario uji pemberian badge otomatis, tampilannya untuk pengguna, dan pengaturan badge oleh admin.

## Persiapan

- Jalankan `php artisan migrate --seed` di lokal. Lima badge bawaan ikut dibuat oleh migration.
- Akun demo (kata sandi `password`): `admin@reloop.test`, `pembeli@reloop.test`.

## Skenario

| No | Peran | Langkah | Hasil yang diharapkan | Hasil |
|----|-------|---------|-----------------------|-------|
| 1 | Pengguna | Selesaikan satu order setor, lalu buka halaman Streak | Badge Setoran Pertama berstatus Didapat | Lulus (otomatis) |
| 2 | Pengguna | Buka halaman Akun | Level dan jumlah badge tampil | Lulus (otomatis) |
| 3 | Pengguna | Punya setoran yang selesai sebelum badge dibuat, lalu buka Akun | Badge tetap diberikan | Lulus (otomatis) |
| 4 | Pengguna | Penuhi syarat badge yang sama lebih dari sekali | Badge hanya tercatat satu kali | Lulus (otomatis) |
| 5 | Pengguna | Capai streak 7 hari, lalu biarkan streak putus | Badge Streak 7 tetap dimiliki | Lulus (otomatis) |
| 6 | Pengguna | Lakukan aktivitas yang tidak dihitung untuk streak | Aktivitasnya tetap dihitung untuk badge | Lulus (otomatis) |
| 7 | Admin | Tambah badge baru, lalu pengguna yang memenuhi syarat membuka Akun | Badge baru langsung diberikan | Lulus (otomatis) |
| 8 | Admin | Ubah syarat dan nonaktifkan badge yang sudah dimiliki | Pemiliknya tidak kehilangan badge; pengguna lain tidak melihatnya | Lulus (otomatis) |
| 9 | Admin | Hapus badge yang sudah dimiliki | Ditolak, disarankan dinonaktifkan | Lulus (otomatis) |
| 10 | Admin | Simpan badge dengan nama yang sudah ada atau target 0 | Pesan kesalahan tampil, badge tidak tersimpan | Lulus (otomatis) |
| 11 | Pengguna biasa | Buka halaman atur badge milik admin | Akses ditolak (403) | Lulus (otomatis) |

## Tes otomatis

```bash
php artisan test --filter=BadgeTest
```

## Hasil

Kolom "Lulus (otomatis)" berarti perilakunya diperiksa tes otomatis (PHPUnit), bukan dicoba manual di browser. Tampilan gambar dan tata letak badge tidak termasuk.
`BadgeTest`: 8 tes lulus, 0 gagal.
