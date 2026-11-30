# Testing Proses Order Setor (Story 9.2 / Task 9.2.4)

Dokumen pencatatan hasil pengujian otomatis (*feature test*) untuk **Task 9.2.4: Testing proses order setor** (Story `PPLTIMB-178`).

## Ringkasan Eksekusi Test

- **Perintah Eksekusi**: `php artisan test --filter="ProsesOrderSetor" --testdox`
- **Uji Regresi Terkait**: `php artisan test --filter="ProsesOrderSetor|OrderSetorTest|MitraPengepulTest|CariPengepulTest"` (**62 test, 520 assertions — 0 FAIL**)
- **Lingkungan Pengujian**: PHP 8.2.12, PHPUnit 11.5.57 (Laravel 12 in-memory SQLite, session array, cache array)
- **Total Skenario 9.2**: 22 Skenario (*feature test* + Livewire)
- **Hasil**: **22 PASS, 0 FAIL (100% Berhasil)**
- **Status Bug Jira**: Tidak ada Bug yang perlu dibuat karena seluruh skenario lulus (*PASS*).

---

## Tabel Hasil Pengujian per Skenario (PASS / FAIL)

### A. Terima, Tolak, dan Jadwalkan Order

| No | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil | Status |
|---|---|---|---|---|---|
| 1 | **Terima order setor** | Pengepul pemilik menerima order berstatus `menunggu` (HTTP POST & Livewire). | Status berubah menjadi `diterima`, `confirmed_at` terisi; tidak dapat diterima ulang (422). | Status berubah ke `diterima` dengan `confirmed_at` valid; klik ulang ditolak 422. | **PASS** |
| 2 | **Tolak order tanpa / alasan terlalu pendek** | Pengepul menolak order dengan alasan kosong atau < 5 karakter. | Validasi gagal (`alasan` / `alasanTolak`), status tetap `menunggu`. | Error validasi muncul, status order tidak berubah. | **PASS** |
| 3 | **Tolak order dengan alasan valid** | Pengepul menolak order dengan alasan valid (HTTP POST & dialog Livewire). | Status berubah menjadi `ditolak`, `cancel_reason` & `cancelled_at` tersimpan dan tampil di UI. | Status `ditolak`, alasan tersimpan dan ditampilkan pada banner merah. | **PASS** |
| 4 | **Jadwal penjemputan (metode Jemput)** | Pengepul mengatur dan memperbarui tanggal, jam mulai–selesai, dan catatan penjemputan pada status `diterima`. | Jadwal tersimpan dan dapat diperbarui; tanggal kemarin dan `jam_selesai <= jam_mulai` ditolak validasi. | Jadwal tersimpan/diperbarui dengan benar; tanggal lampau dan jam tidak valid ditolak. | **PASS** |
| 5 | **Jadwal penjemputan ditolak pada metode Antar Sendiri** | Pengepul mencoba mengatur jadwal pada order `metode = antar` (HTTP POST & Livewire). | Aksi ditolak (422 / modal jadwal tidak terbuka) dan kolom jadwal tetap `null`. | Ditolak 422 pada endpoint dan modal jadwal tidak terbuka di Livewire. | **PASS** |

### B. Nilai Bayar dari Berat Aktual × Harga Terkunci

| No | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil | Status |
|---|---|---|---|---|---|
| 6 | **Perhitungan nilai bayar berat desimal & harga terkunci** | Harga di `mitra_harga` diubah setelah order dibuat (Rp 3.500 → Rp 12.000), lalu input berat aktual `2,75 kg` dan koreksi ke `4,5 kg`. | Nilai bayar tetap memakai harga terkunci 9.1 (`2,75 × 3.500 = Rp 9.625`, `4,5 × 3.500 = Rp 15.750`) tanpa potongan komisi. | `total_aktual` tercatat tepat `9625` dan `15750` memakai `harga_per_kg` terkunci. | **PASS** |
| 7 | **Preview nilai bayar real-time di Livewire** | Ubah input `beratAktual` menjadi `6,5 kg` pada form timbang Livewire saat harga mitra sudah diubah. | Tampilan real-time menghitung `6,5 × 3.500 = Rp 22.750` dan menyimpan nilai yang sama saat submit. | UI menampilkan `Rp 22.750` dan tersimpan `total_aktual = 22750`. | **PASS** |
| 8 | **Validasi berat aktual tidak valid** | Input berat kosong, `0`, `-1.5`, `5001`, dan teks non-angka. | Validasi gagal (`berat_aktual`), status tetap `diterima`, `berat_aktual` tetap `null`. | Semua input tidak valid ditolak dan status tidak berubah. | **PASS** |

### C. Pembatasan Akses (403) — Pengepul Lain & Pengguna Biasa

