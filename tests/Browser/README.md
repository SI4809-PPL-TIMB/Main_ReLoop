# Otomasi Bab 7 (PPLTIMB-187)

Satu file tes per kelompok tabel: `FiturUmumTest`, `FiturMarketplaceTest`,
`FiturDaurUlangTest`, dan `FiturAdminTest`. Streak Tabel 36 berada di
`tests/Feature/BlackboxStreakTest.php`, karena perubahan waktu pada proses Dusk
tidak mengubah waktu proses server aplikasi.

## Lingkungan lokal

1. Jalankan `composer install`, `npm ci`, dan `npm run build`.
2. Salin `.env.dusk.example` menjadi `.env.dusk.local`, isi `APP_KEY` lokal dan
   path absolut ke **database/dusk.sqlite** pada checkout ini. Buat file SQLite
   kosong tersebut. Siapkan `.env` lokal dengan URL dan database tes yang sama.
3. Jalankan `php artisan dusk:chrome-driver --detect` dan `php artisan storage:link`.
4. Jalankan server `php artisan serve --host=127.0.0.1 --port=8187 --no-reload`.
5. Jalankan `php artisan dusk --without-tty`. Set `DUSK_CHROME_BINARY` bila Chrome
   tidak ditemukan otomatis. Ekspor CSV memakai direktori unduhan lokal khusus.

`DuskTestCase` menolak target selain loopback, environment selain local/testing,
driver selain SQLite, dan database selain file `database/dusk.sqlite` tersebut.
Pemeriksaan dilakukan sebelum trait `DatabaseMigrations` dapat menghapus tabel.
Jangan arahkan konfigurasi ini ke database production atau database kerja biasa.
Setiap skenario membuat fixture lokal sendiri; ini bukan hasil production.
Banner pemasangan, bila muncul, ditutup melalui tombol UI pada awal skenario.
Tes menunggu animasi UI selesai sebelum berinteraksi, tanpa menyembunyikan UI.

## Streak dan bukti

Jalankan berurutan, jangan menjalankan dua proses Dusk pada port ChromeDriver
yang sama secara bersamaan:

```sh
php vendor/bin/phpunit --filter=BlackboxStreakTest --testdox
php artisan dusk --without-tty
php artisan dusk --without-tty tests/Browser/Support/StreakEvidenceRenderer.php
```

PHPUnit memakai SQLite `:memory:` sesuai `phpunit.xml`. Tes streak menyimpan
respons HTTP yang benar-benar dihasilkan ketika waktu dikendalikan. Perintah
renderer terakhir menggunakan Dusk untuk mengambil screenshot respons tersimpan
tersebut dengan JavaScript halaman dinonaktifkan. Screenshot itu **bukan**
pengujian waktu pada server Dusk dan ditandai sebagai bukti render respons PHPUnit.

Screenshot terpilih disalin ke `docs/bukti-12.1/T<tabel>-<no>-<type>.png`.
Status dan evidence diisi pada `docs/Pengujian-Blackbox.md`. Log mentah, HTML
respons, unduhan CSV, cookie, `.env.dusk.local`, vendor dan file SQLite tidak
di-commit. Skenario manual yang ditugaskan kepada tim tidak dijalankan oleh suite.
