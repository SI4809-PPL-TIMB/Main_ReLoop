<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MitraHarga;
use App\Models\MitraPengepul;
use App\Models\MitraReview;
use App\Models\OrderSetor;
use App\Models\Profile;
use App\Models\User;
use App\Models\WilayahKecamatan;
use Database\Seeders\CategorySeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 9.4.4 · Testing Riwayat Setoran & Rating Pengepul (PPLTIMB-207).
 *
 * Kriteria Penerimaan (PPLTIMB-182):
 * 1. Riwayat setoran milik customer dengan filter status.
 * 2. Rating mitra bisa diberikan satu kali per setoran yang sudah selesai.
 * 3. Rating rata-rata tampil di kartu dan profil mitra (halaman 8.3).
 */
class RiwayatSetorRatingTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private User $customerLain;
    private User $pengepulUser;
    private MitraPengepul $mitra;
    private Category $kategori;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([WilayahSeeder::class, CategorySeeder::class]);

        $this->kategori = Category::where('slug', 'plastik')->firstOrFail();
        $kecamatan = WilayahKecamatan::with('kelurahan')->firstOrFail();
        $kelurahan = $kecamatan->kelurahan->firstOrFail();

        $this->pengepulUser = User::factory()->create(['role' => User::PENGEPUL]);
        $this->mitra = $this->pengepulUser->mitra()->create([
            'nama_usaha'     => 'Bank Sampah Hijau Lestari',
            'telepon'        => '081234567890',
            'alamat'         => 'Jl. Margonda Raya No. 45',
            'kelurahan_id'   => $kelurahan->id,
            'layanan_jemput' => true,
            'layanan_antar'  => true,
        ]);
        $this->mitra->forceFill(['status' => MitraPengepul::TERVERIFIKASI])->save();
        $this->mitra->area()->attach($kecamatan->id);

        MitraHarga::create([
            'mitra_id'     => $this->mitra->id,
            'category_id'  => $this->kategori->id,
            'harga_per_kg' => 3500,
        ]);

        $this->customer = User::factory()->create();
        Profile::create([
            'user_id'      => $this->customer->id,
            'kelurahan_id' => $kelurahan->id,
        ]);

        $this->customerLain = User::factory()->create();
    }

    private function buatOrder(User $pemilik, string $status): OrderSetor
    {
        return OrderSetor::create([
            'order_number'    => OrderSetor::generateOrderNumber(),
            'user_id'         => $pemilik->id,
            'mitra_id'        => $this->mitra->id,
            'category_id'     => $this->kategori->id,
            'perkiraan_berat' => 5,
            'harga_per_kg'    => 3500,
            'total_estimasi'  => 17500,
            'metode'          => OrderSetor::METODE_ANTAR,
            'status'          => $status,
        ]);
    }

    public function test_riwayat_setoran_milik_customer_dapat_difilter_berdasarkan_status(): void
    {
        $orderSelesai = $this->buatOrder($this->customer, OrderSetor::STATUS_SELESAI);
        $orderBatal = $this->buatOrder($this->customer, OrderSetor::STATUS_DIBATALKAN);
        $orderMilikOrangLain = $this->buatOrder($this->customerLain, OrderSetor::STATUS_SELESAI);

        $resSelesai = $this->actingAs($this->customer)
            ->get(route('aktivitas', ['tab' => 'riwayat', 'f' => 'setor', 'status_setor' => 'selesai']));

        $resSelesai->assertOk();
        $resSelesai->assertSee($orderSelesai->order_number);
        $resSelesai->assertDontSee($orderBatal->order_number);
        $resSelesai->assertDontSee($orderMilikOrangLain->order_number);
        $resSelesai->assertSee('Beri Rating');
    }

    public function test_customer_dapat_memberi_rating_satu_kali_pada_setoran_selesai(): void
    {
        $order = $this->buatOrder($this->customer, OrderSetor::STATUS_SELESAI);

        $response = $this->actingAs($this->customer)
            ->post(route('setor.rating.store', $order->order_number), [
                'rating' => 5,
                'body'   => 'Penjemputan cepat dan timbangan transparan.',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('sukses');

        $this->assertDatabaseHas('mitra_reviews', [
            'order_setor_id' => $order->id,
            'mitra_id'       => $this->mitra->id,
            'reviewer_id'    => $this->customer->id,
            'rating'         => 5,
        ]);

        // Submit kedua kali untuk order yang sama harus ditolak
        $resDuplikat = $this->actingAs($this->customer)
            ->post(route('setor.rating.store', $order->order_number), [
                'rating' => 1,
                'body'   => 'Coba rating ulang',
            ]);

        $resDuplikat->assertRedirect();
        $resDuplikat->assertSessionHas('info');
        $this->assertSame(1, MitraReview::where('order_setor_id', $order->id)->count());
    }

    public function test_setoran_yang_belum_selesai_tidak_dapat_dirating(): void
    {
        $orderMenunggu = $this->buatOrder($this->customer, OrderSetor::STATUS_MENUNGGU);

        $response = $this->actingAs($this->customer)
            ->post(route('setor.rating.store', $orderMenunggu->order_number), [
                'rating' => 4,
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseCount('mitra_reviews', 0);
    }

    public function test_customer_lain_tidak_dapat_memberi_rating_pada_setoran_orang_lain(): void
    {
        $order = $this->buatOrder($this->customer, OrderSetor::STATUS_SELESAI);

        $response = $this->actingAs($this->customerLain)
            ->post(route('setor.rating.store', $order->order_number), [
                'rating' => 5,
            ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('mitra_reviews', 0);
    }

    public function test_rating_rata_rata_tampil_di_kartu_dan_profil_mitra(): void
    {
        $order1 = $this->buatOrder($this->customer, OrderSetor::STATUS_SELESAI);
        $order2 = $this->buatOrder($this->customerLain, OrderSetor::STATUS_SELESAI);

        $this->actingAs($this->customer)
            ->post(route('setor.rating.store', $order1->order_number), ['rating' => 5]);
        $this->actingAs($this->customerLain)
            ->post(route('setor.rating.store', $order2->order_number), ['rating' => 4]);

        // Rata-rata = (5 + 4) / 2 = 4.5
        $this->pengepulUser->refresh();
        $this->assertEquals(4.5, (float) $this->pengepulUser->profile->avg_rating);
        $this->assertSame(2, MitraReview::where('mitra_id', $this->mitra->id)->count());

        // Tampil di halaman daftar pengepul (kartu mitra 8.3)
        $resIndex = $this->actingAs($this->customer)->get(route('pengepul.index'));
        $resIndex->assertOk();
        $resIndex->assertSee('4.5');

        // Tampil di halaman profil mitra (8.3)
        $resShow = $this->actingAs($this->customer)->get(route('pengepul.show', $this->mitra));
        $resShow->assertOk();
        $resShow->assertSee('4.5');
    }
}
