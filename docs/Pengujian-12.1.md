# 12.1 · Skenario pengujian dan UAT ReLoop

Acuan: main commit `1b29228`. Sasaran: production `https://si4809-reloop.laravel.cloud/` sebagaimana tercantum di `Pengujian-12.3.md`; pastikan alamat dan akun demo masih berlaku sebelum digunakan. Status seluruh skenario: **BELUM DIUJI**. Hasil tes simulasi di `UjiCepatProduction.md` bukan bukti tes langsung di production.

## Persiapan

- Catat tanggal, penguji, URL, perangkat/browser dan versi aplikasi. Siapkan akun pembeli, penjual, pengepul dan admin yang memang diperuntukkan untuk uji, serta barang dan mitra uji.
- Pastikan pembayaran menggunakan Midtrans Sandbox dan data uji aman digunakan sebelum melakukan transaksi. Jangan reset data production atau mengubah data pengguna nyata. Catat nomor transaksi dan bersihkan data hanya sesuai prosedur tim.
- Untuk tiap kasus, catat PASS/FAIL/BLOCKED, hasil aktual, bukti dan tautan Jira. BLOCKED bila prasyarat tidak tersedia; jangan tandai PASS tanpa bukti.

## Skenario black-box

| ID | Langkah | Hasil yang diharapkan | Status / hasil / bukti |
|---|---|---|---|
| B01 | Masuk sebagai pembeli; cari dan filter barang, buka detail. | Hasil relevan dan detail, harga serta foto tampil. | Belum diuji |
| B02 | Buka chat barang, kirim pesan dan ajukan tawaran; masuk sebagai penjual dan terima tawaran. | Pesan dan tawaran tampil pada kedua akun; respons tercatat. | Belum diuji |
| B03 | Checkout barang uji, pilih metode serah terima dan buat pesanan. | Ringkasan benar, pesanan menunggu pembayaran dan barang terkunci. | Belum diuji |
| B04 | Bayar pesanan melalui Sandbox dan simulator yang sesuai. | Snap tampil; setelah pembayaran berhasil, status berubah menjadi dibayar. | Belum diuji |
| B05 | Penjual tandai diserahkan; pembeli konfirmasi diterima dan beri ulasan. | Status selesai, barang terjual dan ulasan tersimpan. | Belum diuji |
| B06 | Coba checkout dengan data wajib kosong atau tidak valid. | Pesan validasi jelas dan pesanan tidak dibuat. | Belum diuji |
| S01 | Sebagai penyetor, cari pengepul berdasarkan wilayah/jenis, buka detail. | Mitra terverifikasi yang sesuai tampil, detail dan harga terbaca. | Belum diuji |
| S02 | Buat setoran jemput dengan kategori dan perkiraan berat valid. | Nomor dan estimasi setoran tercatat sesuai data. | Belum diuji |
| S03 | Sebagai pengepul, terima order, jadwalkan dan masukkan berat aktual. | Status dan jadwal berubah; total sesuai berat aktual dan harga. | Belum diuji |
| S04 | Selesaikan pembayaran setoran dengan metode uji yang tersedia; penyetor konfirmasi dan beri rating. | Status selesai, riwayat dan rating tersimpan. | Belum diuji |
| S05 | Buat setoran antar sendiri dan coba input kosong/berat tidak valid. | Metode antar tercatat; input tidak valid ditolak dengan pesan jelas. | Belum diuji |
| A01 | Masuk sebagai admin dan buka dashboard serta filter statistik. | Dashboard dan data sesuai filter tampil tanpa error. | Belum diuji |
| A02 | Cari dan buka data mitra uji; ubah atau verifikasi hanya mitra uji. | Perubahan tersimpan dan status verifikasi terlihat sesuai. | Belum diuji |
| A03 | Buka laporan uji pada moderasi dan proses sesuai data uji. | Detail dan hasil tindakan tercatat dengan benar. | Belum diuji |
| A04 | Masuk sebagai pengguna biasa dan coba akses `/admin/dashboard`. | Akses ditolak; informasi admin tidak terbuka. | Belum diuji |
| P01 | Buka situs HTTPS di Chrome, periksa manifest dan service worker; pasang aplikasi. | Identitas dan ikon tampil, service worker aktif, aplikasi dapat dipasang. | Belum diuji |
| P02 | Buka aplikasi terpasang di Android dari layar utama. | Aplikasi terbuka dalam tampilan standalone. | Belum diuji |
| P03 | Setelah membuka aplikasi saat online, putuskan koneksi dan navigasi/muat ulang; sambungkan kembali. | Halaman offline tampil; setelah online aplikasi dapat dimuat kembali. | Belum diuji |
| P04 | Di aplikasi Android terpasang, lakukan checkout dan pembayaran Sandbox dengan data uji. | Snap muncul dan status pembayaran diperbarui. | Belum diuji |
| P05 | Setelah membuka halaman login, chat dan pesanan, periksa Cache Storage di DevTools. | Halaman/data privat dan request Livewire tidak tersimpan di cache service worker. | Belum diuji |

