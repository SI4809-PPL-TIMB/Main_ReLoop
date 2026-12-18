# Pengujian Black-Box ReLoop (Bab 7 Laporan Akhir)

Dokumen ini melengkapi **27 baris asli Tabel 33–37** pada Bab 7 dan menambahkan skenario bertanda **(+)**. Kolom Status hanya diisi berdasarkan eksekusi aktual. Delapan baris manual tetap kosong karena menjadi pekerjaan tim dan dikecualikan dari eksekusi agen sesuai arahan terakhir.

## Metode dan lingkungan pengujian

Pengujian menggunakan metode black-box: langkah pengguna dan keluarannya dibandingkan dengan expected result. **Baris otomatis diuji di lingkungan lokal**, menggunakan Laravel Dusk untuk interaksi Chrome dan PHPUnit untuk perubahan tanggal streak. Hasil lokal bukan hasil production. Pemeriksaan production T01–T23 sebelumnya disimpan sebagai riwayat terpisah di [Pengujian-12.1.md](Pengujian-12.1.md).

- Dusk: Laravel Dusk 8.9.0, PHP 8.3.33, Chrome 153.0.8010.48, server http://127.0.0.1:8187, SQLite khusus database/dusk.sqlite.
- PHPUnit: PHPUnit 11.5.57, SQLite :memory:, tanggal dikendalikan dengan travelTo dalam proses yang sama dengan aplikasi tes.
- Data: fixture lokal baru per skenario. Sesi Chrome dipisahkan per skenario, banner pemasangan ditutup melalui tombol UI, dan animasi ditunggu sebelum interaksi. Server Dusk dilarang mengarah ke production oleh pemeriksaan target sebelum migration.
- Waktu pelaksanaan: 15 Desember 2026. Tanggal simulasi streak ditulis sebagai tanggal aplikasi tes, bukan tanggal kegiatan pengguna nyata.
- Evidence berupa screenshot per baris. Untuk streak, screenshot dirender oleh Dusk dari respons HTTP nyata hasil PHPUnit yang sudah lulus, dengan JavaScript halaman dimatikan. Itu bukan klaim bahwa Carbon mengubah waktu proses server Dusk.

Cara menjalankan tersedia di [tests/Browser/README.md](../tests/Browser/README.md). Kode fitur aplikasi tidak diubah; perubahan kode hanya dependensi/configuration pengujian dan kode tes.

## Tabel 33. Hasil Pengujian Fitur Umum

Sumber: skenario Bab 7 laporan akhir dan hasil eksekusi pengujian.

| No | Fitur | Type | Test Case | Expected Result | Status | Evidence |
|---|---|---|---|---|---|---|
| 1 | Registrasi | Positif | Mendaftar dengan data lengkap dan kode OTP yang benar | Akun terbuat dan pengguna masuk ke beranda |  |  |
| 1 | Registrasi | Negatif | Buka Daftar; isi nama, email akun uji yang sudah ada, sandi valid, dan persetujuan syarat; klik Lanjut. | Sistem menolak dan menampilkan pesan bahwa email sudah digunakan | Pass | [T33-01-negatif.png](bukti-12.1/T33-01-negatif.png) |
| 2 | Login | Positif | Buka Masuk; isi email dan sandi akun pembeli uji; klik Masuk; periksa halaman profil dan nama akun. | Pengguna masuk ke halaman sesuai perannya | Pass | [T33-02-positif.png](bukti-12.1/T33-02-positif.png) |
| 2 | Login | Negatif | Buka Masuk; isi email pembeli uji dan sandi yang salah; klik Masuk; periksa pesan kesalahan dan sandi yang dikosongkan. | Sistem menolak dan menampilkan pesan kesalahan | Pass | [T33-02-negatif.png](bukti-12.1/T33-02-negatif.png) |
| 3 | Notifikasi | Positif | Sebagai pembeli, ajukan tawaran Rp80.000 pada barang uji Rp100.000; masuk sebagai penjual; buka beranda dan Notifikasi. | Notifikasi muncul dan jumlah belum dibaca bertambah | Pass | [T33-03-positif.png](bukti-12.1/T33-03-positif.png) |
| 4 | PWA | Positif | Memasang aplikasi dari Chrome Android | Aplikasi terpasang dan dapat dibuka dalam mode standalone |  |  |
| 3 (+) | Notifikasi | Negatif | Masuk sebagai penjual; coba membuka notifikasi milik pembeli melalui alamat langsung. | Akses ditolak 403, isi notifikasi tidak terlihat dan status baca pemilik tidak berubah. | Pass | [T33-03-negatif.png](bukti-12.1/T33-03-negatif.png) |

