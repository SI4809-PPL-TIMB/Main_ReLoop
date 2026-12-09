<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Listing;
use App\Models\MitraPengepul;
use App\Models\Order;
use App\Models\OrderSetor;
use App\Models\Payment;
use App\Models\User;
use App\Models\WilayahKelurahan;
use Carbon\Carbon;
use Database\Seeders\CategorySeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 11.3.4 · Pengujian Dashboard Admin: statistik transaksi & setoran, filter tanggal, ekspor CSV, dan hak akses.
 */
class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $pengguna;
    private User $penjual;
    private User $pengepul;
    private MitraPengepul $mitra;
    private Category $kategoriBekas;
    private Category $kategoriDaur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([WilayahSeeder::class, CategorySeeder::class]);

        $this->admin = tap(User::factory()->create(['name' => 'Admin ReLoop', 'email' => 'admin@reloop.test']), function (User $u) {
            $u->forceFill(['role' => User::ADMIN])->save();
        });

        $this->pengguna = User::factory()->create(['name' => 'Budi Pembeli', 'email' => 'budi@reloop.test']);
        $this->pengguna->profile()->create();

        $this->penjual = User::factory()->create(['name' => 'Siti Penjual', 'email' => 'siti@reloop.test']);
        $this->penjual->profile()->create();

        $this->pengepul = tap(User::factory()->create(['name' => 'Andi Pengepul', 'email' => 'andi@reloop.test']), function (User $u) {
            $u->forceFill(['role' => User::PENGEPUL])->save();
        });

        $kelurahan = WilayahKelurahan::first();
        $this->mitra = $this->pengepul->mitra()->create([
            'nama_usaha'   => 'Bank Sampah Hijau Lestari',
            'telepon'      => '081311110001',
            'alamat'       => 'Jl. Kukusan Raya No. 21',
            'kelurahan_id' => $kelurahan?->id,
        ]);
        $this->mitra->verifikasi(MitraPengepul::TERVERIFIKASI, $this->admin);

        $this->kategoriBekas = Category::where('type', 'bekas')->firstOrFail();
        $this->kategoriDaur = Category::where('type', 'daur_ulang')->firstOrFail();
    }

    private function buatListing(string $judul = 'Kursi Kayu Jati', int $harga = 300000): Listing
    {
        return Listing::create([
            'user_id'       => $this->penjual->id,
            'category_id'   => $this->kategoriBekas->id,
            'title'         => $judul,
            'description'   => 'Barang bekas berkualitas baik.',
            'price'         => $harga,
            'condition'     => 'baik',
            'status'        => Listing::DIPESAN,
            'is_negotiable' => true,
        ]);
    }

    private function buatOrder(
        string $orderNumber,
        string $status,
        int $price,
        Carbon $createdAt,
        ?int $platformFee = null,
        string $judulBarang = 'Kursi Kayu Jati'
    ): Order {
        $listing = $this->buatListing($judulBarang, $price);

        $order = Order::create([
            'order_number'     => $orderNumber,
            'listing_id'       => $listing->id,
            'buyer_id'         => $this->pengguna->id,
            'seller_id'        => $this->penjual->id,
            'agreed_price'     => $price,
            'delivery_method'  => Order::DELIVERY_COD,
            'delivery_address' => 'Alun-Alun Bogor',
            'status'           => $status,
        ]);

        $order->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        if ($platformFee !== null) {
            Payment::create([
                'order_id'     => $order->id,
                'amount'       => $price,
                'platform_fee' => $platformFee,
                'method'       => Payment::METHOD_QRIS,
                'status'       => Payment::STATUS_BERHASIL,
                'paid_at'      => $createdAt,
            ]);
        }

        return $order;
    }

    private function buatSetoran(
        string $orderNumber,
        string $status,
        float $perkiraanBerat,
        int $hargaPerKg,
        Carbon $createdAt,
        ?float $beratAktual = null,
        ?int $totalAktual = null
    ): OrderSetor {
        $setor = OrderSetor::create([
            'order_number'    => $orderNumber,
            'user_id'         => $this->pengguna->id,
            'mitra_id'        => $this->mitra->id,
            'category_id'     => $this->kategoriDaur->id,
            'perkiraan_berat' => $perkiraanBerat,
            'harga_per_kg'    => $hargaPerKg,
            'total_estimasi'  => (int) round($perkiraanBerat * $hargaPerKg),
            'metode'          => OrderSetor::METODE_JEMPUT,
            'alamat_jemput'   => 'Jl. Melati No. 5',
            'status'          => $status,
            'berat_aktual'    => $beratAktual,
            'total_aktual'    => $totalAktual,
        ]);

        $setor->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        return $setor;
    }

    // --- 1. Hak Akses ---------------------------------------------------------------

    public function test_tamu_diarahkan_ke_halaman_login_untuk_semua_endpoint_dashboard_admin(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.dashboard.stats'))->assertRedirect(route('login'));
        $this->get(route('admin.dashboard.export'))->assertRedirect(route('login'));
    }

    public function test_pengguna_biasa_dan_pengepul_dilarang_mengakses_dashboard_admin(): void
    {
        foreach ([$this->pengguna, $this->pengepul] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get(route('admin.dashboard'))->assertForbidden();
            $this->actingAs($nonAdmin)->get(route('admin.dashboard.stats'))->assertForbidden();
            $this->actingAs($nonAdmin)->get(route('admin.dashboard.export'))->assertForbidden();
        }
    }

    public function test_menu_akun_menampilkan_tautan_dashboard_statistik_hanya_untuk_admin(): void
    {
        $this->actingAs($this->admin)
            ->get(route('account'))
            ->assertOk()
            ->assertSee('Dashboard statistik')
            ->assertSee(route('admin.dashboard'));

        $this->actingAs($this->pengguna)
            ->get(route('account'))
            ->assertOk()
            ->assertDontSee('Dashboard statistik');

        $this->actingAs($this->pengepul)
            ->get(route('account'))
            ->assertOk()
            ->assertDontSee('Dashboard statistik');
    }

    // --- 2. Agregasi Statistik ------------------------------------------------------

    public function test_admin_melihat_statistik_pesanan_nilai_transaksi_komisi_setoran_dan_pengguna(): void
    {
        $now = now();

        // Pesanan dengan 5 status lengkap:
        $this->buatOrder('RL-20261209-0001', Order::STATUS_MENUNGGU_BAYAR, 150000, $now->copy()->subHours(5));
        $this->buatOrder('RL-20261209-0002', Order::STATUS_DIBAYAR, 300000, $now->copy()->subHours(4), 9000);
        $this->buatOrder('RL-20261209-0003', Order::STATUS_DISERAHKAN, 200000, $now->copy()->subHours(3), 6000);
        // Selesai tanpa record payment -> fallback komisi 3% dari 500.000 = 15.000
        $this->buatOrder('RL-20261209-0004', Order::STATUS_SELESAI, 500000, $now->copy()->subHours(2));
        $this->buatOrder('RL-20261209-0005', Order::STATUS_DIBATALKAN, 100000, $now->copy()->subHour());

        // Setoran lintas status:
        $this->buatSetoran('ST-20261209-0001', OrderSetor::STATUS_MENUNGGU, 5.0, 3500, $now->copy()->subHours(4));
        $this->buatSetoran('ST-20261209-0002', OrderSetor::STATUS_DITERIMA, 8.0, 3500, $now->copy()->subHours(3));
        $this->buatSetoran('ST-20261209-0003', OrderSetor::STATUS_DITIMBANG, 10.0, 3500, $now->copy()->subHours(2), 10.5, 36750);
        $this->buatSetoran('ST-20261209-0004', OrderSetor::STATUS_SELESAI, 12.0, 4000, $now->copy()->subHour(), 12.0, 48000);
        $this->buatSetoran('ST-20261209-0005', OrderSetor::STATUS_DIBATALKAN, 3.0, 3500, $now->copy()->subMinutes(30));
        $this->buatSetoran('ST-20261209-0006', OrderSetor::STATUS_DITOLAK, 4.0, 3500, $now->copy()->subMinutes(15));

        // Cek halaman HTML
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Admin')
            ->assertSee('Rp 1.000.000') // GMV dibayar: 300k + 200k + 500k
            ->assertSee('Rp 30.000')    // Komisi 3%: 9k + 6k + 15k
            ->assertSee('Rp 84.750')    // Nilai setoran dibayarkan: 36.750 + 48.000
            ->assertSee('22,5 kg')      // Berat aktual: 10,5 + 12,0
            ->assertSee('Pesanan Barang Bekas')
            ->assertSee('Setoran Daur Ulang')
            ->assertSee('Pengguna &amp; Mitra', false);

        // Cek JSON API statistik
        $response = $this->actingAs($this->admin)
            ->getJson(route('admin.dashboard.stats'))
            ->assertOk();

        $response->assertJsonPath('data.pesanan.total', 5)
            ->assertJsonPath('data.pesanan.total_dibayar', 3)
            ->assertJsonPath('data.pesanan.total_selesai', 1)
            ->assertJsonPath('data.pesanan.nilai_transaksi', 1000000)
            ->assertJsonPath('data.pesanan.nilai_transaksi_selesai', 500000)
            ->assertJsonPath('data.pesanan.nilai_escrow', 500000)
            ->assertJsonPath('data.pesanan.komisi_total', 30000)
            ->assertJsonPath('data.pesanan.komisi_terealisasi', 15000)
            ->assertJsonPath('data.pesanan.komisi_escrow', 15000)
            ->assertJsonPath('data.pesanan.per_status.menunggu_bayar.jumlah', 1)
            ->assertJsonPath('data.pesanan.per_status.dibayar.jumlah', 1)
            ->assertJsonPath('data.pesanan.per_status.diserahkan.jumlah', 1)
            ->assertJsonPath('data.pesanan.per_status.selesai.jumlah', 1)
            ->assertJsonPath('data.pesanan.per_status.dibatalkan.jumlah', 1)
            ->assertJsonPath('data.setoran.total', 6)
            ->assertJsonPath('data.setoran.total_selesai', 1)
            ->assertJsonPath('data.setoran.total_berjalan', 3)
            ->assertJsonPath('data.setoran.total_berat_aktual', 22.5)
            ->assertJsonPath('data.setoran.total_nilai_dibayarkan', 84750)
            ->assertJsonPath('data.setoran.per_status.menunggu.jumlah', 1)
            ->assertJsonPath('data.setoran.per_status.diterima.jumlah', 1)
            ->assertJsonPath('data.setoran.per_status.ditimbang.jumlah', 1)
            ->assertJsonPath('data.setoran.per_status.selesai.jumlah', 1)
            ->assertJsonPath('data.setoran.per_status.dibatalkan.jumlah', 1)
            ->assertJsonPath('data.setoran.per_status.ditolak.jumlah', 1)
            ->assertJsonPath('data.pengguna.total_keseluruhan', 4)
            ->assertJsonPath('data.pengguna.keseluruhan.per_peran.pengguna', 2)
            ->assertJsonPath('data.pengguna.keseluruhan.per_peran.pengepul', 1)
            ->assertJsonPath('data.pengguna.keseluruhan.per_peran.admin', 1)
            ->assertJsonPath('data.pengguna.mitra.terverifikasi', 1);
    }

    // --- 3. Filter Rentang Tanggal --------------------------------------------------

    public function test_filter_rentang_tanggal_kustom_memfilter_statistik_dengan_akurat(): void
    {
        $lama = Carbon::parse('2026-11-05 10:00:00');
        $baru = Carbon::parse('2026-12-08 14:00:00');

        // Akun dibuat lama vs baru
        $userLama = User::factory()->create(['email' => 'lama@reloop.test']);
        $userLama->forceFill(['created_at' => $lama, 'updated_at' => $lama])->save();

        // Set tanggal awal 4 akun setup ke lama agar akun baru bisa dibedakan
        User::whereIn('id', [$this->admin->id, $this->pengguna->id, $this->penjual->id, $this->pengepul->id])
            ->update(['created_at' => $lama, 'updated_at' => $lama]);

        $userBaru = User::factory()->create(['email' => 'baru@reloop.test']);
        $userBaru->forceFill(['created_at' => $baru, 'updated_at' => $baru])->save();

        // Transaksi lama (harus terfilter keluar)
        $this->buatOrder('RL-20261105-LAMA', Order::STATUS_SELESAI, 900000, $lama, 27000);
        $this->buatSetoran('ST-20261105-LAMA', OrderSetor::STATUS_SELESAI, 20.0, 3000, $lama, 20.0, 60000);

        // Transaksi baru (masuk rentang)
        $this->buatOrder('RL-20261208-BARU', Order::STATUS_SELESAI, 400000, $baru, 12000);
        $this->buatSetoran('ST-20261208-BARU', OrderSetor::STATUS_SELESAI, 5.0, 4000, $baru, 5.0, 20000);

        $response = $this->actingAs($this->admin)
            ->getJson(route('admin.dashboard.stats', [
                'dari'   => '2026-12-01',
                'sampai' => '2026-12-10',
            ]))
            ->assertOk();

        $response->assertJsonPath('data.filter.rentang', 'kustom')
            ->assertJsonPath('data.filter.is_filtered', true)
            ->assertJsonPath('data.pesanan.total', 1)
            ->assertJsonPath('data.pesanan.nilai_transaksi', 400000)
            ->assertJsonPath('data.pesanan.komisi_total', 12000)
            ->assertJsonPath('data.setoran.total', 1)
            ->assertJsonPath('data.setoran.total_berat_aktual', 5)
            ->assertJsonPath('data.setoran.total_nilai_dibayarkan', 20000)
            ->assertJsonPath('data.pengguna.total', 1)
            ->assertJsonPath('data.pengguna.total_keseluruhan', 6);
    }

    public function test_filter_preset_rentang_7hari_30hari_dan_bulan_ini_berfungsi(): void
    {
        $this->buatOrder('RL-OLD-0001', Order::STATUS_SELESAI, 500000, now()->subDays(45), 15000);
        $this->buatOrder('RL-MID-0002', Order::STATUS_SELESAI, 300000, now()->subDays(15), 9000);
        $this->buatOrder('RL-NEW-0003', Order::STATUS_SELESAI, 200000, now()->subDays(2), 6000);

        $this->actingAs($this->admin)
            ->getJson(route('admin.dashboard.stats', ['rentang' => '7hari']))
            ->assertOk()
            ->assertJsonPath('data.filter.rentang', '7hari')
            ->assertJsonPath('data.pesanan.total', 1)
            ->assertJsonPath('data.pesanan.nilai_transaksi', 200000);

        $this->actingAs($this->admin)
            ->getJson(route('admin.dashboard.stats', ['rentang' => '30hari']))
            ->assertOk()
            ->assertJsonPath('data.filter.rentang', '30hari')
            ->assertJsonPath('data.pesanan.total', 2)
            ->assertJsonPath('data.pesanan.nilai_transaksi', 500000);

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard', ['rentang' => 'bulan_ini']))
            ->assertOk()
            ->assertSee('Bulan ini');
    }

    public function test_filter_tanggal_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->getJson(route('admin.dashboard.stats', [
                'dari'   => '2026-12-10',
                'sampai' => '2026-12-01',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sampai']);

        $this->actingAs($this->admin)
            ->from(route('admin.dashboard'))
            ->get(route('admin.dashboard', [
                'dari'   => '2026-12-10',
                'sampai' => '2026-12-01',
            ]))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHasErrors(['sampai']);
    }

    // --- 4. Ekspor Laporan CSV ------------------------------------------------------

    public function test_admin_bisa_mengekspor_laporan_csv_lengkap_pesanan_dan_setoran_sesuai_filter(): void
    {
        $lama = Carbon::parse('2026-10-01 09:00:00');
        $baru = Carbon::parse('2026-12-09 11:00:00');

        $this->buatOrder('RL-20261001-OLD1', Order::STATUS_SELESAI, 100000, $lama, 3000, 'Barang Lama');
        $this->buatOrder('RL-20261209-NEW1', Order::STATUS_SELESAI, 350000, $baru, 10500, '=SUM(A1:A2) Lemari');
        $this->buatSetoran('ST-20261001-OLD1', OrderSetor::STATUS_SELESAI, 4.0, 3000, $lama, 4.0, 12000);
        $this->buatSetoran('ST-20261209-NEW1', OrderSetor::STATUS_SELESAI, 7.5, 4000, $baru, 7.5, 30000);

        // Ekspor lengkap dengan filter rentang Desember
        $resLengkap = $this->actingAs($this->admin)->get(route('admin.dashboard.export', [
            'dari'   => '2026-12-01',
            'sampai' => '2026-12-10',
            'bagian' => 'lengkap',
        ]));

        $resLengkap->assertOk();
        $this->assertStringContainsString('text/csv', (string) $resLengkap->headers->get('content-type'));
        $this->assertStringContainsString('laporan-reloop-lengkap-20261201-20261210.csv', (string) $resLengkap->headers->get('content-disposition'));

        $csv = $resLengkap->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('RINGKASAN STATISTIK', $csv);
        $this->assertStringContainsString('DAFTAR PESANAN BARANG BEKAS', $csv);
        $this->assertStringContainsString('DAFTAR SETORAN DAUR ULANG', $csv);
        $this->assertStringContainsString('RL-20261209-NEW1', $csv);
        $this->assertStringContainsString('ST-20261209-NEW1', $csv);
        // Formula injection dicegah dengan awalan petik tunggal
        $this->assertStringContainsString("'=SUM(A1:A2) Lemari", $csv);
        // Data di luar rentang tidak ikut terekspor
        $this->assertStringNotContainsString('RL-20261001-OLD1', $csv);
        $this->assertStringNotContainsString('ST-20261001-OLD1', $csv);

        // Ekspor khusus pesanan
        $resPesanan = $this->actingAs($this->admin)->get(route('admin.dashboard.export', [
            'bagian' => 'pesanan',
        ]));
        $resPesanan->assertOk();
        $csvPesanan = $resPesanan->streamedContent();
        $this->assertStringContainsString('DAFTAR PESANAN BARANG BEKAS', $csvPesanan);
        $this->assertStringNotContainsString('DAFTAR SETORAN DAUR ULANG', $csvPesanan);

        // Ekspor khusus setoran
        $resSetoran = $this->actingAs($this->admin)->get(route('admin.dashboard.export', [
            'bagian' => 'setoran',
        ]));
        $resSetoran->assertOk();
        $csvSetoran = $resSetoran->streamedContent();
        $this->assertStringContainsString('DAFTAR SETORAN DAUR ULANG', $csvSetoran);
        $this->assertStringNotContainsString('DAFTAR PESANAN BARANG BEKAS', $csvSetoran);
    }

    // --- 5. Empty State -------------------------------------------------------------

    public function test_dashboard_admin_tetap_aman_saat_belum_ada_transaksi_dan_setoran(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Belum ada transaksi atau setoran pada rentang ini')
            ->assertSee('Rp 0');
    }
}

