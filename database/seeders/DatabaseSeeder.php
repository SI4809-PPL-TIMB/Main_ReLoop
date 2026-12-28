<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Listing;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // 1. Jalankan seeder wilayah dan kategori terlebih dahulu
        $this->call([
            WilayahSeeder::class,
            CategorySeeder::class,
        ]);

        // 2. Akun demo
        $this->seedDemoAccounts();

        // 3. Barang dummy milik akun penjual
        $this->call([
            ListingSeeder::class,
            BarangDemoSeeder::class,
        ]);

        // 4. Pesanan demo untuk testing alur kelola pesanan (7.2)
        $this->call(OrderSeeder::class);

        // 5. Data simulasi pengepul: akun, harga, area, jam (8.2 · docs/DataDemoPengepul.md)
        $this->call(MitraPengepulSeeder::class);
    }

    private function seedDemoAccounts(): void
    {
        // Ambil kelurahan representatif untuk lokasi demo (nama "Beji" ada di banyak provinsi setelah wilayah:impor)
        $kelBeji        = DemoWilayah::kelurahan([DemoWilayah::KOTA_DEPOK, 'Beji', 'Beji']);
        $kelBogorTengah = DemoWilayah::kelurahan([DemoWilayah::KOTA_BOGOR, 'Bogor Tengah', 'Paledang']);

        // -----------------------------------------------
        // Akun Demo Pembeli
        // -----------------------------------------------
        $buyer = User::firstOrCreate(['email' => 'pembeli@reloop.test'], [
            'name'     => 'Demo Pembeli',
            'email'    => 'pembeli@reloop.test',
            'phone'    => '081200000001',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        Profile::firstOrCreate(['user_id' => $buyer->id], [
            'user_id'      => $buyer->id,
            'kelurahan_id' => $kelBeji,
            'bio'          => 'Akun demo untuk role pembeli di ReLoop.',
            'avg_rating'   => 0.00,
            'total_sold'   => 0,
            'streak_count' => 0,
            'level'        => 1,
            'total_points' => 0,
        ]);

        // -----------------------------------------------
        // Akun Demo Penjual
        // -----------------------------------------------
        $seller = User::firstOrCreate(['email' => 'penjual@reloop.test'], [
            'name'     => 'Demo Penjual',
            'email'    => 'penjual@reloop.test',
            'phone'    => '081200000002',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        Profile::firstOrCreate(['user_id' => $seller->id], [
            'user_id'      => $seller->id,
            'kelurahan_id' => $kelBogorTengah,
            'bio'          => 'Akun demo untuk role penjual di ReLoop.',
            'avg_rating'   => 4.80,
            'total_sold'   => 5,
            'streak_count' => 3,
            'streak_last_at' => now()->toDateString(),
            'level'        => 2,
            'total_points' => 150,
        ]);

        // -----------------------------------------------
        // 8.1 · Akun Demo Admin (akun pengepul ada di MitraPengepulSeeder)
        // -----------------------------------------------
        $admin = User::firstOrCreate(['email' => 'admin@reloop.test'], [
            'name'     => 'Demo Admin',
            'password' => Hash::make('password'),
        ]);
        // role & email_verified_at tidak fillable, jadi diisi terpisah
        $admin->forceFill(['role' => User::ADMIN, 'email_verified_at' => $admin->email_verified_at ?? now()])->save();

        // -----------------------------------------------
        // Contoh listing dari penjual demo
        // -----------------------------------------------
        $catElektronik = Category::where('slug', 'elektronik')->first();
        $catBuku       = Category::where('slug', 'buku')->first();

        if ($catElektronik) {
            $laptop = Listing::firstOrCreate(['user_id' => $seller->id, 'title' => 'Laptop Bekas ASUS VivoBook 14 — Mulus'], [
                'user_id'       => $seller->id,
                'category_id'   => $catElektronik->id,
                'kelurahan_id'  => $kelBogorTengah,
                'title'         => 'Laptop Bekas ASUS VivoBook 14 — Mulus',
                'description'   => 'Laptop bekas kondisi baik, masih bergaransi resmi 6 bulan. Sudah diupgrade RAM 16GB + SSD 512GB. Cocok untuk kuliah/kerja.',
                'price'         => 3500000,
                'is_negotiable' => true,
                'condition'     => 'baik',
                'condition_note'=> null,
                'status'        => 'aktif',
                'published_at'  => now(),
            ]);
            DemoListingPhotos::attach($laptop, 'laptop-asus');
        }

        if ($catBuku) {
            $books = Listing::firstOrCreate(['user_id' => $seller->id, 'title' => 'Paket Buku Pemrograman Laravel & Vue.js'], [
                'user_id'       => $seller->id,
                'category_id'   => $catBuku->id,
                'kelurahan_id'  => $kelBogorTengah,
                'title'         => 'Paket Buku Pemrograman Laravel & Vue.js',
                'description'   => 'Bundle 3 buku: Laravel Up & Running (edisi 3), Vue.js in Action, dan Full-Stack Vue with GraphQL. Kondisi baik, tidak ada coretan.',
                'price'         => 150000,
                'is_negotiable' => true,
                'condition'     => 'baik',
                'condition_note'=> 'Sampul buku pertama sedikit lecek.',
                'status'        => 'aktif',
                'published_at'  => now(),
            ]);
            DemoListingPhotos::attach($books, 'buku-pelajaran');
        }

        $this->command->info('✅ Akun demo berhasil dibuat:');
        $this->command->table(
            ['Role', 'Email', 'Password'],
            [
                ['Pembeli', 'pembeli@reloop.test', 'password'],
                ['Penjual', 'penjual@reloop.test', 'password'],
                ['Admin', 'admin@reloop.test', 'password'],
                ['Pengepul', 'pengepul@reloop.test', 'password'],
            ]
        );
    }
}