## UAT bersama pengguna atau dosen

Minta peserta mencoba tanpa diarahkan langkah per langkah: (1) temukan barang dan lakukan pembelian uji, (2) cari pengepul dan buat setoran uji, (3) pasang dan buka PWA. Admin/pengepul perwakilan dapat mencoba tugas sesuai perannya. Amati apakah tugas selesai, kendala dan komentar; jangan mengisi hasil atas nama peserta.

| Tanggal / peserta / peran | Tugas | Berhasil? | Kendala atau masukan | Tindak lanjut / pemilik / tautan |
|---|---|---|---|---|
| Belum dilakukan | | | | |

## Pencatatan bug dan regresi

Untuk setiap FAIL, catat ringkasan, URL, akun/peran, perangkat/browser, prasyarat, langkah reproduksi, hasil aktual dan harapan, bukti, dampak, prioritas dan tautan ke card fitur asal. Prioritas tinggi untuk kegagalan yang menghalangi alur utama atau akses/data penting; gunakan ketentuan prioritas tim bila ada. Catat temuan di Jira sesuai alur tim dan tautkan ke card asal; pemilik fitur menarik card lama ke **In Progress** untuk perbaikan, bukan membuat card perbaikan baru.

Setelah perbaikan terpasang di production, ulangi kasus yang gagal dan kasus terkait. Catat versi, tanggal, bukti, hasil ulang dan status Jira. Tutup bug hanya setelah hasil ulang berhasil. Semua bug prioritas tinggi harus tertutup sebelum review 18 Desember.

## Ringkasan laporan

- Tanggal, penguji, lingkungan dan versi: belum diisi.
- Total PASS / FAIL / BLOCKED / belum diuji: 0 / 0 / 0 / 20.
- UAT: belum dilakukan; peserta, masukan dan tindak lanjut belum tersedia.
- Bug prioritas tinggi terbuka / tertutup: belum diketahui; bukan berarti nol.
- Kesimpulan kesiapan demo: belum dapat ditentukan sebelum pengujian dan UAT.


## Hasil uji manual awal — 15 Desember 2026

Lingkungan: production `https://si4809-reloop.laravel.cloud/`, Chrome di Windows, akun demo pembeli. Versi yang terpasang di server belum diverifikasi.

- **A04 PASS:** akun pembeli mengakses `/admin/dashboard` dan menerima 403; dashboard tidak terbuka. Sebelum login, akses juga diarahkan ke halaman masuk.
- **B01 parsial:** katalog tampil; URL pencarian `?q=Kursi` menghasilkan dua barang yang mengandung kata tersebut. Detail barang 7 menampilkan nama, harga, kondisi dan penjual. Filter dan foto belum diverifikasi; skenario penuh belum dinyatakan lulus.
- **S01 FAIL — prioritas tinggi:** setelah login sebagai pembeli, buka `/pengepul`; muncul HTTP 500. Halaman error melaporkan tabel `mitra_pengepul` tidak ditemukan. Alur setor lanjutan terhalang. Perlu pemilik fitur/production memeriksa skema dan migrasi sebelum tindakan pada database.
- **Temuan keamanan — prioritas tinggi:** halaman error tersebut menampilkan rincian internal, termasuk query dan header yang berisi data sesi. Perlu pemilik production segera memeriksa konfigurasi penanganan error/debug, dan menangani sesi yang terpapar sesuai prosedur tim. Jangan lampirkan screenshot atau salinan header tanpa menyamarkan data sensitif.
- **P01 parsial:** Chrome menampilkan opsi instal dan banner PWA; instalasi, manifest dan service worker belum diverifikasi.

Belum ada tiket Jira yang dibuat, perbaikan yang diterapkan, atau UAT yang dilakukan. Checkout/pembayaran dan perubahan data belum diuji. Hasil ini tidak membuktikan kesiapan demo.
