# Testing Black-Box dan UAT ReLoop (Story 12.1 / PPLTIMB-187)

Dokumen ini berisi skenario, riwayat pemeriksaan awal, dan hasil eksekusi langsung untuk Story 12.1 (PPLTIMB-187). Status pada tabel awal merupakan riwayat pemeriksaan sebelumnya; hasil eksekusi browser terbaru dicatat terpisah di bawah.

## Ringkasan Eksekusi Test — pemeriksaan awal

- **Jenis pengujian**: black-box manual di production, bukan feature test otomatis.
- **Lingkungan**: Chrome di Windows, akun demo pembeli; versi kode production belum dipastikan.
- **Tanggal pemeriksaan**: 15 Desember 2026.
- **Total skenario**: 20 (belanja 6, setor 5, admin 4, PWA 5).
- **Hasil saat ini**: 1 PASS, 1 FAIL, 2 SEBAGIAN, 16 BELUM DIUJI. B03 baru diperiksa sampai tampilan checkout dan belum selesai.
- **Status Jira**: temuan prioritas tinggi belum dicatat; pemilik card asal perlu menindaklanjuti.
- **UAT dan regresi**: belum dilakukan.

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

## Tabel Hasil Pengujian per Skenario

### Belanja

| No. | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|
| B01 | Masuk sebagai pembeli; cari dan filter barang, buka detail. | Hasil relevan dan detail, harga serta foto tampil. | Katalog, detail, pencarian Kursi, dan filter kondisi halaman pertama diperiksa; foto dan filter lainnya belum diperiksa. | Sebagian |
| B02 | Buka chat barang, kirim pesan dan ajukan tawaran; masuk sebagai penjual dan terima tawaran. | Pesan dan tawaran tampil pada kedua akun; respons tercatat. | Belum dijalankan. | Belum diuji |
| B03 | Checkout barang uji, pilih metode serah terima dan buat pesanan. | Ringkasan benar, pesanan menunggu pembayaran dan barang terkunci. | Halaman checkout dan total tampil; pesanan dan pembayaran belum dibuat. | Belum diuji |
| B04 | Bayar pesanan melalui Sandbox dan simulator yang sesuai. | Snap tampil; setelah pembayaran berhasil, status berubah menjadi dibayar. | Belum dijalankan. | Belum diuji |
| B05 | Penjual tandai diserahkan; pembeli konfirmasi diterima dan beri ulasan. | Status selesai, barang terjual dan ulasan tersimpan. | Belum dijalankan. | Belum diuji |
| B06 | Coba checkout dengan data wajib kosong atau tidak valid. | Pesan validasi jelas dan pesanan tidak dibuat. | Belum dijalankan. | Belum diuji |

### Setor sampah

| No. | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|
| S01 | Sebagai penyetor, cari pengepul berdasarkan wilayah/jenis, buka detail. | Mitra terverifikasi yang sesuai tampil, detail dan harga terbaca. | Halaman /pengepul menampilkan error 500; tabel mitra_pengepul disebut tidak ditemukan. | Gagal |
| S02 | Buat setoran jemput dengan kategori dan perkiraan berat valid. | Nomor dan estimasi setoran tercatat sesuai data. | Belum dijalankan. | Belum diuji |
| S03 | Sebagai pengepul, terima order, jadwalkan dan masukkan berat aktual. | Status dan jadwal berubah; total sesuai berat aktual dan harga. | Belum dijalankan. | Belum diuji |
| S04 | Selesaikan pembayaran setoran dengan metode uji yang tersedia; penyetor konfirmasi dan beri rating. | Status selesai, riwayat dan rating tersimpan. | Belum dijalankan. | Belum diuji |
| S05 | Buat setoran antar sendiri dan coba input kosong/berat tidak valid. | Metode antar tercatat; input tidak valid ditolak dengan pesan jelas. | Belum dijalankan. | Belum diuji |

### Admin

| No. | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|
| A01 | Masuk sebagai admin dan buka dashboard serta filter statistik. | Dashboard dan data sesuai filter tampil tanpa error. | Belum dijalankan. | Belum diuji |
| A02 | Cari dan buka data mitra uji; ubah atau verifikasi hanya mitra uji. | Perubahan tersimpan dan status verifikasi terlihat sesuai. | Belum dijalankan. | Belum diuji |
| A03 | Buka laporan uji pada moderasi dan proses sesuai data uji. | Detail dan hasil tindakan tercatat dengan benar. | Belum dijalankan. | Belum diuji |
| A04 | Masuk sebagai pengguna biasa dan coba akses `/admin/dashboard`. | Akses ditolak; informasi admin tidak terbuka. | Dashboard admin menolak akses dengan HTTP 403. | Lulus |

