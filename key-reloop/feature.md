# Fitur — ReLoop

ReLoop adalah aplikasi web mobile-first untuk dua kebutuhan:

1. **Jual beli barang bekas** antar warga (preloved).
2. **Setor sampah daur ulang** ke mitra pengepul terdekat dan dibayar sesuai berat.

Ada tiga peran: **Pengguna**, **Mitra Pengepul**, dan **Admin**. Peran disimpan di `users.role` dan dijaga middleware `peran`.

Status per Sprint 2 (6 Des 2026). Nomor di kolom kanan adalah nomor story Jira (PPLTIMB).

## 1. Akun dan profil (semua peran)

| Fitur | Keterangan | Story |
|---|---|---|
| Daftar akun | Nama, email/HP, kata sandi, setuju syarat & privasi | 1.x |
| Verifikasi OTP | Kode 5 digit dikirim ke email, berlaku 5 menit, ada kirim ulang | 1.x |
| Masuk / keluar | Dibatasi percobaan (throttle). Setelah masuk diarahkan ke beranda sesuai peran | 1.x |
| Lupa kata sandi | Kirim kode, verifikasi, atur ulang sandi | 1.x |
| Profil | Ubah nama dan bio, unggah/hapus foto profil | 2.x |
| Lokasi | Pilih provinsi → kabupaten → kecamatan → kelurahan, atau pakai GPS, plus patokan | 2.x |

## 2. Pengguna — jual beli barang bekas

| Fitur | Keterangan | Story |
|---|---|---|
| Pilih alur | Setelah memilih kategori, pengguna diarahkan ke "jual barang" (bekas) atau "setor ke pengepul" (daur ulang) | 3.x |
| Pasang barang | Judul, deskripsi, harga, bisa nego, kondisi, detail (bahan, ukuran, lama pakai, jumlah), hingga 5 foto | 3.x |
| Barang saya | Daftar listing sendiri: ubah, hapus, tandai terjual | 3.x |
| Beranda & cari | Barang terbaru di sekitar, pencarian dengan filter kategori | 4.x |
| Detail barang & profil penjual | Foto, info barang, rating dan barang lain dari penjual | 4.x |
| Chat | Ruang chat per barang antara pembeli dan penjual (diperbarui tiap 2 detik) | 5.x |
| Tawar-menawar | Pembeli mengajukan harga, penjual terima/tolak. Tawaran kedaluwarsa setelah 24 jam | 5.x |
| Checkout | Pilih COD, ambil sendiri, atau kirim. Harga dari listing atau tawaran yang diterima | 6.x / 7.x |
| Pembayaran Midtrans | Snap sandbox: QRIS, virtual account, e-wallet. Komisi platform 3%. Status diperbarui lewat webhook | 7.1 |
| Otomatisasi pesanan | Pesanan belum dibayar batal otomatis setelah 24 jam. Pesanan diserahkan selesai otomatis setelah 3 hari tanpa komplain | 7.2 |
| Serah terima | Penjual menandai diserahkan, pembeli menandai diterima | 7.x |
| Ulasan | Rating dan ulasan setelah pesanan selesai | 7.x |

## 3. Pengguna — setor sampah daur ulang

| Fitur | Keterangan | Story |
|---|---|---|
| Pengepul terdekat | Daftar mitra terverifikasi yang melayani kecamatan pengguna, dengan harga, jam buka, dan layanan | 8.3 |
| Buat order setor | Pilih jenis sampah, perkiraan berat, metode **Jemput** atau **Antar Sendiri**, alamat/patokan, catatan. Estimasi pendapatan dihitung otomatis | 9.1 |
| Detail & batal order | Lihat progres (menunggu → diterima → ditimbang → selesai). Bisa batal selama masih menunggu | 9.1 |
| Konfirmasi pembayaran | Setelah mitra membayar, pengguna menekan "Uang Sudah Diterima" dan order selesai | 9.3 |
| Aktivitas | Riwayat aktivitas jual beli dan setoran | 10.x |

## 4. Mitra pengepul

| Fitur | Keterangan | Story |
|---|---|---|
| Pengaturan mitra | Atur layanan (jemput/antar), area kecamatan, harga per kg per jenis sampah, jam operasional per hari | 8.1 |
| Dashboard order setor | Daftar order masuk per status | 9.2 |
| Proses order | Terima atau tolak (dengan alasan), atur jadwal jemput | 9.2 |
| Timbang | Input berat aktual, metode bayar (tunai/transfer), catatan. Nilai bayar = berat aktual × harga per kg terkunci | 9.2 |
| Bayar setoran | Tunai langsung tercatat. Transfer lewat Midtrans Snap sandbox. Nilai bayar terkunci setelah dibayar | 9.3 |

## 5. Admin

| Fitur | Keterangan | Story |
|---|---|---|
| Kelola mitra pengepul | Tambah mitra sekaligus akunnya, ubah, hapus (akun kembali jadi pengguna biasa), cari dan filter status | 8.1 |
| Verifikasi mitra | Terverifikasi / ditolak (wajib alasan) / kembalikan ke menunggu. Mitra diberi notifikasi | 8.1 |
| Moderasi & sengketa | Tinjau laporan: nonaktifkan barang, nonaktifkan akun, putuskan sengketa (cairkan ke penjual / refund pembeli), atau abaikan | 11.1 |
| Aturan streak | Pilih aktivitas yang dihitung streak dan jumlah hari per level | 10.x |

## 6. Fitur pendukung

| Fitur | Keterangan | Story |
|---|---|---|
| Notifikasi | Lonceng dengan jumlah belum dibaca, halaman notifikasi, tandai dibaca. Dikirim untuk tawaran, pesanan, pembayaran, order setor, verifikasi mitra, dan hasil laporan | 11.2 |
| Laporan | Pengguna bisa melaporkan barang, akun, atau pesanan, lalu melihat status laporannya | 11.1 |
| Streak harian | Hari aktif dihitung dari pasang barang, pesanan selesai, dan setoran selesai. Naik level tiap N hari | 10.x |
| Data demo | Seeder mitra pengepul dan perintah `php artisan demo:reset` untuk mengembalikan data demo | 8.2 |

## Belum dibuat

Menu di halaman Akun yang masih mengarah ke `#`:

- Pesanan saya
- Riwayat setoran dan rating setoran (rencana 9.4)
- Jadi pengepul mitra (pendaftaran mandiri)
- Bantuan, Syarat & privasi (dari menu akun)

Statistik setoran untuk admin direncanakan di 11.3.
