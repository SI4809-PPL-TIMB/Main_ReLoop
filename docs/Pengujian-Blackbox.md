# Pengujian Black-Box ReLoop (Bab 7 Laporan Akhir)

Dokumen ini adalah kerangka tabel pengujian yang sama dengan **Bab 7 Laporan Akhir, Tabel 33 sampai Tabel 37**. Isi kolom No, Fitur, Type, Test Case, dan Expected Result mengikuti laporan. Kolom **Status** dan **Evidence** sengaja kosong dan diisi oleh yang menjalankan pengujian.

## Cara mengisi

- Jalankan di aplikasi **production** (https://si4809-reloop.laravel.cloud/) dengan akun demo. Pembayaran memakai Midtrans Sandbox.
- **Status**: tulis `Pass` bila hasil sesuai Expected Result, `Fail` bila tidak.
- **Evidence**: screenshot per baris, disimpan di `docs/bukti-12.1/` dengan nama `T<tabel>-<no>-<type>.png`, misalnya `T35-03-negatif.png`. Tulis nama file di kolom ini.
- Satu baris Fail dicatat sebagai bug di **card fitur asal** di Jira, bukan card baru.
- Hasil PHPUnit di laptop (`Lulus (otomatis)` pada dokumen Pengujian-8.1, 8.2, 10.3) **bukan** hasil production, jadi tidak boleh diisi sebagai Pass di sini.
- Baris tambahan boleh dibuat, terutama Negatif untuk fitur yang baru punya satu Positif. Tandai baris tambahan dengan `(+)` di kolom No agar mudah dibedakan dari baris laporan.

## Prasyarat sebelum menguji

- Migration di production sudah dijalankan (tanpa itu `/beranda`, `/pengepul`, `/aktivitas`, `/profil` error 500).
- Akun demo tersedia dan bisa login (kata sandi `password`): `pembeli@reloop.test`, `penjual@reloop.test`, `pengepul@reloop.test`, `admin@reloop.test`.
- Mitra pengepul demo ada dan berstatus Terverifikasi.

## Tabel 33. Hasil Pengujian Fitur Umum

| No | Fitur | Type | Test Case | Expected Result | Status | Evidence |
|---|---|---|---|---|---|---|
| 1 | Registrasi | Positif | Mendaftar dengan data lengkap dan kode OTP yang benar | Akun terbuat dan pengguna masuk ke beranda | | |
| 1 | Registrasi | Negatif | Mendaftar dengan email yang sudah terdaftar | Sistem menolak dan menampilkan pesan bahwa email sudah digunakan | | |
| 2 | Login | Positif | Masuk dengan email dan kata sandi yang benar | Pengguna masuk ke halaman sesuai perannya | | |
| 2 | Login | Negatif | Masuk dengan kata sandi yang salah | Sistem menolak dan menampilkan pesan kesalahan | | |
| 3 | Notifikasi | Positif | Penjual menerima tawaran baru | Notifikasi muncul dan jumlah belum dibaca bertambah | | |
| 4 | PWA | Positif | Memasang aplikasi dari Chrome Android | Aplikasi terpasang dan dapat dibuka dalam mode standalone | | |

## Tabel 34. Hasil Pengujian Fitur Marketplace

| No | Fitur | Type | Test Case | Expected Result | Status | Evidence |
|---|---|---|---|---|---|---|
| 1 | Kategorisasi | Positif | Memilih kategori bertipe Daur Ulang saat menjual | Sistem mengarahkan ke daftar mitra pengepul | | |
| 2 | Pasang barang | Positif | Memasang barang dengan isian lengkap dan foto valid | Barang tersimpan berstatus Aktif dan muncul di pencarian | | |
| 2 | Pasang barang | Negatif | Memasang barang tanpa mengisi harga | Sistem menolak dan menandai kolom yang kosong | | |
| 3 | Cari barang | Positif | Mencari barang dengan kata kunci, kategori, dan wilayah | Hanya barang yang sesuai filter yang tampil | | |
| 4 | Chat dan tawar | Positif | Pembeli mengajukan tawaran dan penjual menerimanya | Harga tawaran menjadi harga checkout | | |
| 5 | Checkout | Positif | Membayar pesanan melalui Midtrans sandbox | Pesanan berstatus Dibayar dan barang berstatus Dipesan | | |
| 5 | Checkout | Negatif | Checkout barang yang sedang dipesan pembeli lain | Sistem menolak checkout | | |
| 6 | Kelola pesanan | Positif | Penjual menandai pesanan diserahkan, lalu pembeli mengonfirmasi penerimaan | Pesanan berstatus Selesai dan dana dicairkan setelah dipotong komisi | | |
| 7 | Rating | Positif | Memberi rating pada pesanan yang sudah selesai | Rating tersimpan dan tampil di profil penjual | | |

## Tabel 35. Hasil Pengujian Fitur Daur Ulang

| No | Fitur | Type | Test Case | Expected Result | Status | Evidence |
|---|---|---|---|---|---|---|
| 1 | Mitra pengepul | Positif | Admin menyetujui pendaftaran mitra | Mitra berstatus Terverifikasi dan dapat dicari | | |
| 2 | Cari mitra | Positif | Mencari mitra berdasarkan wilayah dan jenis sampah | Hanya mitra terverifikasi yang sesuai filter yang tampil | | |
| 3 | Order setor | Negatif | Membuat order dari alamat di luar area layanan mitra | Opsi Jemput nonaktif, hanya Antar Sendiri yang dapat dipilih | | |
| 4 | Proses setor | Positif | Mitra memasukkan berat aktual | Nilai bayar sama dengan berat aktual dikali harga per kg yang terkunci | | |
| 5 | Pembayaran setoran | Positif | Mitra membayar setoran, lalu penyetor mengonfirmasi | Order setor berstatus Selesai dan masuk ke riwayat setoran | | |

## Tabel 36. Hasil Pengujian Fitur Gamifikasi

| No | Fitur | Type | Test Case | Expected Result | Status | Evidence |
|---|---|---|---|---|---|---|
| 1 | Streak | Positif | Menyelesaikan aktivitas sah pada dua hari berturut-turut | Streak bertambah satu setiap hari | | |
| 1 | Streak | Negatif | Tidak ada aktivitas sah selama satu hari | Streak kembali ke nol | | |
| 2 | Badge | Positif | Menyelesaikan setoran pertama | Badge setoran pertama muncul di profil | | |

## Tabel 37. Hasil Pengujian Fitur Admin

| No | Fitur | Type | Test Case | Expected Result | Status | Evidence |
|---|---|---|---|---|---|---|
| 1 | Lapor dan moderasi | Positif | Admin memutuskan dana dikembalikan pada pesanan yang disengketakan | Pesanan berstatus Dikembalikan dan kedua pihak menerima notifikasi | | |
| 2 | Dashboard admin | Positif | Admin mengekspor laporan dengan filter rentang tanggal | File CSV terunduh sesuai rentang tanggal | | |
| 3 | Hak akses | Negatif | Pengguna biasa membuka halaman admin | Sistem menolak akses | | |
| 4 | Kelola data master | Positif | Admin menambah kategori baru bertipe Daur Ulang | Kategori baru tampil di pilihan kategori saat menjual | | |

## Pembagian penguji

| Tabel | Penguji | Catatan |
|---|---|---|
| 33 Umum | | PWA butuh Android fisik |
| 34 Marketplace | | Butuh dua akun (pembeli dan penjual) dan Midtrans Sandbox |
| 35 Daur Ulang | | Butuh akun admin, pengepul, dan penyetor |
| 36 Gamifikasi | | Streak dua hari berturut-turut butuh uji di dua hari berbeda |
| 37 Admin | | Butuh akun admin yang valid |