### PWA

| No. | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|
| P01 | Buka situs HTTPS di Chrome, periksa manifest dan service worker; pasang aplikasi. | Identitas dan ikon tampil, service worker aktif, aplikasi dapat dipasang. | Tombol dan banner pemasangan tampil; instalasi dan service worker belum diperiksa. | Sebagian |
| P02 | Buka aplikasi terpasang di Android dari layar utama. | Aplikasi terbuka dalam tampilan standalone. | Belum dijalankan. | Belum diuji |
| P03 | Setelah membuka aplikasi saat online, putuskan koneksi dan navigasi/muat ulang; sambungkan kembali. | Halaman offline tampil; setelah online aplikasi dapat dimuat kembali. | Belum dijalankan. | Belum diuji |
| P04 | Di aplikasi Android terpasang, lakukan checkout dan pembayaran Sandbox dengan data uji. | Snap muncul dan status pembayaran diperbarui. | Belum dijalankan. | Belum diuji |
| P05 | Setelah membuka halaman login, chat dan pesanan, periksa Cache Storage di DevTools. | Halaman/data privat dan request Livewire tidak tersimpan di cache service worker. | Belum dijalankan. | Belum diuji |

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

## Rincian pekerjaan 12.1

Daftar ini membagi pekerjaan menjadi 25 bagian untuk memudahkan pencatatan bertahap. Setiap bagian diselesaikan dan dicatat berdasarkan bukti sebenarnya; satu bagian tidak otomatis berarti satu commit atau pengujian lulus.

| No. | Subtask | Bagian pekerjaan | Status |
|---|---|---|---|
| 1 | 12.1.1 | Susun skenario belanja B01–B03. | Tersedia; hasil ada pada tabel di atas. |
| 2 | 12.1.1 | Susun skenario belanja B04–B06. | Tersedia; hasil ada pada tabel di atas. |
| 3 | 12.1.1 | Susun skenario setor S01–S05. | Tersedia; hasil ada pada tabel di atas. |
| 4 | 12.1.1 | Susun skenario admin A01–A04. | Tersedia; hasil ada pada tabel di atas. |
| 5 | 12.1.1 | Susun skenario PWA P01–P05. | Tersedia; hasil ada pada tabel di atas. |
| 6 | 12.1.2 | Uji pencarian, filter dan detail barang (B01). | Sebagian; lihat hasil B01. |
| 7 | 12.1.2 | Uji chat dan tawar-menawar (B02). | Belum diuji. |
| 8 | 12.1.2 | Uji checkout dan validasi input (B03, B06). | B03 sebagian diperiksa; B06 belum diuji. |
| 9 | 12.1.2 | Uji pembayaran Sandbox dan penyelesaian belanja (B04–B05). | Belum diuji. |
| 10 | 12.1.2 | Uji pencarian dan detail pengepul (S01). | Gagal pada pemeriksaan awal; perlu uji ulang. |
| 11 | 12.1.2 | Uji pembuatan setoran jemput dan antar (S02, S05). | Belum diuji. |
| 12 | 12.1.2 | Uji pemrosesan, pembayaran, dan rating setoran (S03–S04). | Belum diuji. |
| 13 | 12.1.2 | Uji dashboard admin dan pengelolaan mitra (A01–A02). | Belum diuji. |
| 14 | 12.1.2 | Uji moderasi dan pembatasan akses admin (A03–A04). | A03 belum diuji; A04 lulus pada pemeriksaan awal. |
| 15 | 12.1.2 | Uji manifest, service worker, dan pemasangan PWA (P01–P02). | P01 sebagian; P02 belum diuji. |
| 16 | 12.1.2 | Uji offline, pembayaran dan cache PWA (P03–P05). | Belum diuji. |
| 17 | 12.1.2 | Catat temuan dan prioritas pada card asal di Jira. | Belum dicatat. |
| 18 | 12.1.3 | UAT belanja bersama perwakilan pengguna atau dosen. | Belum dilakukan. |
| 19 | 12.1.3 | UAT setor bersama perwakilan pengguna atau dosen. | Belum dilakukan. |
| 20 | 12.1.3 | UAT pemasangan dan penggunaan PWA. | Belum dilakukan. |
| 21 | 12.1.3 | Catat masukan UAT dan tindak lanjut bersama pemilik fitur. | Belum dilakukan. |
| 22 | 12.1.3 | Pantau perbaikan temuan prioritas tinggi pada card asal. | Belum dibuktikan selesai. |
| 23 | 12.1.4 | Uji ulang temuan setelah perbaikan tersedia di production. | Belum dilakukan. |
| 24 | 12.1.4 | Regresi alur terkait belanja, setor, admin, dan PWA. | Belum dilakukan. |
| 25 | 12.1.4 | Susun laporan akhir, status bug, dan kesiapan review. | Belum dilakukan. |

