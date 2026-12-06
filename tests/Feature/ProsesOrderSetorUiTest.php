<?php

namespace Tests\Feature;

use App\Livewire\DashboardPengepul;
use App\Livewire\ProsesOrderSetor;
use App\Models\Category;
use App\Models\MitraHarga;
use App\Models\MitraPengepul;
use App\Models\OrderSetor;
use App\Models\Profile;
use App\Models\User;
use App\Models\WilayahKecamatan;
use Database\Seeders\CategorySeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 9.2.3 · Verifikasi tampilan Livewire proses order setor dan sambungan ke backend.
 */
class ProsesOrderSetorUiTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private User $pengepulA;
    private User $pengepulB;
    private MitraPengepul $mitraA;
    private MitraPengepul $mitraB;
    private Category $kategoriPlastik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([WilayahSeeder::class, CategorySeeder::class]);

        $this->kategoriPlastik = Category::where('slug', 'plastik')->firstOrFail();
        $kecamatan = WilayahKecamatan::with('kelurahan')->firstOrFail();
        $kelurahan = $kecamatan->kelurahan->firstOrFail();

        $this->customer = User::factory()->create(['name' => 'Rina Wijaya', 'role' => User::PENGGUNA]);
        Profile::create([
            'user_id'      => $this->customer->id,
            'kelurahan_id' => $kelurahan->id,
            'patokan'      => 'Pagar hitam depan pos',
        ]);

        $this->pengepulA = User::factory()->create(['role' => User::PENGEPUL]);
        $this->mitraA = $this->buatMitra($this->pengepulA, 'Bank Sampah Hijau Lestari', $kelurahan->id, $kecamatan->id, 3500);

        $this->pengepulB = User::factory()->create(['role' => User::PENGEPUL]);
        $this->mitraB = $this->buatMitra($this->pengepulB, 'Pengepul Daur Jaya', $kelurahan->id, $kecamatan->id, 4000);
    }

    private function buatMitra(User $user, string $nama, int $kelurahanId, int $kecamatanId, int $harga): MitraPengepul
    {
        $mitra = $user->mitra()->create([
            'nama_usaha'     => $nama,
            'telepon'        => '081234567890',
            'alamat'         => 'Jl. Margonda No. 10',
            'kelurahan_id'   => $kelurahanId,
            'layanan_jemput' => true,
            'layanan_antar'  => true,
        ]);
        $mitra->forceFill(['status' => MitraPengepul::TERVERIFIKASI])->save();
        $mitra->area()->attach($kecamatanId);
        MitraHarga::create([
            'mitra_id'     => $mitra->id,
            'category_id'  => $this->kategoriPlastik->id,
            'harga_per_kg' => $harga,
        ]);

        return $mitra;
    }

    private function buatOrder(MitraPengepul $mitra, array $override = []): OrderSetor
    {
        return OrderSetor::create(array_merge([
            'order_number'    => OrderSetor::generateOrderNumber(),
            'user_id'         => $this->customer->id,
            'mitra_id'        => $mitra->id,
            'category_id'     => $this->kategoriPlastik->id,
            'perkiraan_berat' => 5.0,
            'harga_per_kg'    => 3500,
            'total_estimasi'  => 17500,
            'metode'          => OrderSetor::METODE_JEMPUT,
            'alamat_jemput'   => 'Kukusan, Beji, Kota Depok',
            'patokan'         => 'Pagar hitam',
            'status'          => OrderSetor::STATUS_MENUNGGU,
        ], $override));
    }

    public function test_halaman_dashboard_pengepul_merender_livewire_dan_memfilter_order(): void
    {
        $orderMenunggu = $this->buatOrder($this->mitraA, ['status' => OrderSetor::STATUS_MENUNGGU, 'metode' => OrderSetor::METODE_JEMPUT]);
        $orderSelesai = $this->buatOrder($this->mitraA, [
            'status'       => OrderSetor::STATUS_SELESAI,
            'metode'       => OrderSetor::METODE_ANTAR,
            'berat_aktual' => 6.0,
            'total_aktual' => 21000,
        ]);
        $orderMitraLain = $this->buatOrder($this->mitraB);

        $this->actingAs($this->pengepulA)
            ->get(route('mitra.order-setor.index'))
            ->assertOk()
            ->assertSeeLivewire(DashboardPengepul::class)
            ->assertSee('Order Setor Masuk')
            ->assertSee($orderMenunggu->order_number)
            ->assertSee($orderSelesai->order_number)
            ->assertDontSee($orderMitraLain->order_number);

        Livewire::actingAs($this->pengepulA)
            ->test(DashboardPengepul::class, ['mitra' => $this->mitraA])
            ->call('pilihStatus', OrderSetor::STATUS_MENUNGGU)
            ->assertSee($orderMenunggu->order_number)
            ->assertDontSee($orderSelesai->order_number)
            ->call('pilihStatus', 'semua')
            ->call('pilihMetode', OrderSetor::METODE_ANTAR)
            ->assertSee($orderSelesai->order_number)
            ->assertDontSee($orderMenunggu->order_number)
            ->call('resetFilter')
            ->set('cari', $orderMenunggu->order_number)
            ->assertSee($orderMenunggu->order_number)
            ->assertDontSee($orderSelesai->order_number);
    }

    public function test_livewire_proses_order_terima_jadwal_timbang_dan_selesai(): void
    {
        $order = $this->buatOrder($this->mitraA, ['harga_per_kg' => 3500]);

        // Ubah harga mitra untuk memastikan tampilan nilai bayar tetap memakai harga terkunci (3500)
        MitraHarga::where('mitra_id', $this->mitraA->id)
            ->where('category_id', $this->kategoriPlastik->id)
            ->update(['harga_per_kg' => 8000]);

        $this->actingAs($this->pengepulA)
            ->get(route('mitra.order-setor.show', $order->order_number))
            ->assertOk()
            ->assertSeeLivewire(ProsesOrderSetor::class)
            ->assertSee($order->order_number)
            ->assertSee('href="'.route('aktivitas', ['tab' => 'berjalan']).'"', false)
            ->assertDontSee('href="'.route('mitra.order-setor.index').'"', false);

        $besok = now()->addDay()->toDateString();

        Livewire::actingAs($this->pengepulA)
            ->test(ProsesOrderSetor::class, ['order' => $order])
            // 1. Buka dialog terima -> terima order -> otomatis buka dialog jadwal (metode jemput)
            ->call('bukaModal', 'terima')
            ->assertSet('modal', 'terima')
            ->assertSee('Terima order setoran?')
            ->call('terimaOrder')
            ->assertSet('modal', 'jadwal')
            ->assertSee('Atur Jadwal Penjemputan')
            // 2. Simpan jadwal penjemputan
            ->set('tanggal', $besok)
            ->call('pilihSlot', '08:00', '11:00')
            ->set('catatanJemput', 'Petugas datang pagi')
            ->call('simpanJadwal')
            ->assertSet('modal', null)
            ->assertSee('08.00–11.00')
            // 3. Form timbang: ubah berat aktual -> cek tampilan nilai bayar real-time (6.5 * 3500 = Rp 22.750)
            ->set('beratAktual', '6.5')
            ->assertSee('Rp 22.750')
            ->set('metodeBayar', OrderSetor::METODE_BAYAR_TUNAI)
            ->set('catatanTimbang', 'Plastik sudah dipilah')
            ->call('simpanTimbang')
            ->assertSee('Sudah Ditimbang')
            ->assertSee('Rp 22.750')
            // 4. Bayar tunai ke penyetor (9.3), lalu menunggu konfirmasi penyetor
            ->call('bukaModal', 'bayar')
            ->assertSet('modal', 'bayar')
            ->call('bayarSetoran')
            ->assertSet('modal', null)
            ->assertSee('Menunggu konfirmasi penyetor');

        $this->actingAs($order->user)->post(route('setor.konfirmasi', $order->order_number))->assertRedirect();

        $order->refresh();
        $this->assertSame(OrderSetor::STATUS_SELESAI, $order->status);
        $this->assertEquals(6.5, $order->berat_aktual);
        $this->assertSame(22750, $order->total_aktual);
        $this->assertSame($besok, $order->jadwal_jemput_tanggal->toDateString());
        $this->assertSame('08:00', $order->jadwal_jemput_mulai);
        $this->assertSame('11:00', $order->jadwal_jemput_selesai);
    }

    public function test_livewire_dialog_tolak_mewajibkan_alasan_dan_menampilkan_status_ditolak(): void
    {
        $order = $this->buatOrder($this->mitraA);

        Livewire::actingAs($this->pengepulA)
            ->test(ProsesOrderSetor::class, ['order' => $order, 'aksi' => 'tolak'])
            ->assertSet('modal', 'tolak')
            ->assertSee('Tolak order ini?')
            ->set('alasanTolak', '')
            ->call('tolakOrder')
            ->assertHasErrors(['alasanTolak' => 'required'])
            ->call('pilihAlasan', 'Kuota penjemputan hari ini sudah penuh.')
            ->call('tolakOrder')
            ->assertSet('modal', null)
            ->assertSee('Order Ditolak')
            ->assertSee('Kuota penjemputan hari ini sudah penuh.');

        $order->refresh();
        $this->assertSame(OrderSetor::STATUS_DITOLAK, $order->status);
        $this->assertSame('Kuota penjemputan hari ini sudah penuh.', $order->cancel_reason);
    }

    public function test_order_setor_masuk_tampil_di_aktivitas_pengepul_dan_tidak_di_akun(): void
    {
        $orderBerjalan = $this->buatOrder($this->mitraA, ['status' => OrderSetor::STATUS_MENUNGGU]);
        $orderSelesai = $this->buatOrder($this->mitraA, [
            'status'       => OrderSetor::STATUS_SELESAI,
            'berat_aktual' => 6.0,
            'total_aktual' => 21000,
        ]);
        $orderMitraLain = $this->buatOrder($this->mitraB);

        // Tidak tampil di halaman Akun (/profil)
        $this->actingAs($this->pengepulA)
            ->get(route('account'))
            ->assertOk()
            ->assertDontSee('Order setor masuk');

        // Tampil di halaman Aktivitas pengepul: filter khusus pengepul (tanpa Belanja/Jualan, tanpa banner Kelola Order, tanpa border kuning)
        $this->actingAs($this->pengepulA)
            ->get(route('aktivitas', ['tab' => 'berjalan']))
            ->assertOk()
            ->assertSee('Menunggu')
            ->assertSee('Diterima')
            ->assertSee('Ditimbang')
            ->assertDontSee('Belanja')
            ->assertDontSee('Jualan')
            ->assertDontSee('Kelola Order')
            ->assertDontSee('border-amber-200')
            ->assertSee(route('mitra.order-setor.show', $orderBerjalan->order_number))
            ->assertSee('Penyetor: Rina Wijaya')
            ->assertDontSee(route('mitra.order-setor.show', $orderSelesai->order_number))
            ->assertDontSee(route('mitra.order-setor.show', $orderMitraLain->order_number));

        // Filter status di tab Berjalan bekerja akurat
        $this->actingAs($this->pengepulA)
            ->get(route('aktivitas', ['tab' => 'berjalan', 'f' => OrderSetor::STATUS_DITERIMA]))
            ->assertOk()
            ->assertDontSee(route('mitra.order-setor.show', $orderBerjalan->order_number));

        // Tab Riwayat pengepul menampilkan filter Selesai/Ditolak/Dibatalkan & order selesai
        $this->actingAs($this->pengepulA)
            ->get(route('aktivitas', ['tab' => 'riwayat']))
            ->assertOk()
            ->assertSee('Selesai')
            ->assertSee('Ditolak')
            ->assertSee('Dibatalkan')
            ->assertSee(route('mitra.order-setor.show', $orderSelesai->order_number))
            ->assertSee('Setoran selesai');

        // Pengguna biasa tetap melihat filter Belanja, Jualan, Setor di Aktivitas
        $this->actingAs($this->customer)
            ->get(route('aktivitas'))
            ->assertOk()
            ->assertSee('Belanja')
            ->assertSee('Jualan')
            ->assertSee('Setor');
    }
}