## Tabel 34. Hasil Pengujian Fitur Marketplace

Sumber: skenario Bab 7 laporan akhir dan hasil eksekusi pengujian.

| No | Fitur | Type | Test Case | Expected Result | Status | Evidence |
|---|---|---|---|---|---|---|
| 1 | Kategorisasi | Positif | Masuk sebagai pembeli; buka Pilih Kategori; pilih Daur Ulang; klik Lanjut ke Mitra Pengepul. | Sistem mengarahkan ke daftar mitra pengepul | Pass | [T34-01-positif.png](bukti-12.1/T34-01-positif.png) |
| 2 | Pasang barang | Positif | Masuk sebagai penjual; buka Pasang Barang; pilih foto galeri, kategori Perabot, judul, deskripsi, harga dan kondisi; klik Pasang Sekarang; cari judulnya. | Barang tersimpan berstatus Aktif dan muncul di pencarian | Pass | [T34-02-positif.png](bukti-12.1/T34-02-positif.png) |
| 2 | Pasang barang | Negatif | Buka Pasang Barang; isi foto, kategori, judul dan deskripsi, tetapi kosongkan harga; klik Lanjut; periksa pesan harga wajib. | Sistem menolak dan menandai kolom yang kosong | Pass | [T34-02-negatif.png](bukti-12.1/T34-02-negatif.png) |
| 3 | Cari barang | Positif | Masuk sebagai pembeli; buka pencarian dengan kata UJI Kursi, kategori Perabot dan kelurahan fixture; bandingkan dengan barang kategori/wilayah lain. | Hanya barang yang sesuai filter yang tampil | Pass | [T34-03-positif.png](bukti-12.1/T34-03-positif.png) |
| 4 | Chat dan tawar | Positif | Pembeli menawarkan Rp80.000 pada barang Rp100.000; penjual menerima; pembeli membuka checkout tanpa membayar; periksa harga Rp80.000. | Harga tawaran menjadi harga checkout | Pass | [T34-04-positif.png](bukti-12.1/T34-04-positif.png) |
| 5 | Checkout | Positif | Membayar pesanan melalui Midtrans sandbox | Pesanan berstatus Dibayar dan barang berstatus Dipesan |  |  |
| 5 | Checkout | Negatif | Masuk sebagai pembeli lain; buka checkout barang fixture berstatus Dipesan; periksa penolakan dan pastikan pesanan baru tidak dibuat. | Sistem menolak checkout | Pass | [T34-05-negatif.png](bukti-12.1/T34-05-negatif.png) |
| 6 | Kelola pesanan | Positif | Penjual menandai pesanan diserahkan, lalu pembeli mengonfirmasi penerimaan | Pesanan berstatus Selesai dan dana dicairkan setelah dipotong komisi |  |  |
| 7 | Rating | Positif | Memberi rating pada pesanan yang sudah selesai | Rating tersimpan dan tampil di profil penjual |  |  |
| 4 (+) | Chat dan tawar | Negatif | Pembeli membuka dialog Tawar; isi 0; klik Kirim tawaran. | Pesan validasi tampil dan tawaran tidak tersimpan. | Pass | [T34-04-negatif.png](bukti-12.1/T34-04-negatif.png) |
| 6 (+) | Kelola pesanan | Negatif | Penjual membuka pesanan fixture yang belum dibayar; periksa ketersediaan tindakan penyerahan. | Tindakan penyerahan belum tersedia dan status tetap Menunggu pembayaran. | Pass | [T34-06-negatif.png](bukti-12.1/T34-06-negatif.png) |
| 7 (+) | Rating | Negatif | Pembeli membuka alamat formulir ulasan untuk pesanan fixture yang belum selesai. | Diarahkan kembali ke detail pesanan; formulir rating tidak tersedia dan ulasan tidak tersimpan. | Pass | [T34-07-negatif.png](bukti-12.1/T34-07-negatif.png) |