## Eksekusi browser di production — 15 Desember 2026

### Ringkasan Eksekusi Test

- **Target**: https://si4809-reloop.laravel.cloud/.
- **Lingkungan**: Chrome 153.0.8010.48, headless di Windows, viewport 420 × 900; akun demo pembeli dan penjual sesuai README. Versi kode yang terpasang belum dapat dipastikan.
- **Metode**: interaksi browser nyata untuk formulir, pencarian, filter, chat dan PWA. T12 dan T23 memeriksa endpoint lewat sesi browser dengan CSRF yang valid; keduanya ditandai pada langkah uji. Tidak ada mock atau simulasi respons server.
- **Waktu**: setiap skenario mencantumkan waktu WIB. Waktu bukti JSON memakai UTC.
- **Status**: PASS berarti ekspektasi pemeriksaan tersebut terpenuhi; FAIL berarti ditemukan perbedaan; TERHALANG berarti prasyarat tidak terpenuhi. PASS pada satu bagian tidak menyatakan seluruh alur selesai.
- **Batas cakupan**: headless tidak membuktikan pemasangan PWA fisik di Android. Pembayaran, UAT bersama peserta, dan regresi setelah perbaikan belum dilakukan.

### Tabel Hasil Pengujian per Skenario

#### T01 · Login pembeli melalui form

Waktu pemeriksaan: 15 Des 2026, 18.52.28 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T01 | Login pembeli melalui form | Isi akun demo pembeli dan klik Masuk. | Login berhasil dan profil pembeli dapat dibuka. | Setelah submit menuju /profil; profil HTTP 500. | **FAIL** |

#### T02 · Validasi login kosong

Waktu pemeriksaan: 15 Des 2026, 18.52.29 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T02 | Validasi login kosong | Buka halaman masuk, kosongkan email dan sandi, klik Masuk. | Validasi browser menahan submit; tetap di halaman masuk. | Email wajib kosong=true; POST login=0; halaman=/masuk. | **PASS** |

#### T03 · Login sandi salah

Waktu pemeriksaan: 15 Des 2026, 18.52.30 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T03 | Login sandi salah | Isi email demo pembeli dan sandi salah satu kali, lalu submit. | Login ditolak dengan pesan umum; sandi tidak dipertahankan. | Pesan umum tampil=true; sandi kosong setelah gagal=true; tujuan=/masuk. | **PASS** |

#### T04 · Pencarian melalui input

Waktu pemeriksaan: 15 Des 2026, 18.58.57 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T04 | Pencarian melalui input | Sertakan semua kondisi pada filter, cari Kursi lewat input dan tekan Enter. | Ada hasil aktif yang relevan dengan Kursi; setiap judul hasil memuat kata tersebut. | Sesudah semua kondisi disertakan, 1 kartu tampil; semua memuat Kursi=true. Barang yang sudah dipesan tidak diharapkan tampil di katalog aktif. | **PASS** |

Catatan pelaksanaan ulang: Prasyarat diperjelas: semua kondisi disertakan dan jumlah hasil tidak diasumsikan tetap setelah barang demo dipesan.

#### T05 · Pencarian tanpa kecocokan

Waktu pemeriksaan: 15 Des 2026, 18.57.22 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T05 | Pencarian tanpa kecocokan | Cari UJI-PPLTIMB187-TIDAKADA dengan menekan Enter. | Tidak ada kartu barang dan pesan hasil kosong tampil. | 0 kartu barang; pesan kosong terdeteksi=true. | **PASS** |

Catatan pelaksanaan ulang: Memperbaiki langkah pelaksanaan atau penantian browser; bukan bukti perbaikan kode produk.

