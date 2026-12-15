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