| No | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil | Status |
|---|---|---|---|---|---|
| 9 | **Pengguna biasa (termasuk customer pembuat order) & admin ditolak 403** | Akses seluruh endpoint `/mitra/order-setor*` dan komponen Livewire `ProsesOrderSetor` dengan akun `pengguna` dan `admin`. | Ditolak **403 Forbidden** oleh middleware `peran:pengepul` dan guard Livewire. | Semua endpoint dan komponen mengembalikan **403 Forbidden**. | **PASS** |
| 10 | **Pengepul lain ditolak 403** | Pengepul B mengakses/memproses order milik Mitra A pada semua endpoint (`show`, `terima`, `tolak`, `jadwal`, `timbang`, `selesai`) dan mount langsung Livewire `DashboardPengepul` / `ProsesOrderSetor`. | Ditolak **403 Forbidden**, order Mitra A tidak muncul di daftar Pengepul B dan status tidak berubah. | Semua percobaan mengembalikan **403 Forbidden** dan data Mitra A tetap utuh. | **PASS** |
| 11 | **Tamu & order tidak ditemukan** | Guest mengakses `/mitra/order-setor`; pengepul mengakses nomor order tidak ada. | Guest diarahkan ke `/masuk` (302); order tidak ada mengembalikan **404 Not Found**. | Guest redirect ke `/masuk` dan order tidak ada mengembalikan 404. | **PASS** |

### D. Perubahan Status Sesuai Tahap & Proteksi Transisi

| No | Skenario Pengujian | Deskripsi / Aksi | Ekspektasi | Hasil | Status |
|---|---|---|---|---|---|
| 12 | **Alur lengkap metode Jemput** | `menunggu` → Terima (`diterima`) → Jadwal (`diterima`) → Timbang (`ditimbang`) → Selesai (`selesai`). | Setiap tahap mengubah status dan mengisi timestamp (`confirmed_at`, `weighed_at`, `completed_at`). | Seluruh transisi dan timestamp tercatat berurutan hingga `selesai`. | **PASS** |
| 13 | **Alur lengkap metode Antar Sendiri** | `menunggu` → Terima (`diterima`) → Timbang (`ditimbang`) → Selesai (`selesai`) tanpa tahap jadwal. | Status berubah sesuai tahap hingga `selesai` tanpa perlu jadwal penjemputan. | Transisi berjalan mulus hingga `selesai`. | **PASS** |
| 14 | **Proteksi loncat tahap & terminal state** | Coba langsung timbang/selesai saat `menunggu`, selesai saat `diterima`, atau memproses ulang order `ditolak`, `dibatalkan`, `selesai`. | Semua transisi ilegal ditolak (422) dan status di database tidak berubah. | Semua transisi ilegal mengembalikan 422 dan status tetap utuh. | **PASS** |
| 15 | **Dashboard Pengepul, filter Livewire & akses di Aktivitas** | Render `/mitra/order-setor`, filter status/metode/pencarian; cek order masuk tampil di halaman `/aktivitas` pengepul dan tidak di `/profil` (Akun). | Daftar terfilter akurat sesuai milik mitra; order setor masuk & tautan Dashboard tampil di `/aktivitas` khusus pengepul dan tidak tampil di `/profil`. | Filter, tampilan di `/aktivitas`, dan penghapusan dari `/profil` berjalan sesuai ekspektasi. | **PASS** |

---

## Log Output Pengujian Otomatis

```text
Proses Order Setor (Tests\Feature\ProsesOrderSetor)
 ✔ Terima order mengubah status menunggu ke diterima
 ✔ Tolak order mewajibkan alasan minimal 5 karakter
 ✔ Jadwal penjemputan validasi tanggal jam dan pembaruan jadwal
 ✔ Jadwal penjemputan ditolak untuk metode antar sendiri
 ✔ Nilai bayar dihitung benar dari berat aktual kali harga terkunci
 ✔ Validasi berat aktual menolak nilai tidak valid
 ✔ Pengguna biasa dan admin mendapat 403 pada semua endpoint dan livewire
 ✔ Pengepul lain mendapat 403 pada semua endpoint dan komponen livewire
 ✔ Order tidak ditemukan mengembalikan 404
 ✔ Alur status metode antar sendiri tanpa jadwal hingga selesai
 ✔ Terminal state ditolak dibatalkan dan selesai tidak dapat diproses lagi

Proses Order Setor Backend (Tests\Feature\ProsesOrderSetorBackend)
 ✔ Middleware role pengepul membatasi akses guest pengguna dan admin
 ✔ Pengepul lain tidak bisa melihat atau memproses order milik mitra lain
 ✔ Pengepul dapat menerima order menunggu dan tidak bisa terima ulang
 ✔ Tolak order wajib alasan dan mengubah status menjadi ditolak
 ✔ Jadwal penjemputan hanya untuk metode jemput dan status diterima
 ✔ Input berat aktual memakai harga terkunci dari 9 1 meski harga mitra berubah
 ✔ Alur lengkap tahap order setor dari menunggu hingga selesai

Proses Order Setor Ui (Tests\Feature\ProsesOrderSetorUi)
 ✔ Halaman dashboard pengepul merender livewire dan memfilter order
 ✔ Livewire proses order terima jadwal timbang dan selesai
 ✔ Livewire dialog tolak mewajibkan alasan dan menampilkan status ditolak
 ✔ Order setor masuk tampil di aktivitas pengepul dan tidak di akun

OK (22 tests, 234 assertions)
```