#### T06 · Filter kondisi Baik

Waktu pemeriksaan: 15 Des 2026, 18.57.25 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T06 | Filter kondisi Baik | Buka filter, pilih hanya Baik, lalu terapkan. | Setiap kartu pada halaman yang terlihat berkondisi Baik. | 12 kartu dimuat; seluruh kartu berkondisi Baik=true. Hanya kartu yang sudah dimuat diperiksa. | **PASS** |

Catatan pelaksanaan ulang: Memperbaiki langkah pelaksanaan atau penantian browser; bukan bukti perbaikan kode produk.

Bukti layar: [Filter kondisi Baik](bukti-12.1/filter-condition.png).

#### T07 · Filter harga

Waktu pemeriksaan: 15 Des 2026, 18.53.01 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T07 | Filter harga | Buka filter; isi harga minimum 100000 dan maksimum 200000; terapkan. | Harga semua kartu yang tampil berada dalam rentang Rp100.000–Rp200.000. | Harga pada 11 kartu: 110000, 180000, 120000, 200000, 150000, 150000, 120000, 200000, 175000, 120000, 150000 rupiah; batas diperiksa pada kartu yang dimuat. | **PASS** |

#### T08 · Urutkan harga termurah

Waktu pemeriksaan: 15 Des 2026, 18.53.04 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T08 | Urutkan harga termurah | Buka menu urutkan dan klik Harga termurah. | Harga pada daftar yang tampil tidak menurun. | Harga 12 kartu yang dimuat: 45000, 50000, 50000, 55000, 60000, 65000, 65000, 70000, 70000, 75000, 85000, 90000 rupiah. | **PASS** |

#### T09 · Detail barang

Waktu pemeriksaan: 15 Des 2026, 18.53.07 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T09 | Detail barang | Buka Kursi Gaming Merah dari hasil pencarian. | Nama, harga Rp800.000, kondisi dan deskripsi tampil. | Detail /barang/7 menampilkan nama, harga Rp800.000, kondisi Seperti baru, detail dan deskripsi. | **PASS** |

#### T10 · Foto barang di katalog dan detail

Waktu pemeriksaan: 15 Des 2026, 18.53.11 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T10 | Foto barang di katalog dan detail | Amati foto dua hasil Kursi dan foto utama detail barang 7. | Foto barang tampil dan dapat dimuat. | Dua kartu hanya menampilkan placeholder; elemen foto kartu=[{"images":0,"backgroundImages":0},{"images":0,"backgroundImages":0}]. Gambar detail yang tersedia berupa ilustrasi kondisi dan ikon PWA; foto barang utama tidak ditemukan. | **FAIL** |

Bukti layar: [Placeholder foto pada katalog](bukti-12.1/photos-catalog.png).

#### T11 · Ringkasan checkout

Waktu pemeriksaan: 15 Des 2026, 18.53.15 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T11 | Ringkasan checkout | Klik Beli sekarang pada detail barang demo 7. | Checkout menampilkan barang, Rp800.000, biaya layanan Rp0 dan tiga pilihan serah terima. | Halaman checkout tampil; nama barang, harga Rp800.000, biaya layanan Rp0; 3 pilihan serah terima. Pesanan belum dibuat. | **PASS** |

#### T12 · Validasi backend checkout kosong

Waktu pemeriksaan: 15 Des 2026, 18.57.28 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T12 | Validasi backend checkout kosong | Kirim POST pembuatan pesanan dengan body kosong dan CSRF sesi demo yang valid. | HTTP 422 dengan error delivery_method; tidak mengembalikan pesanan baru. | POST data kosong HTTP 422; field error=delivery_method. Respons tidak memuat order=true. Pada percobaan UI sebelumnya COD ternyata terpilih otomatis dan satu pesanan demo dibuat; itu bukan uji input kosong. | **PASS** |

Catatan pelaksanaan ulang: Memperbaiki langkah pelaksanaan atau penantian browser; bukan bukti perbaikan kode produk.

#### T13 · Perlindungan tamu

Waktu pemeriksaan: 15 Des 2026, 18.53.20 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T13 | Perlindungan tamu | Dalam konteks tanpa login buka cari, pengepul, mitra admin, moderasi dan order setor. | Semua diarahkan ke /masuk. | Semua lima alamat diarahkan ke /masuk. | **PASS** |

Rincian pengamatan yang tidak memuat sesi atau kredensial:

```json
[
  {
    "path": "/cari",
    "destination": "/masuk"
  },
  {
    "path": "/pengepul",
    "destination": "/masuk"
  },
  {
    "path": "/admin/mitra",
    "destination": "/masuk"
  },
  {
    "path": "/admin/moderasi",
    "destination": "/masuk"
  },
  {
    "path": "/mitra/order-setor",
    "destination": "/masuk"
  }
]
```

#### T14 · Pembatasan peran pembeli

Waktu pemeriksaan: 15 Des 2026, 18.53.22 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T14 | Pembatasan peran pembeli | Saat login pembeli buka mitra admin, moderasi admin dan order setor pengepul. | Ketiga halaman mengembalikan HTTP 403. | Akses ketiga halaman ditolak. | **PASS** |

Rincian pengamatan yang tidak memuat sesi atau kredensial:

```json
[
  {
    "path": "/admin/mitra",
    "http": 403
  },
  {
    "path": "/admin/moderasi",
    "http": 403
  },
  {
    "path": "/mitra/order-setor",
    "http": 403
  }
]
```

#### T15 · Ketersediaan halaman utama setelah login

Waktu pemeriksaan: 15 Des 2026, 18.53.28 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T15 | Ketersediaan halaman utama setelah login | Buka beranda, daftar pengepul dan aktivitas sebagai pembeli. | Semua halaman dapat dibuka tanpa error server. | Beranda, pengepul dan aktivitas mengembalikan HTTP 500; indikator debug diperiksa tanpa menyimpan respons mentah. | **FAIL** |

Rincian pengamatan yang tidak memuat sesi atau kredensial:

```json
[
  {
    "path": "/beranda",
    "http": 500,
    "debug": true
  },
  {
    "path": "/pengepul",
    "http": 500,
    "debug": true
  },
  {
    "path": "/aktivitas",
    "http": 500,
    "debug": true
  }
]
```

#### T16 · Prasyarat pengujian admin

Waktu pemeriksaan: 15 Des 2026, 18.53.36 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T16 | Prasyarat pengujian admin | Coba login akun demo admin dari README, kemudian periksa tujuan. | Akun demo dapat login agar pengujian admin dapat dilakukan. | Tujuan login admin=/masuk; pesan kredensial salah tampil=true. Jika login ditolak, penyebab akun perlu dikonfirmasi; fungsi admin belum diuji. | **TERHALANG** |

#### T17 · Chat dua akun demo

Waktu pemeriksaan: 15 Des 2026, 18.53.46 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T17 | Chat dua akun demo | Buka percakapan Demo Penjual yang sudah ada, kirim satu pesan uji bertanda PPLTIMB-187; masuk sebagai demo penjual dan periksa percakapan yang sama. | Pesan tersimpan dan terlihat pada pembeli serta penjual. | Pesan bertanda PPLTIMB-187 tersimpan setelah reload; terlihat di pembeli=true, penjual=true. Satu pesan uji ditambahkan pada percakapan demo 1; tidak ada tawaran atau transaksi dibuat. | **PASS** |

#### T18 · Manifest PWA melalui browser

Waktu pemeriksaan: 15 Des 2026, 18.53.47 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T18 | Manifest PWA melalui browser | Buka halaman login lalu baca manifest yang dirujuk halaman. | Manifest valid dengan nama, standalone, start_url, ikon 192 dan 512. | Manifest HTTP 200; nama=ReLoop - Jual Beli & Daur Ulang; display=standalone; start_url=/; ikon=192x192, 512x512, 512x512. Instalasi belum dilakukan. | **PASS** |

#### T19 · Service worker aktif

Waktu pemeriksaan: 15 Des 2026, 18.53.49 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T19 | Service worker aktif | Buka aplikasi online, tunggu registrasi dan periksa pengendali halaman. | Service worker activated dan halaman dikendalikan. | {"controlled":true,"registrations":[{"scope":"/","state":"activated"}]} | **PASS** |

#### T20 · Fallback offline

Waktu pemeriksaan: 15 Des 2026, 18.53.49 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T20 | Fallback offline | Setelah online dan service worker aktif, putuskan jaringan konteks browser dan muat ulang. | Halaman Koneksi internet terputus tampil. | Halaman offline tampil=true; koneksi dinonaktifkan pada konteks browser, bukan sekadar memuat /offline.html secara online. | **PASS** |

