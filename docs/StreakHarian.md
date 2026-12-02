# PPLTIMB-179 10.2 · Streak harian

## Aturan dan penyimpanan

`DailyStreak` adalah sumber perhitungan untuk Akun, Beranda, dan Streak.
Hari aktif menggunakan zona waktu Asia/Jakarta, 00.00–23.59 WIB.
Satu baris `streak_days` per pengguna/tanggal, dijaga unique constraint.
`streak_events` menyimpan sumber aktivitas dengan kunci unik pengguna/jenis/ID sumber;
pengiriman ulang event yang sama, termasuk hari berikutnya, tidak menambah streak.
Beberapa pesanan, listing, atau kombinasi aktivitas dalam satu hari tetap satu hari aktif.
Transaksi dan penguncian baris pengguna menyelaraskan pembaruan simultan.

- Konfirmasi pesanan manual dan `orders:process-auto` mencatat pembeli dan penjual.
- Listing baru yang diterbitkan dan draft yang pertama kali diterbitkan dihitung.
- Menyimpan draft, mengedit listing yang sudah terbit, login, dan chat tidak dihitung.
- Tanpa aktivitas kemarin: streak nol; aktivitas berikutnya memulai streak satu.
- Riwayat hari tetap disimpan setelah reset sehingga kalender dan rekor tidak hilang.
- Jumlah streak lama pada profil bukan bukti tanggal aktivitas, sehingga tidak dibuatkan riwayat palsu. Riwayat baru dimulai dari ledger ini.

## Integrasi setoran 9.3

Saat transaksi setoran berhasil berubah menjadi selesai, panggil dari backend tepercaya:

```php
app(\App\Services\DailyStreak::class)->record($pemilik, 'deposit_completed', $setoran->id);
```

Panggil dalam transaksi penyelesaian setoran, setelah validasi status dan kepemilikan.
Tidak ada endpoint publik untuk mengirim jenis aktivitas, tanggal, atau jumlah streak.
Adapter setoran belum dipasang karena modul 9.3 belum tersedia di checkout ini.

## Admin dan aturan

`/admin/aturan-streak` menggunakan `auth` dan `role:admin`.
Checkout ini belum memiliki middleware 8.1, maka `RequireRole` dan kolom `users.role`
ditambahkan sebagai dasar akses. Role tidak ada di fillable atau form profil/registrasi.
Pemberian role dilakukan oleh pengelola lewat prosedur administrasi tepercaya, bukan pengguna.
Saat 8.1 digabung, sesuaikan alias `role` ke middleware kanonis proyek.

Admin dapat memilih jenis aktivitas sah. Target level tetap 15 hari aktif sesuai acuan;
pengaturan level berada di luar cakupan aturan streak harian.
Batas satu hari dan reset setelah hari terlewat tetap wajib sesuai kriteria penerimaan.
Perubahan jenis berlaku prospektif: event lama tetap disimpan bersama keputusan eligibility.
Pengaktifan kembali aturan tidak menghitung ulang event yang sebelumnya dinonaktifkan.

## Tampilan dan integrasi 10.3

Layout dan aset mengikuti `../reloop-ecommerce-flow/streak.html` serta `profil.html`.
Path `ui/streak.html` pada tiket belum ada dalam checkout ini.
Status, kalender, rekor, dan badge tidak memakai angka contoh statis.
Badge streak diperoleh pada rekor 7/30/100 hari dan tetap dimiliki sesudah reset;
progres badge yang belum dimiliki memakai streak saat ini.
Setoran Pertama membaca event setoran selesai; 10 Terjual membaca pesanan selesai penjual.
Sebagai aturan awal yang dapat diubah admin, level naik setiap 15 hari aktif tercatat
(angka target mengikuti mockup); progres level tidak hilang saat streak putus.
Poin yang ditampilkan berasal dari profil; fitur ini tidak menambah hadiah poin baru.
10.3 dapat memakai ledger dan summary ini sebagai sumber, tanpa menggandakan kredit harian.

## Menjalankan

```text
php artisan migrate
php artisan schedule:run
```

Server harus menjalankan `schedule:run` setiap menit melalui cron/Task Scheduler,
atau `schedule:work` untuk pengembangan. Di `routes/console.php`, `streak:reset`
berjalan setiap 00.00 WIB dengan `withoutOverlapping`, di samping jadwal order yang ada.
Halaman menghitung status dari ledger walaupun scheduler terlambat, sehingga tidak
menampilkan angka lama. `streak:reset` menyelaraskan cache angka pada profil.

Fixture lokal hari kedua untuk Demo Pembeli (dua setoran simulasi terpisah tanggal):

```text
php artisan db:seed --class=StreakDemoSeeder
```

Fixture ini hanya local/testing, idempoten pada tanggal yang sama, dan tidak dijalankan
oleh DatabaseSeeder. Tidak mengubah role admin atau data akun lain.

## Validasi

`DailyStreakTest`: deduplikasi lintas jenis, replay lintas hari, batas tengah malam WIB,
reset database, mulai ulang, akses admin, validasi aturan, kalender hari kedua,
badge hari ketujuh, serta jadwal. `BarangTest` memeriksa draft/publikasi/edit;
`KelolaPesananTest` memeriksa penyelesaian manual + otomatis pada hari yang sama.

Validasi 2 Desember 2026: 106 tes / 536 assertions lulus pada suite streak,
barang, pesanan, profil, beranda, chat, dan keamanan autentikasi. Build Vite dan
kompilasi Blade berhasil. Login HTTP lokal lalu GET `/streak` dan `/profil`
menghasilkan 200; fixture menampilkan 2/7, dua hari di Akun, dan hanya satu badge
didapat (Setoran Pertama). CSS juga menghasilkan 200.

Judul PR: `PPLTIMB-179 10.2 · Streak harian`.
Branch aktif saat implementasi: `Reloop_Laula`; tidak ada push/PR yang dibuat oleh perubahan ini.
