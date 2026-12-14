# Pengujian ReLoop — 12.1

Dokumen ini berisi hasil pemeriksaan awal, daftar tes, dan panduan UAT untuk membantu tim menyiapkan demo ReLoop.

## Hasil pemeriksaan awal

Pemeriksaan dilakukan pada **15 Desember 2026** di [situs production ReLoop](https://si4809-reloop.laravel.cloud/) menggunakan Chrome di Windows dan akun demo pembeli. Versi kode yang terpasang belum dipastikan.

| Yang diperiksa | Hasil | Keterangan |
|---|---|---|
| Masuk sebagai pembeli | Berhasil | Akun demo pembeli dapat masuk. |
| Akses admin sebagai pembeli (A04) | Lulus | Dashboard admin menolak akses dengan pesan 403. |
| Cari dan lihat barang (B01) | Sebagian | Katalog dan detail tampil. Pencarian melalui URL untuk “Kursi” menghasilkan dua barang yang sesuai. Filter dan foto belum diperiksa. |
| Daftar pengepul (S01) | Gagal — prioritas tinggi | Halaman `/pengepul` menampilkan error 500. Pesan error menyebut tabel `mitra_pengepul` tidak ditemukan, sehingga alur setor terhalang. |
| Penanganan error | Gagal — prioritas tinggi | Halaman error menampilkan informasi internal dan data sesi. Pemilik production perlu segera memeriksa pengaturan error dan menangani sesi yang terpapar. |
| Penawaran pemasangan PWA (P01) | Sebagian | Tombol dan banner pemasangan tampil. Pemasangan dan service worker belum diperiksa. |

**Tindak lanjut:** temuan belum dicatat di Jira dan belum diperbaiki. Jangan membagikan tangkapan layar error tanpa menyamarkan data sensitif. Pemilik fitur dan production perlu memeriksa penyebabnya sebelum mengubah database.

## Cara menggunakan daftar tes

Jalankan langkah di situs production dengan akun dan data uji. Bandingkan hasil di layar dengan hasil yang diharapkan. Pastikan pembayaran menggunakan Sandbox dan hindari mengubah data pengguna nyata.

- **Lulus:** seluruh langkah sesuai harapan.
- **Gagal:** hasil tidak sesuai; catat bug dan prioritasnya di Jira.
- **Sebagian:** baru sebagian langkah diperiksa; belum dianggap lulus.
- **Terhalang:** tidak dapat dilanjutkan karena masalah atau prasyarat tertentu.
- **Belum diuji:** belum ada pemeriksaan.

Catat tanggal, penguji, perangkat, browser, hasil aktual, dan bukti atau tautan Jira setiap kali tes dijalankan. Status berikut mencerminkan pemeriksaan awal saja.

## Daftar skenario pengujian

### Belanja

| No. | Yang dilakukan | Hasil yang diharapkan | Status |
|---|---|---|---|
| B01 | Masuk sebagai pembeli; cari dan filter barang, buka detail. | Hasil relevan dan detail, harga serta foto tampil. | Sebagian |
| B02 | Buka chat barang, kirim pesan dan ajukan tawaran; masuk sebagai penjual dan terima tawaran. | Pesan dan tawaran tampil pada kedua akun; respons tercatat. | Belum diuji |
| B03 | Checkout barang uji, pilih metode serah terima dan buat pesanan. | Ringkasan benar, pesanan menunggu pembayaran dan barang terkunci. | Belum diuji |
| B04 | Bayar pesanan melalui Sandbox dan simulator yang sesuai. | Snap tampil; setelah pembayaran berhasil, status berubah menjadi dibayar. | Belum diuji |
| B05 | Penjual tandai diserahkan; pembeli konfirmasi diterima dan beri ulasan. | Status selesai, barang terjual dan ulasan tersimpan. | Belum diuji |
| B06 | Coba checkout dengan data wajib kosong atau tidak valid. | Pesan validasi jelas dan pesanan tidak dibuat. | Belum diuji |

### Setor sampah

| No. | Yang dilakukan | Hasil yang diharapkan | Status |
|---|---|---|---|
| S01 | Sebagai penyetor, cari pengepul berdasarkan wilayah/jenis, buka detail. | Mitra terverifikasi yang sesuai tampil, detail dan harga terbaca. | Gagal |
| S02 | Buat setoran jemput dengan kategori dan perkiraan berat valid. | Nomor dan estimasi setoran tercatat sesuai data. | Belum diuji |
| S03 | Sebagai pengepul, terima order, jadwalkan dan masukkan berat aktual. | Status dan jadwal berubah; total sesuai berat aktual dan harga. | Belum diuji |
| S04 | Selesaikan pembayaran setoran dengan metode uji yang tersedia; penyetor konfirmasi dan beri rating. | Status selesai, riwayat dan rating tersimpan. | Belum diuji |
| S05 | Buat setoran antar sendiri dan coba input kosong/berat tidak valid. | Metode antar tercatat; input tidak valid ditolak dengan pesan jelas. | Belum diuji |

### Admin

| No. | Yang dilakukan | Hasil yang diharapkan | Status |
|---|---|---|---|
| A01 | Masuk sebagai admin dan buka dashboard serta filter statistik. | Dashboard dan data sesuai filter tampil tanpa error. | Belum diuji |
| A02 | Cari dan buka data mitra uji; ubah atau verifikasi hanya mitra uji. | Perubahan tersimpan dan status verifikasi terlihat sesuai. | Belum diuji |
| A03 | Buka laporan uji pada moderasi dan proses sesuai data uji. | Detail dan hasil tindakan tercatat dengan benar. | Belum diuji |
| A04 | Masuk sebagai pengguna biasa dan coba akses `/admin/dashboard`. | Akses ditolak; informasi admin tidak terbuka. | Lulus |

### PWA

| No. | Yang dilakukan | Hasil yang diharapkan | Status |
|---|---|---|---|
| P01 | Buka situs HTTPS di Chrome, periksa manifest dan service worker; pasang aplikasi. | Identitas dan ikon tampil, service worker aktif, aplikasi dapat dipasang. | Sebagian |
| P02 | Buka aplikasi terpasang di Android dari layar utama. | Aplikasi terbuka dalam tampilan standalone. | Belum diuji |
| P03 | Setelah membuka aplikasi saat online, putuskan koneksi dan navigasi/muat ulang; sambungkan kembali. | Halaman offline tampil; setelah online aplikasi dapat dimuat kembali. | Belum diuji |
| P04 | Di aplikasi Android terpasang, lakukan checkout dan pembayaran Sandbox dengan data uji. | Snap muncul dan status pembayaran diperbarui. | Belum diuji |
| P05 | Setelah membuka halaman login, chat dan pesanan, periksa Cache Storage di DevTools. | Halaman/data privat dan request Livewire tidak tersimpan di cache service worker. | Belum diuji |

## UAT bersama pengguna atau dosen

UAT adalah saat pengguna atau dosen mencoba aplikasi untuk melihat apakah mereka dapat menyelesaikan tugas dengan mudah. Minta peserta mencoba tanpa diarahkan langkah demi langkah:

1. Cari barang dan lakukan pembelian uji.
2. Cari pengepul dan buat setoran uji.
3. Pasang dan buka aplikasi PWA.

Catat apakah tugas berhasil, bagian yang membingungkan, dan saran peserta. Perwakilan admin atau pengepul juga dapat mencoba tugas sesuai perannya.

| Tanggal dan peserta | Tugas | Berhasil? | Kendala atau saran | Tindak lanjut dan penanggung jawab |
|---|---|---|---|---|
| Belum dilakukan | — | — | — | — |

## Mencatat bug dan menguji ulang

Untuk setiap kegagalan, catat di Jira: judul, prioritas, langkah mengulangi masalah, hasil yang diharapkan, hasil yang terjadi, perangkat/browser, dan bukti yang aman dibagikan. Hubungkan temuan dengan card fitur asal. Sesuai aturan tim, **pemilik fitur menarik card lama ke In Progress** untuk memperbaikinya, bukan membuat card perbaikan baru.

Setelah perbaikan tersedia di production, ulangi skenario yang gagal dan periksa alur terkait. Catat tanggal, hasil dan bukti pengujian ulang; tutup bug setelah perbaikannya terbukti berhasil.

## Status pekerjaan

- **Skenario:** 20 tersedia; 1 lulus, 1 gagal, 2 sebagian, dan 16 belum diuji. Temuan penanganan error dicatat terpisah.
- **Jira dan perbaikan:** temuan awal belum dicatat di Jira dan belum diperbaiki.
- **UAT:** belum dilakukan bersama pengguna atau dosen.
- **Regresi:** belum dilakukan karena perbaikan belum tersedia.
- **Kesiapan demo:** belum dapat disimpulkan. Targetnya semua bug prioritas tinggi ditutup sebelum Sprint 2 Review pada 18 Desember.

Skenario disusun berdasarkan kode `main` commit `1b29228` dan panduan proyek. Hasil simulasi dalam `UjiCepatProduction.md` bukan hasil pengujian langsung di production.

## Pemeriksaan lanjutan — 15 Desember 2026

- **Filter kondisi (B01, sebagian):** memilih kondisi melalui dialog filter menghasilkan 27 barang berlabel “Baik” pada halaman pertama. Kondisi filter yang diterapkan adalah `baik`; hanya hasil yang terlihat pada halaman pertama diperiksa.
- **Halaman checkout (B03, sebagian):** checkout barang demo menampilkan nama barang, harga Rp800.000, tiga pilihan serah terima dan total Rp800.000. Pembuatan pesanan dan pembayaran belum dijalankan karena mode Sandbox di production belum dipastikan. Status B03 tetap belum selesai.
- Pengujian lanjutan alur setor masih terhalang oleh error 500 yang sebelumnya ditemukan. Tidak ada bug baru yang dipastikan dari dua pemeriksaan ini.

Temuan prioritas tinggi sebelumnya belum dicatat di Jira. Pemeriksaan ini belum menyelesaikan seluruh skenario 12.1.2.