Bukti layar: [Halaman fallback saat jaringan diputus](bukti-12.1/offline.png).

#### T21 · Pulih setelah online

Waktu pemeriksaan: 15 Des 2026, 18.59.00 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T21 | Pulih setelah online | Tampilkan fallback offline, lalu aktifkan kembali jaringan konteks browser; amati pemulihan otomatis. | Halaman pencarian kembali tampil. | Setelah jaringan konteks browser dipulihkan, halaman offline otomatis memuat ulang dan kolom pencarian tampil kembali. | **PASS** |

Catatan pelaksanaan ulang: Ulang pelaksanaan setelah memperbaiki sinkronisasi browser; tidak ada perubahan kode aplikasi.

#### T22 · Cache tidak menyimpan halaman privat

Waktu pemeriksaan: 15 Des 2026, 18.53.53 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T22 | Cache tidak menyimpan halaman privat | Setelah login, buka chat dan checkout, lalu periksa semua entri Cache Storage. | Tidak ada halaman privat, API atau Livewire di Cache Storage. | 17 entri cache; entri privat/API/Livewire=0. Hanya snapshot setelah halaman yang disebut dikunjungi, bukan bukti seluruh jalur aplikasi. | **PASS** |

Rincian pengamatan yang tidak memuat sesi atau kredensial:

```json
[
  {
    "cache": "reloop-static-v1",
    "path": "/offline.html"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/manifest.json"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/favicon.ico"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/images/icons/icon-192x192.png"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/images/icons/icon-512x512.png"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/images/icons/icon-512x512-maskable.png"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/build/assets/app-LVlIdMXn.css"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/build/assets/app-CHL3OmpP.js"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/js/pwa.js"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/assets/illust/conditions/seperti-baru.png"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/assets/illust/activities/kursi-jati.png"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/assets/illust/checkout/ketemuan-cod.png"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/assets/illust/checkout/ambil-penjual.png"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/assets/illust/checkout/kirim-delivery.png"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/assets/illust/onboarding/jual-beli.png"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/assets/illust/categories/buku.png"
  },
  {
    "cache": "reloop-static-v1",
    "path": "/livewire-46874809/livewire.js"
  }
]
```

#### T23 · Logout sesi dan akses profil

Waktu pemeriksaan: 15 Des 2026, 18.57.43 WIB.

| No. | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil aktual | Status |
|---|---|---|---|---|---|
| T23 | Logout sesi dan akses profil | Kirim POST /keluar dengan token CSRF sesi pembeli; buka /profil kembali. | Logout HTTP 302 dan akses profil sesudahnya diarahkan ke /masuk. | POST logout HTTP 302; sesudah logout, GET /profil berakhir di /masuk. Tombol logout pada profil tidak dapat diuji karena profil mengalami error 500. | **PASS** |

Catatan pelaksanaan ulang: Memperbaiki langkah pelaksanaan atau penantian browser; bukan bukti perbaikan kode produk.

## Laporan hasil sementara dan tindak lanjut 12.1

### Ringkasan hasil aktual

- **23 skenario eksekusi**: 19 PASS, 3 FAIL, 1 TERHALANG. Ini rincian pengujian lanjutan; tidak dijumlahkan sebagai 23 alur end-to-end lengkap.
- Sebelumnya ada **23 pemeriksaan HTTP**: 21 PASS dan 2 FAIL. Pemeriksaan tersebut memeriksa ketersediaan respons, redirect dan aset, dengan cakupan lebih sempit daripada interaksi browser. Hasil awal tidak menggantikan hasil browser terbaru.
- **Bukti eksekusi**: [hasil browser tersanitasi](hasil-pengujian-12.1-browser.json) dan [hasil HTTP tersanitasi](hasil-pengujian-12.1-http.json). Tidak memuat cookie, token CSRF, kredensial, atau respons debug mentah.
- Pemeriksaan yang diulang karena penantian browser atau penyesuaian prasyarat tidak dianggap sebagai regresi setelah perbaikan produk. Tidak ada perbaikan kode aplikasi dalam rangkaian ini.

### Pemetaan ke 20 skenario utama

