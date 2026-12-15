# Pengujian ReLoop 12.1 (PPLTIMB-187)

Laporan utama Bab 7 dan tabel yang diisi sekarang berada di [Pengujian-Blackbox.md](Pengujian-Blackbox.md), mengikuti Tabel 33–37 pada laporan akhir. Dokumen ini menyimpan **riwayat pengujian production** T01–T23 tanggal 15 Desember 2026. Riwayat tersebut memakai Chrome headless melalui Playwright dan request HTTP, bukan Laravel Dusk. Hasilnya tidak boleh diberi label hasil Dusk.

Hasil otomasi baru menggunakan Laravel Dusk pada server loopback dengan database SQLite terpisah. PHPUnit dipakai untuk streak dan perubahan tanggal. Hasil lokal tidak menyatakan fitur production sudah lulus. Delapan baris manual menjadi pekerjaan tim dan tidak dijalankan dalam lingkup otomasi ini.

## Ringkasan riwayat production

- **23 skenario**: 19 Pass, 3 Fail, 1 Terhalang. Status berlaku per pemeriksaan, bukan seluruh alur end-to-end.
- **23 pemeriksaan HTTP pendukung**: 21 Pass, 2 Fail; cakupannya berbeda sehingga tidak dijumlahkan sebagai jumlah fitur.
- Bukti tersanitasi: [hasil browser](hasil-pengujian-12.1-browser.json) dan [hasil HTTP](hasil-pengujian-12.1-http.json).
- Versi kode production belum dipastikan. Status Jira, UAT, dan regresi tidak dianggap selesai.

## Eksekusi browser di production — 15 Desember 2026

### Metode pemeriksaan historis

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


## Pengelompokan temuan production dan tindak lanjut

Nomor berikut adalah nomor temuan dokumentasi, bukan tiket Jira. Belum ada pembaruan Jira yang diklaim. Temuan harus ditambahkan pada **card fitur asal**, bukan membuat card perbaikan baru.

| ID | Temuan | Bukti aktual dan batas kesimpulan | Prioritas usulan | Tindak lanjut |
|---|---|---|---|---|
| PROD-01 | Skema database production belum lengkap/sinkron | T01 dan T15: /profil, /beranda, /pengepul, /aktivitas mengembalikan 500. Diagnostik menyebut tabel streak_days, notifications, dan mitra_pengepul tidak tersedia. Migration untuk tabel tersebut ada di repo. Ini dikelompokkan sebagai **satu temuan**, dengan indikasi migration deployment belum dijalankan lengkap. Riwayat migrasi database belum diperiksa langsung. | Tinggi | Pemilik production 12.2 (PPLTIMB-185) bersama pemilik fitur terkait memeriksa migration dan deployment; penguji tidak mengubah skema production. |
| PROD-02 | Rincian exception dan query tampil pada halaman error | T15: indikator debug internal terdeteksi. Konsisten dengan mode debug aktif; nilai APP_DEBUG di konfigurasi server belum dibaca langsung. Respons error mentah tidak dipublikasikan. | Tinggi | Card kesiapan production 12.2 / PPLTIMB-185. |
| PROD-03 | Foto barang demo tampil sebagai placeholder | T10 membuktikan foto tidak tampil pada sampel production. Checkout main saat pemeriksaan memuat 59 berkas JPG demo dan satu manifest JSON; aksesornya mendukung path aset demo. Isi record foto pada database production belum diperiksa; penyebab belum terbukti sebagai bug kode. | Belum ditetapkan | Periksa data listing_photos, versi seeder dan ketersediaan aset deployment sebelum menentukan card asal. |

Login akun demo admin pada T16 ditolak. Ini merupakan hambatan akses yang perlu dikonfirmasi dengan pemilik akun; belum dibuktikan sebagai bug autentikasi.

## Data uji production yang perlu dipulihkan pemilik production

- Satu pesan bertanda PPLTIMB-187 ditambahkan pada percakapan demo 1 antara pembeli dan penjual (T17).
- Pada percobaan awal T12, COD sudah dipilih default. Klik Bayar sekarang mengirim pembuatan pesanan; barang demo **Kursi Gaming Merah, /barang/7**, sesudahnya tampil **dipesan**. Percobaan ini bukan bukti input kosong. Pengujian input kosong kemudian dijalankan ulang pada endpoint dan menghasilkan HTTP 422.
- **Tidak ada pembayaran yang dilakukan.** Nomor pesanan belum diperoleh; pembatalan terhalang halaman aktivitas yang error. Pemilik production perlu mengidentifikasi pesanan demo sekitar **18.53 WIB, 15 Desember 2026**, lalu membatalkannya melalui prosedur yang benar setelah akses tersedia. Jangan reset seluruh database production untuk membersihkan satu data uji.
- Otomasi Dusk baru tidak menggunakan data, akun, database maupun URL production tersebut.

## Pemetaan hasil historis ke Bab 7

| Riwayat | Baris Bab 7 yang terkait | Pemakaian yang benar |
|---|---|---|
| T02–T03 | T33-02 Negatif | Mendukung validasi login negatif. Hasil Dusk lokal yang baru dicatat terpisah di tabel utama. |
| T01 | T33-02 Positif | Autentikasi berhasil, tetapi halaman tujuan profil error; jangan mengubahnya menjadi Pass production. |
| T04–T12 | Tabel 34 | Bukti parsial pencarian, foto, checkout dan validasi; tidak membuktikan pembayaran Sandbox. |
| T13–T14 | T37-03 Negatif | Pemeriksaan akses tamu/pengguna biasa di production. |
| T15–T16 | Tabel 35 dan 37 | Bukti hambatan migration dan akun admin, bukan hasil seluruh fitur. |
| T17 | T34-04 Positif | Pesan dua akun terbukti; tawaran diterima sampai harga checkout belum diuji pada run historis ini. |
| T18–T22 | T33-04 Positif dan tambahan PWA | Hanya membuktikan manifest/worker/offline/cache di Chrome desktop; **tidak** membuktikan pemasangan Chrome Android. Baris Android tetap manual. |
| T23 | Pendukung autentikasi | Logout endpoint dan akses profil setelah logout diperiksa. |

## Batas penyelesaian tugas

Jadwal utama adalah 16–17 Desember 2026 dan Sprint 2 Review pada 18 Desember. Hasil lokal yang lulus tidak menutup temuan production. UAT bersama peserta dan regresi setelah perbaikan belum dilakukan, dan berada di luar eksekusi otomatis ini. Penutupan bug hanya dilakukan setelah pemilik fitur memperbaiki dan bukti uji ulang tersedia.