## Tabel 35. Hasil Pengujian Fitur Daur Ulang

Sumber: skenario Bab 7 laporan akhir dan hasil eksekusi pengujian.

| No | Fitur | Type | Test Case | Expected Result | Status | Evidence |
|---|---|---|---|---|---|---|
| 1 | Mitra pengepul | Positif | Admin membuka mitra uji berstatus Menunggu; klik Verifikasi; pembeli membuka daftar pengepul dan mencari mitra tersebut. | Mitra berstatus Terverifikasi dan dapat dicari | Pass | [T35-01-positif.png](bukti-12.1/T35-01-positif.png) |
| 2 | Cari mitra | Positif | Pembeli membuka daftar pengepul dengan wilayah kecamatan fixture dan jenis Plastik; periksa mitra terverifikasi dan harga, serta tidak munculnya mitra belum disetujui. | Hanya mitra terverifikasi yang sesuai filter yang tampil | Pass | [T35-02-positif.png](bukti-12.1/T35-02-positif.png) |
| 3 | Order setor | Negatif | Gunakan pembeli beralamat di luar area mitra; buka form setor; periksa Jemput tidak tersedia dan Antar Sendiri tersedia. | Opsi Jemput nonaktif, hanya Antar Sendiri yang dapat dipilih | Pass | [T35-03-negatif.png](bukti-12.1/T35-03-negatif.png) |
| 4 | Proses setor | Positif | Pengepul membuka order diterima dengan harga terkunci Rp3.500/kg; harga layanan fixture sudah diubah menjadi Rp12.000/kg; isi berat aktual 2,5 kg dan simpan; periksa Rp8.750. | Nilai bayar sama dengan berat aktual dikali harga per kg yang terkunci | Pass | [T35-04-positif.png](bukti-12.1/T35-04-positif.png) |
| 5 | Pembayaran setoran | Positif | Mitra membayar setoran, lalu penyetor mengonfirmasi | Order setor berstatus Selesai dan masuk ke riwayat setoran |  |  |
| 4 (+) | Proses setor | Negatif | Pengepul membuka order diterima; isi berat aktual 0; coba simpan timbangan. | Validasi berat menolak nilai 0; berat aktual belum tersimpan dan status tetap Diterima. | Pass | [T35-04-negatif.png](bukti-12.1/T35-04-negatif.png) |

## Tabel 36. Hasil Pengujian Fitur Gamifikasi

Sumber: skenario Bab 7 laporan akhir dan hasil eksekusi pengujian.

| No | Fitur | Type | Test Case | Expected Result | Status | Evidence |
|---|---|---|---|---|---|---|
| 1 | Streak | Positif | Catat aktivitas sah pada 14 Desember; majukan waktu tes ke 15 Desember; catat aktivitas sah lagi; periksa streak dan halaman streak. | Streak bertambah satu setiap hari | Pass | [T36-01-positif.png](bukti-12.1/T36-01-positif.png) |
| 1 | Streak | Negatif | Catat aktivitas pada 14 Desember; lewati 15 Desember tanpa aktivitas; majukan waktu tes ke 16 Desember dan jalankan reset streak. | Streak kembali ke nol | Pass | [T36-01-negatif.png](bukti-12.1/T36-01-negatif.png) |
| 2 | Badge | Positif | Menyelesaikan setoran pertama | Badge setoran pertama muncul di profil |  |  |
| 1 (+) | Streak 7 hari | Positif | Majukan tanggal tes selama tujuh hari berturut-turut dan catat satu aktivitas sah setiap hari. | Streak bernilai 7 dan terdapat tujuh hari aktivitas unik. | Pass | [T36-01-tambahan-7hari.png](bukti-12.1/T36-01-tambahan-7hari.png) |
| 1 (+) | Streak sehari | Negatif | Catat dua aktivitas sah pada tanggal yang sama. | Streak tetap 1; hari aktivitas tidak dihitung dua kali. | Pass | [T36-01-tambahan-duplikat.png](bukti-12.1/T36-01-tambahan-duplikat.png) |
| 2 (+) | Badge setelah streak putus | Negatif | Peroleh badge streak fixture; lewati satu hari aktivitas; jalankan reset streak. | Streak menjadi 0, tetapi badge yang sudah diperoleh tetap tersimpan. Ini bukan uji manual badge setoran pertama. | Pass | [T36-02-tambahan-tetap.png](bukti-12.1/T36-02-tambahan-tetap.png) |