| Skenario | Hasil terkini | Dasar dan bagian yang masih diperlukan |
|---|---|---|
| B01 | FAIL | Pencarian, kondisi, rentang harga, pengurutan dan detail diperiksa (T04–T10); foto barang tidak tampil. |
| B02 | SEBAGIAN | T17 membuktikan pesan tersimpan dan terlihat pada dua akun demo; tawar-menawar belum dijalankan. |
| B03 | SEBAGIAN | T11 membuktikan ringkasan dan pilihan serah terima. Klik bayar pada percobaan awal T12 mengubah barang demo 7 menjadi dipesan; nomor pesanan belum diperoleh dan alur pembuatan pesanan belum diverifikasi tuntas. |
| B04 | TERHALANG | Mode Sandbox production belum dipastikan; tidak ada pembayaran atau simulator webhook yang dijalankan. |
| B05 | BELUM DIUJI | Menunggu pembayaran uji dan akses status pesanan. |
| B06 | SEBAGIAN | T12 membuktikan input kosong ditolak endpoint dengan HTTP 422 pada delivery_method; variasi input lain belum dijalankan. |
| S01 | FAIL | T15 dan hasil HTTP membuktikan /pengepul mengalami HTTP 500. |
| S02–S05 | TERHALANG | Alur daftar pengepul gagal dimuat; pembuatan, pemrosesan, pembayaran dan rating setoran belum dijalankan. |
| A01–A03 | TERHALANG | T16: kredensial demo admin ditolak. Dashboard, perubahan mitra dan moderasi sebagai admin belum diuji. |
| A04 | PASS pada halaman yang diperiksa | T14: pembeli ditolak 403 pada /admin/mitra dan /admin/moderasi; perlindungan /admin/dashboard pernah dicatat pada pemeriksaan awal. |
| P01 | SEBAGIAN | T18–T19 membuktikan manifest dan worker aktif; pemasangan aplikasi belum dilakukan. |
| P02 | BELUM DIUJI | Memerlukan Android fisik dan pemasangan aplikasi. |
| P03 | PASS di Chrome desktop headless | T20–T21 membuktikan fallback offline dan pemulihan jaringan; perilaku pada aplikasi Android terpasang belum diuji. |
| P04 | TERHALANG | Memerlukan aplikasi Android terpasang dan konfirmasi mode Sandbox. |
| P05 | SEBAGIAN | T22: snapshot cache setelah chat dan checkout tidak memuat halaman privat/API atau payload Livewire. Aset JavaScript Livewire bersifat statis; halaman pesanan belum berhasil dikunjungi. |

### Daftar temuan untuk card asal di Jira

Kode QA di bawah hanya nomor temuan dokumentasi, bukan tiket Jira. Prioritas masih usulan penguji. **Belum ada pembaruan Jira** karena koneksi Atlassian belum tersedia. Sesuai arahan Sprint 1, pemilik fitur menarik card asal ke In Progress; jangan membuat card perbaikan baru.

| ID | Temuan dan langkah reproduksi | Ekspektasi | Hasil aktual / bukti | Prioritas usulan | Card asal yang perlu ditindaklanjuti |
|---|---|---|---|---|---|
| QA-01 | Login pembeli, buka /beranda. | Beranda tampil tanpa error. | HTTP 500, indikator debug; T15. | Tinggi | Card beranda dan production; nomor card serta pemilik perlu dikonfirmasi tim. |
| QA-02 | Login pembeli, buka /pengepul. | Daftar mitra tampil. | HTTP 500; respons awal menyebut tabel mitra_pengepul tidak tersedia; H20 dan T15. | Tinggi | Card pencarian pengepul 8.3 / PPLTIMB-150 dan kesiapan production. |
| QA-03 | Login pembeli, buka /aktivitas atau /aktivitas?f=belanja. | Pesanan dapat dilihat dan dikelola. | HTTP 500; pemeriksaan diagnostik menunjukkan tabel notifications tidak tersedia; T15 dan pemeriksaan lanjutan. | Tinggi | Card aktivitas dan notifikasi 11.2; nomor card/pemilik dikonfirmasi tim. |
| QA-04 | Login pembeli, buka /profil. | Profil dan tombol keluar dapat digunakan. | HTTP 500; diagnostik menunjukkan tabel streak_days tidak tersedia; T01. | Tinggi | Card streak 10.2 / PPLTIMB-179 dan kesiapan production. |
| QA-05 | Buka halaman yang gagal pada QA-01–QA-04. | Halaman error umum tanpa rincian internal. | Respons menampilkan exception/query dan rincian internal. Respons mentah tidak dipublikasikan. | Tinggi | Card kesiapan production 12.2; pemilik production menindaklanjuti. |
| QA-06 | Cari Kursi lalu buka detail barang demo 7. | Foto barang dapat dilihat. | Kartu menampilkan placeholder; foto utama detail tidak ditemukan; T10 dan bukti layar. | Sedang | Card foto barang / data foto demo; pastikan apakah berkas belum diunggah atau konfigurasi penyimpanannya bermasalah. |

