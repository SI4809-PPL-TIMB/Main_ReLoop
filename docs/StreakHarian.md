# Streak harian (10.2)

Streak memakai tanggal Asia/Jakarta. Aktivitas diterbitkan dan pesanan selesai dicatat maksimal sekali per pengguna per tanggal; pembeli dan penjual menerima catatan masing-masing. Draft, login dan pesan chat tidak dihitung. Pencatatan dilakukan dalam transaksi dengan kunci pengguna dan batas unik database. Pembatalan transaksi pesanan juga membatalkan catatan streak.

Admin dapat mengaktifkan jenis aktivitas untuk kejadian berikutnya melalui `/admin/aturan-streak`. Perubahan aturan tidak mengubah catatan historis. Saat migrasi 10.2 pertama kali dijalankan, seluruh hitungan streak lama direset ke nol dan tanggal aktivitas terakhir dikosongkan karena riwayat harian lama tidak tersedia. Aktivitas sah berikutnya memulai streak dari satu. Reset ini tidak dapat dipulihkan dengan rollback migrasi; simpan cadangan database bila angka lama masih diperlukan.

Jadwal `streak:reset-expired` berjalan setiap hari pukul 00.00 WIB. Scheduler Laravel perlu dijalankan setiap menit di server menggunakan `php artisan schedule:run`; contoh cron: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`. Tampilan tetap menghitung streak kedaluwarsa sebagai nol meskipun scheduler terlambat. Perintah reset dapat dijalankan ulang dengan aman.

Setoran belum terhubung karena 10.2 mensyaratkan integrasi setelah 9.3. Setelah 9.3 menetapkan titik setoran sah selesai, panggil `app(StreakService::class)->record($order->user_id, StreakService::DEPOSIT)` di dalam transaksi penyelesaian yang sesuai. Jangan menyambungkan titik penyelesaian 9.2 sebelum syarat 9.3 dipastikan. Aturan `deposit_enabled` disediakan agar 9.3 dapat menghormati pengaturan admin.

Pengujian: `php artisan test --filter=StreakTest`. Aturan badge dan level, serta aset badge dari mockup, termasuk 10.3 dan tidak diimplementasikan pada 10.2.