## Tabel 37. Hasil Pengujian Fitur Admin

Sumber: skenario Bab 7 laporan akhir dan hasil eksekusi pengujian.

| No | Fitur | Type | Test Case | Expected Result | Status | Evidence |
|---|---|---|---|---|---|---|
| 1 | Lapor dan moderasi | Positif | Admin memutuskan dana dikembalikan pada pesanan yang disengketakan | Pesanan berstatus Dikembalikan dan kedua pihak menerima notifikasi |  |  |
| 2 | Dashboard admin | Positif | Admin membuka dashboard dengan rentang kemarin–hari ini; klik Ekspor CSV; buka berkas hasil dan pastikan hanya pesanan fixture dalam rentang yang tercantum. | File CSV terunduh sesuai rentang tanggal | Pass | [T37-02-positif.png](bukti-12.1/T37-02-positif.png) |
| 3 | Hak akses | Negatif | Masuk sebagai pengguna biasa; buka alamat Dashboard Admin secara langsung; periksa akses ditolak. | Sistem menolak akses | Pass | [T37-03-negatif.png](bukti-12.1/T37-03-negatif.png) |
| 4 | Kelola data master | Positif | Masuk sebagai admin; buka profil dan cari menu pengelolaan kategori; lanjutkan penambahan kategori Daur Ulang bila alurnya tersedia. | Kategori baru tampil di pilihan kategori saat menjual | Fail | [T37-04-positif.png](bukti-12.1/T37-04-positif.png) |
| 2 (+) | Dashboard admin | Negatif | Admin membuka dashboard dengan tanggal akhir lebih awal daripada tanggal awal. | Validasi menolak rentang dan menampilkan pesan kesalahan. | Pass | [T37-02-negatif.png](bukti-12.1/T37-02-negatif.png) |

## Ringkasan hasil

| Cakupan | Pass | Fail | Belum dieksekusi / manual |
|---|---|---|---|
| 19 baris otomatis dari 27 baris asli | 18 | 1 | 0 |
| 8 baris manual asli | 0 | 0 | 8 |
| 9 skenario tambahan (+) | 9 | 0 | 0 |

Rincian mesin eksekusi: **23 skenario Dusk (22 Pass, 1 Fail)** dan **5 skenario PHPUnit (5 Pass, 0 Fail)**. Dua dari lima PHPUnit adalah baris asli streak; tiga lainnya skenario tambahan. Perintah renderer screenshot merupakan langkah pembuatan evidence, bukan skenario fitur tambahan. Hasil ini tidak menyatakan seluruh 27 baris sudah lulus.

## Temuan aktual dan batas hasil