Login admin pada T16 merupakan hambatan akses, belum dipastikan sebagai bug aplikasi. Tim perlu menyediakan akun admin uji yang valid agar A01–A03 dapat dilanjutkan.

### Data uji yang berubah dan pembatalan yang terhalang

- T17 menambahkan **satu pesan bertanda PPLTIMB-187** pada percakapan demo 1 antara pembeli dan penjual. Pesan tidak dikirim kepada pengguna nyata.
- Pada percobaan awal T12, COD sudah dipilih secara default. Klik Bayar sekarang mengirim pembuatan pesanan dan barang demo **Kursi Gaming Merah, /barang/7**, sesudahnya tampil sebagai **sudah dipesan**. Percobaan itu tidak digunakan sebagai bukti validasi kosong; validasi backend diulang dengan body kosong dan menghasilkan 422.
- **Tidak ada pembayaran yang dilakukan.** Nomor pesanan belum berhasil diperoleh. Daftar aktivitas, termasuk filter belanja, mengembalikan 500 sehingga pembatalan melalui alur aplikasi belum dapat dilakukan. Pemilik fitur/production perlu mengidentifikasi pesanan demo tersebut (dibuat sekitar **18.53 WIB, 15 Desember 2026**) dan memulihkan barang melalui pembatalan pesanan setelah akses tersedia. Jangan mereset seluruh database production untuk membersihkan satu data uji.
- Pembayaran dan perubahan status lanjutan tidak dilanjutkan sampai mode Sandbox dan akses pesanan dapat dipastikan.

### 12.1.3 — UAT dan tindak lanjut pemilik fitur

UAT bersama perwakilan pengguna atau dosen **belum dilakukan**. Eksekusi otomatis oleh agen bukan UAT. Gunakan daftar tugas berikut saat peserta hadir; catat waktu, perangkat, keberhasilan dan masukan asli peserta.

| Peserta / tanggal | Tugas UAT | Hasil aktual dan masukan | Tindak lanjut / pemilik |
|---|---|---|---|
| Belum tersedia | Cari barang, chat, pembelian Sandbox sampai selesai. | Belum dilakukan. | Setelah hambatan production dan pembayaran teratasi. |
| Belum tersedia | Cari pengepul dan selesaikan setoran uji. | Belum dilakukan. | Setelah QA-02 teratasi. |
| Belum tersedia | Pasang PWA di Android, gunakan online dan offline. | Belum dilakukan. | Siapkan Android fisik dan peserta. |
| Belum tersedia | Kelola mitra/laporan sebagai perwakilan admin. | Belum dilakukan. | Setelah akun admin uji tersedia. |

Perbaikan dilakukan pemilik card asal. Penguji mencatat masukan dan memverifikasi hasil setelah perubahan tersedia di production.

### 12.1.4 — Regresi dan kesiapan Sprint 2 Review

Regresi setelah perbaikan **belum dilakukan**, karena belum ada perbaikan production yang dikonfirmasi. Jalankan ulang T01, T10, T15 serta skenario terkait setelah perbaikan; lanjutkan alur yang semula terhalang. Catat versi deployment, tanggal, bukti dan hasil aktual sebelum menutup temuan.

| Temuan / versi perbaikan | Skenario uji ulang | Hasil dan bukti | Status penutupan |
|---|---|---|---|
| QA-01–QA-06 / belum tersedia | Sesuai langkah reproduksi di atas serta alur terkait. | Belum dilakukan. | Tetap terbuka dalam dokumentasi; belum diperbarui di Jira. |

**Kesiapan demo: belum memenuhi kriteria penerimaan.** Masih ada temuan prioritas tinggi, pengujian alur lengkap belum tuntas, Jira belum diperbarui, dan UAT belum dilakukan. Target penutupan semua temuan prioritas tinggi tetap sebelum Sprint 2 Review **Jumat, 18 Desember 2026**. Jadwal UAT/pengujian utama: 16–17 Desember; hasil awal ini tidak menyatakan kegiatan mendatang sudah terlaksana.
