# Panduan Demo ReLoop (Dua Alur Utama)

Panduan ini disusun untuk mendemokan dua alur inti ReLoop secara *end-to-end*: **Belanja Barang Bekas** dan **Setor Sampah ke Pengepul**, beserta daftar akun demo dan persiapan sebelum presentasi.

---

## 1. Persiapan Sebelum Demo

1. **Reset data demo ke kondisi awal** (opsional jika ingin mulai dari data bersih):
   - Lokal: `php artisan demo:reset`
   - Laravel Cloud (menu **Commands**): `php artisan demo:reset --force`
2. **Siapkan dua sesi browser berbeda** agar perpindahan antar peran berjalan cepat tanpa bolak-balik logout:
   - **Browser 1 (Normal)**: masuk sebagai `pembeli@reloop.test` (Pembeli / Penyetor).
   - **Browser 2 (Incognito / Profil lain)**: masuk sebagai `penjual@reloop.test` untuk Alur 1, lalu ganti ke `hijaulestari@reloop.test` untuk Alur 2 (dan `admin@reloop.test` jika ingin menunjukkan panel admin).
3. **Buka [Midtrans Payment Simulator](https://simulator.sandbox.midtrans.com/)** di tab terpisah untuk mensimulasikan pelunasan pembayaran Sandbox.

---

## 2. Daftar Akun Demo

Kata sandi semua akun demo: **`password`**.

| Peran | Email | Lokasi | Peran dalam Demo |
|---|---|---|---|
| **Pembeli / Penyetor** | `pembeli@reloop.test` | Beji, Kota Depok | Belanja barang bekas (Alur 1) & setor sampah ke pengepul (Alur 2) |
| **Penjual** | `penjual@reloop.test` | Paledang, Kota Bogor | Menjual barang bekas, respons tawaran, & serahkan pesanan (Alur 1) |
| **Pengepul (Terverifikasi)** | `hijaulestari@reloop.test` | Kukusan, Beji (melayani Beji, Pancoran Mas, Sukmajaya) | Menerima, menjadwalkan, menimbang, & membayar order setor (Alur 2) |
| **Pengepul (Terverifikasi)** | `daurjaya@reloop.test` | Depok Jaya, Pancoran Mas (melayani Pancoran Mas, Beji) | Alternatif mitra pembanding di pencarian pengepul Beji |
| **Pengepul (Menunggu)** | `pengepul@reloop.test` | Beji, Kota Depok | Contoh mitra menunggu verifikasi (belum muncul di pencarian sampai diverifikasi admin) |
| **Admin** | `admin@reloop.test` | — | Verifikasi mitra, dashboard statistik, moderasi laporan, aturan streak & badge |

---

## 3. Alur 1 — Belanja Barang Bekas

**Aktor:** Pembeli (`pembeli@reloop.test`) dan Penjual (`penjual@reloop.test`).

### Langkah-langkah Demo

1. **Masuk & Jelajah Barang (Pembeli)**
   - Login sebagai `pembeli@reloop.test` di `/masuk` → otomatis masuk ke aplikasi, lalu buka **Beranda** (`/beranda`) atau **Cari** (`/cari`).
   - Tunjukkan filter kategori barang bekas (mis. *Elektronik & Gadget*, *Perabot*, *Buku*), kondisi, dan pengurutan harga.
   - Pilih salah satu barang aktif milik Demo Penjual (mis. *Laptop Bekas ASUS VivoBook 14* atau *Paket Buku Pemrograman*) untuk membuka halaman detail barang.

2. **Chat & Tawar Harga — Opsional (Pembeli & Penjual)**
   - Di detail barang, Pembeli klik **Tawar** (atau **Chat**) untuk membuka ruang chat Livewire (`/pesan`).
   - Pembeli mengajukan harga tawaran di bawah harga asli (berlaku 24 jam).
   - Di Browser 2 (Penjual `penjual@reloop.test`), buka **Pesan** (`/pesan`), lihat tawaran masuk secara real-time, lalu klik **Terima**.

3. **Checkout Pesanan (Pembeli)**
   - Kembali ke Browser 1 (Pembeli), klik **Beli sekarang** (atau tombol checkout dari tawaran yang diterima) menuju `/barang/{listing}/checkout`.
   - Pilih metode serah terima (**Ketemuan / COD**, **Ambil di tempat penjual**, atau **Kirim**), tunjukkan ringkasan harga dan keterangan dana aman tertahan (*escrow*), lalu klik **Lanjut ke Pembayaran**.
   - Status pesanan menjadi **Menunggu pembayaran** dan status barang terkunci (**Dipesan**).

4. **Pembayaran Midtrans Sandbox (Pembeli)**
   - Klik **Bayar sekarang** hingga popup **Midtrans Snap** muncul.
   - Pilih metode pembayaran (mis. **BCA Virtual Account** atau **QRIS**), salin nomor VA / kode QR.
   - Buka tab [Midtrans Payment Simulator](https://simulator.sandbox.midtrans.com/), pilih metode yang sesuai, tempel nomor VA/QR, lalu klik **Pay**.
   - Webhook Midtrans (`POST /api/midtrans/webhook`) memperbarui status pesanan secara otomatis menjadi **Dibayar** (dana ditahan oleh ReLoop).

5. **Serah Terima & Konfirmasi Selesai (Penjual → Pembeli)**
   - Di Browser 2 (Penjual), buka **Aktivitas** (`/aktivitas` → tab **Berjalan** → filter **Jualan**) → buka detail pesanan → klik **Tandai Diserahkan**.
   - Di Browser 1 (Pembeli), buka **Aktivitas** (`/aktivitas` → tab **Berjalan** → filter **Belanja**) → buka detail pesanan → klik **Konfirmasi Diterima**.
   - Status pesanan berubah menjadi **Selesai**: komisi platform 3% dihitung, barang menjadi **Terjual**, dan **streak harian** kedua pengguna tercatat.

6. **Rating & Ulasan Penjual (Pembeli)**
   - Dari detail pesanan selesai, Pembeli klik **Beri Ulasan**, pilih bintang (1–5) dan tulis komentar, lalu kirim.
   - Rating rata-rata penjual langsung diperbarui di halaman profil penjual.

---

## 4. Alur 2 — Setor Sampah ke Pengepul

**Aktor:** Penyetor (`pembeli@reloop.test`, berlokasi di Beji) dan Pengepul (`hijaulestari@reloop.test`, Bank Sampah Hijau Lestari).

### Langkah-langkah Demo

1. **Cari Pengepul Terdekat (Penyetor)**
   - Di Browser 1 (`pembeli@reloop.test`), klik menu setor sampah di Beranda atau buka `/pengepul`.
   - Tunjukkan bahwa pencarian otomatis memfilter mitra **terverifikasi** yang melayani kecamatan **Beji** (*Bank Sampah Hijau Lestari* dan *CV Daur Jaya*; mitra yang masih *menunggu* seperti *Bank Sampah Demo Beji* tidak muncul).
   - Coba filter jenis sampah (mis. **Plastik**), lalu buka profil **Bank Sampah Hijau Lestari** untuk melihat daftar harga per kg, jam operasional, layanan, dan rating.

2. **Buat Order Setor (Penyetor)**
   - Klik **Setor ke pengepul ini** menuju form order setor (`/pengepul/{mitra}/setor`).
   - Pilih jenis sampah **Plastik** (`Rp 3.500/kg` — harga ini dikunci saat order dibuat).
   - Isi perkiraan berat (mis. klik quick chip **5 kg** → estimasi otomatis `Rp 17.500`).
   - Pilih metode **Jemput ke Rumah** (aktif karena Beji termasuk area layanan Hijau Lestari; atau **Antar Sendiri ke Lapak**), isi patokan/catatan, lalu kirim order.
   - Order tercatat dengan status awal **Menunggu konfirmasi** dan langsung terlihat di halaman **Aktivitas** (`/aktivitas` → **Setor**).

3. **Terima Order & Atur Jadwal Penjemputan (Pengepul)**
   - Di Browser 2, masuk sebagai `hijaulestari@reloop.test`.
   - Buka halaman **Aktivitas** (`/aktivitas` → tab **Berjalan** → filter **Menunggu**).
   - Klik **Proses** pada order Plastik dari Demo Pembeli untuk membuka halaman proses order (`/mitra/order-setor/{orderNumber}`).
   - Klik **Terima Order** → konfirmasi di dialog terima (dengan opsi lanjut atur jadwal dicentang) → atur **Tanggal & Rentang Waktu Penjemputan** di dialog jadwal lalu simpan.
   - Status berubah menjadi **Diterima** dan jadwal penjemputan langsung tampil di sisi pengepul maupun penyetor.

4. **Input Berat Aktual & Nilai Bayar (Pengepul)**
   - Pada form **Timbang Berat Aktual & Nilai Bayar**, masukkan berat hasil timbangan asli (mis. **`5,2 kg`**).
   - Tunjukkan perhitungan real-time: **`5,2 kg × Rp 3.500 = Rp 18.200`** (menggunakan harga terkunci saat order dibuat, **bebas komisi platform**).
   - Pilih metode pembayaran ke penyetor:
     - **Tunai di tempat**, atau
     - **Transfer** (memakai Midtrans Snap Sandbox — dapat dilunasi lewat Midtrans Payment Simulator).
   - Klik **Simpan Timbangan & Hitung Bayar** → status berubah menjadi **Ditimbang**.

5. **Pembayaran & Konfirmasi Selesai (Pengepul → Penyetor)**
   - Pengepul menyelesaikan pencatatan pembayaran (tunai / transfer Snap) dan menandai pembayaran siap.
   - Di Browser 1 (Penyetor), buka detail order setor → klik **Uang Sudah Diterima** (atau selesaikan konfirmasi sesuai alur) → status order menjadi **Selesai**.
   - **Streak harian** bertambah dan badge **Setoran Pertama** terbuka (cek di halaman **Streak** `/streak` atau **Akun** `/profil`).

6. **Riwayat Setoran & Rating Pengepul (Penyetor)**
   - Penyetor membuka **Riwayat Setoran** (atau tab **Riwayat** di **Aktivitas**), melihat total berat & pendapatan setoran, lalu memberi **Rating & Ulasan** untuk *Bank Sampah Hijau Lestari*.

---

## 5. Skenario Tambahan (Opsional — Panel Admin)

Jika waktu demo mencukupi, login sebagai `admin@reloop.test` untuk memperlihatkan:
- **Dashboard Admin** (`/admin/dashboard`): ringkasan metrik pengguna, listing, pesanan, setoran, dan moderasi.
- **Verifikasi Mitra Pengepul** (`/admin/mitra`): verifikasi *Bank Sampah Demo Beji* (`pengepul@reloop.test`) dari status *Menunggu* ke *Terverifikasi* (atau tolak dengan alasan) sehingga langsung muncul di pencarian pengguna.
- **Moderasi & Sengketa** (`/admin/moderasi`): tinjau laporan pengguna dan keputusan sengketa.
- **Aturan Streak & Badge** (`/admin/streak-rules` & `/admin/badge`): atur aktivitas sah streak dan daftar badge.