- **T37-04 Positif — Kelola data master: Fail.** Profil admin tidak menyediakan tautan/alur pengelolaan kategori, dan routing main belum memuat endpoint CRUD kategori admin. Skenario penambahan kategori baru yang diminta laporan tidak dapat dituntaskan. Konfirmasikan cakupan dengan pemilik fitur kategori/data master; jangan menambahkan fitur hanya untuk meluluskan pengujian. Bukti: screenshot baris T37-04.
- Foto demo lokal dapat dimuat dari aset repo dan upload foto lokal diperiksa pada T34-02. Ini tidak membuktikan record foto atau aset deployment production sudah benar. Temuan placeholder production tetap memerlukan pemeriksaan data deployment, bukan otomatis bug accessor.
- Pencarian kombinasi kata/kategori/wilayah diperiksa melalui parameter filter pada URL di Chrome; tidak semua langkah dialog pemilihan wilayah diuji. Login positif pada baris asli memakai form pembeli; loginAs pada skenario fitur lain hanya menyiapkan peran, bukan membuktikan form login semua peran.
- Skenario negatif pesanan/rating memakai fixture lokal belum dibayar. Itu tidak menjalankan atau meluluskan delapan alur manual tim. Tidak ada permintaan pembayaran Midtrans atau akses database production dari suite ini.
- Berkas hasil terstruktur: [hasil-pengujian-bab7.json](hasil-pengujian-bab7.json). Log akhir Dusk: [hasil-pengujian-dusk.txt](hasil-pengujian-dusk.txt); PHPUnit: [hasil-pengujian-phpunit.txt](hasil-pengujian-phpunit.txt).

## Riwayat production yang dipetakan

| Hasil lama | Baris terkait | Pemaknaan |
|---|---|---|
| T02, T03 | Login Negatif Tabel 33 | Bukti pendukung production; hasil lokal Dusk di atas dicatat sebagai hasil yang berbeda lingkungan. |
| T01 | Login Positif Tabel 33 | Autentikasi berhasil tetapi profil production 500; bukan Pass alur login sampai halaman tujuan. |
| T04–T12 | Marketplace Tabel 34 | Pemeriksaan parsial pencarian/detail/foto/checkout, bukan bukti pembayaran selesai. |
| T13, T14 | Hak akses Tabel 37 | Mendukung penolakan akses production pada halaman yang diperiksa. |
| T15, T16 | Daur Ulang dan Admin | Temuan migration production dan hambatan akun admin; jangan menganggap fungsi terkait sudah diuji penuh. |
| T17 | Chat dan tawar Tabel 34 | Pesan antar dua akun terbukti; penerimaan tawaran sampai harga checkout baru dibuktikan di Dusk lokal. |
| T18–T22 | PWA Tabel 33 dan pendukung PWA | Manifest, service worker, offline dan cache desktop; tidak membuktikan pemasangan Chrome Android. Baris asli Android tetap kosong. |
| T23 | Pendukung autentikasi | Logout endpoint production diperiksa; bukan skenario pemasangan atau pembayaran. |

## Pembagian penguji

| Bagian | Penanggung jawab / metode | Status pembagian |
|---|---|---|
| 17 baris asli yang bisa diotomasi di browser | Otomasi tugas Laula — Laravel Dusk | Hasil dan evidence ada pada tabel di atas. |
| 2 baris asli streak | Otomasi tugas Laula — PHPUnit | Hasil lokal dan screenshot respons nyata tersedia. |
| 8 baris manual | Tim manual sesuai pembagian grup | Tidak dikerjakan agen; penugasan per orang mengikuti koordinasi tim. |

Baris manual tersebut: Registrasi Positif, PWA Android, Checkout Positif, Kelola pesanan Positif, Rating Positif, Pembayaran setoran Positif, Badge setoran pertama Positif, serta Lapor dan moderasi Positif. Tidak ada nama penguji, status Pass atau screenshot yang dikarang untuk kegiatan ini.

## Jira dan kesiapan review

Belum ada pembaruan Jira yang diklaim. Koneksi Atlassian belum tersedia pada sesi ini. Catat ketidaksesuaian lokal T37-04 pada card asal setelah cakupan/nomor card dikonfirmasi. Temuan production skema database yang belum lengkap dikelompokkan sebagai satu temuan; kebocoran debug dicatat terpisah ke PPLTIMB-185 (12.2); penyebab foto placeholder belum dipastikan. Rincian dan data uji production yang perlu dipulihkan pemilik production ada di dokumen riwayat.

UAT dan delapan baris manual di luar lingkup eksekusi otomatis ini. Regresi production setelah perbaikan belum dilakukan. Target penutupan prioritas tinggi sebelum 18 Desember 2026 tetap perlu ditindaklanjuti oleh tim; Pass lokal tidak menutup bug production.
