<?php

namespace Tests\Feature;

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
use Tests\TestCase;

/**
 * 9.2.2 · Verifikasi backend proses order setor sisi pengepul (PPLTIMB-189).
 */
class ProsesOrderSetorBackendTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private User $pengepulA;
    private User $pengepulB;
    private User $admin;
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

        $this->admin = User::factory()->create(['role' => User::ADMIN]);
        $this->customer = User::factory()->create(['role' => User::PENGGUNA]);
        Profile::create([
            'user_id'      => $this->customer->id,
            'kelurahan_id' => $kelurahan->id,
            'patokan'      => 'Depan pos satpam',
        ]);

        $this->pengepulA = User::factory()->create(['role' => User::PENGEPUL]);
        $this->mitraA = $this->buatMitra($this->pengepulA, 'Bank Sampah Hijau Lestari', $kelurahan->id, $kecamatan->id, 3500);

        $this->pengepulB = User::factory()->create(['role' => User::PENGEPUL]);
        $this->mitraB = $this->buatMitra($this->pengepulB, 'Pengepul Daur Jaya', $kelurahan->id, $kecamatan->id, 4000);
    }

    private function buatMitra(User $user, string $nama, int $kelurahanId, int $kecamatanId, int $hargaPlastik): MitraPengepul
    {
        $mitra = $user->mitra()->create([
            'nama_usaha'     => $nama,
            'telepon'        => '081234567890',
            'alamat'         => 'Jl. Contoh No. 1',
            'kelurahan_id'   => $kelurahanId,
            'layanan_jemput' => true,
            'layanan_antar'  => true,
        ]);
        $mitra->forceFill(['status' => MitraPengepul::TERVERIFIKASI])->save();
        $mitra->area()->attach($kecamatanId);
        MitraHarga::create([
            'mitra_id'     => $mitra->id,
            'category_id'  => $this->kategoriPlastik->id,
            'harga_per_kg' => $hargaPlastik,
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

    public function test_middleware_role_pengepul_membatasi_akses_guest_pengguna_dan_admin(): void
    {
        $order = $this->buatOrder($this->mitraA);

        $this->get(route('mitra.order-setor.index'))->assertRedirect(route('login'));
        $this->post(route('mitra.order-setor.terima', $order->order_number))->assertRedirect(route('login'));

        foreach ([$this->customer, $this->admin] as $bukanPengepul) {
            $this->actingAs($bukanPengepul)->get(route('mitra.order-setor.index'))->assertForbidden();
            $this->actingAs($bukanPengepul)->get(route('mitra.order-setor.show', $order->order_number))->assertForbidden();
            $this->actingAs($bukanPengepul)->post(route('mitra.order-setor.terima', $order->order_number))->assertForbidden();
            $this->actingAs($bukanPengepul)->post(route('mitra.order-setor.tolak', $order->order_number), ['alasan' => 'Kuota penuh hari ini'])->assertForbidden();
            $this->actingAs($bukanPengepul)->post(route('mitra.order-setor.jadwal', $order->order_number), [
                'tanggal'     => now()->toDateString(),
                'jam_mulai'   => '14:00',
                'jam_selesai' => '17:00',
            ])->assertForbidden();
            $this->actingAs($bukanPengepul)->post(route('mitra.order-setor.timbang', $order->order_number), ['berat_aktual' => 5.2])->assertForbidden();
            $this->actingAs($bukanPengepul)->post(route('mitra.order-setor.bayar', $order->order_number))->assertForbidden();
        }
    }

    public function test_pengepul_lain_tidak_bisa_melihat_atau_memproses_order_milik_mitra_lain(): void
    {
        $orderMilikA = $this->buatOrder($this->mitraA);

        $this->actingAs($this->pengepulB)->get(route('mitra.order-setor.show', $orderMilikA->order_number))->assertForbidden();
        $this->actingAs($this->pengepulB)->post(route('mitra.order-setor.terima', $orderMilikA->order_number))->assertForbidden();
        $this->actingAs($this->pengepulB)->post(route('mitra.order-setor.tolak', $orderMilikA->order_number), [
            'alasan' => 'Bukan order milik saya',
        ])->assertForbidden();
        $this->actingAs($this->pengepulB)->post(route('mitra.order-setor.jadwal', $orderMilikA->order_number), [
            'tanggal'     => now()->toDateString(),
            'jam_mulai'   => '14:00',
            'jam_selesai' => '16:00',
        ])->assertForbidden();
        $this->actingAs($this->pengepulB)->post(route('mitra.order-setor.timbang', $orderMilikA->order_number), [
            'berat_aktual' => 4.5,
        ])->assertForbidden();
        $this->actingAs($this->pengepulB)->post(route('mitra.order-setor.bayar', $orderMilikA->order_number))->assertForbidden();

        // Daftar order milik pengepul B tidak menampilkan order milik pengepul A
        $this->actingAs($this->pengepulB)
            ->getJson(route('mitra.order-setor.index'))
            ->assertOk()
            ->assertJsonCount(0, 'orders');
    }

    public function test_pengepul_dapat_menerima_order_menunggu_dan_tidak_bisa_terima_ulang(): void
    {
        $order = $this->buatOrder($this->mitraA);

        $this->actingAs($this->pengepulA)
            ->post(route('mitra.order-setor.terima', $order->order_number))
            ->assertRedirect(route('mitra.order-setor.show', $order->order_number))
            ->assertSessionHas('status');

        $order->refresh();
        $this->assertSame(OrderSetor::STATUS_DITERIMA, $order->status);
        $this->assertNotNull($order->confirmed_at);

        // Tidak boleh diterima ulang setelah status bukan menunggu
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.terima', $order->order_number))
            ->assertStatus(422);
    }

    public function test_tolak_order_wajib_alasan_dan_mengubah_status_menjadi_ditolak(): void
    {
        $order = $this->buatOrder($this->mitraA);

        // Tanpa alasan -> validasi gagal
        $this->actingAs($this->pengepulA)
            ->post(route('mitra.order-setor.tolak', $order->order_number), ['alasan' => ''])
            ->assertSessionHasErrors('alasan');
        $this->assertSame(OrderSetor::STATUS_MENUNGGU, $order->fresh()->status);

        // Dengan alasan valid -> ditolak
        $this->actingAs($this->pengepulA)
            ->post(route('mitra.order-setor.tolak', $order->order_number), [
                'alasan' => 'Kuota penjemputan hari ini sudah penuh.',
            ])
            ->assertRedirect(route('mitra.order-setor.show', $order->order_number));

        $order->refresh();
        $this->assertSame(OrderSetor::STATUS_DITOLAK, $order->status);
        $this->assertSame('Kuota penjemputan hari ini sudah penuh.', $order->cancel_reason);
        $this->assertNotNull($order->cancelled_at);
    }

    public function test_jadwal_penjemputan_hanya_untuk_metode_jemput_dan_status_diterima(): void
    {
        $tanggal = now()->addDay()->toDateString();

        // 1. Metode Jemput pada status menunggu -> ditolak (422)
        $orderMenunggu = $this->buatOrder($this->mitraA, ['metode' => OrderSetor::METODE_JEMPUT]);
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.jadwal', $orderMenunggu->order_number), [
                'tanggal'     => $tanggal,
                'jam_mulai'   => '09:00',
                'jam_selesai' => '11:00',
            ])
            ->assertStatus(422);

        // 2. Metode Antar pada status diterima -> ditolak (422)
        $orderAntar = $this->buatOrder($this->mitraA, [
            'metode'        => OrderSetor::METODE_ANTAR,
            'alamat_jemput' => null,
            'status'        => OrderSetor::STATUS_DITERIMA,
            'confirmed_at'  => now(),
        ]);
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.jadwal', $orderAntar->order_number), [
                'tanggal'     => $tanggal,
                'jam_mulai'   => '09:00',
                'jam_selesai' => '11:00',
            ])
            ->assertStatus(422);

        // 3. Metode Jemput pada status diterima -> tersimpan
        $orderJemput = $this->buatOrder($this->mitraA, [
            'metode'       => OrderSetor::METODE_JEMPUT,
            'status'       => OrderSetor::STATUS_DITERIMA,
            'confirmed_at' => now(),
        ]);
        $this->actingAs($this->pengepulA)
            ->post(route('mitra.order-setor.jadwal', $orderJemput->order_number), [
                'tanggal'        => $tanggal,
                'jam_mulai'      => '14:00',
                'jam_selesai'    => '17:00',
                'catatan_jemput' => 'Kurir menghubungi 15 menit sebelum tiba',
            ])
            ->assertRedirect(route('mitra.order-setor.show', $orderJemput->order_number));

        $orderJemput->refresh();
        $this->assertSame($tanggal, $orderJemput->jadwal_jemput_tanggal->toDateString());
        $this->assertSame('14:00', $orderJemput->jadwal_jemput_mulai);
        $this->assertSame('17:00', $orderJemput->jadwal_jemput_selesai);
        $this->assertSame('Kurir menghubungi 15 menit sebelum tiba', $orderJemput->catatan_jemput);
    }

    public function test_input_berat_aktual_memakai_harga_terkunci_dari_9_1_meski_harga_mitra_berubah(): void
    {
        $order = $this->buatOrder($this->mitraA, [
            'harga_per_kg' => 3500, // harga terkunci saat order dibuat di 9.1
            'status'       => OrderSetor::STATUS_DITERIMA,
            'confirmed_at' => now(),
        ]);

        // Mitra mengubah harga plastik di pengaturan setelah order dibuat (3500 -> 9000)
        MitraHarga::where('mitra_id', $this->mitraA->id)
            ->where('category_id', $this->kategoriPlastik->id)
            ->update(['harga_per_kg' => 9000]);

        $this->actingAs($this->pengepulA)
            ->post(route('mitra.order-setor.timbang', $order->order_number), [
                'berat_aktual'    => 5.2,
                'metode_bayar'    => OrderSetor::METODE_BAYAR_TUNAI,
                'catatan_timbang' => 'Plastik bersih dan kering',
            ])
            ->assertRedirect(route('mitra.order-setor.show', $order->order_number));

        $order->refresh();
        $this->assertSame(OrderSetor::STATUS_DITIMBANG, $order->status);
        $this->assertEquals(5.2, $order->berat_aktual);
        // 5.2 * 3500 = 18200 (BUKAN 5.2 * 9000 = 46800)
        $this->assertSame(18200, $order->total_aktual);
        $this->assertSame('tunai', $order->metode_bayar);
        $this->assertNotNull($order->weighed_at);
    }

    public function test_alur_lengkap_tahap_order_setor_dari_menunggu_hingga_selesai(): void
    {
        $order = $this->buatOrder($this->mitraA);

        // Tidak boleh langsung timbang atau selesai saat masih menunggu
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.timbang', $order->order_number), ['berat_aktual' => 4.0])
            ->assertStatus(422);
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.bayar', $order->order_number))
            ->assertStatus(422);

        // 1. Terima (menunggu -> diterima)
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.terima', $order->order_number))
            ->assertOk()
            ->assertJsonPath('order.status', OrderSetor::STATUS_DITERIMA);

        // Tidak boleh langsung selesai sebelum ditimbang
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.bayar', $order->order_number))
            ->assertStatus(422);

        // 2. Atur jadwal penjemputan (tetap diterima)
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.jadwal', $order->order_number), [
                'tanggal'     => now()->toDateString(),
                'jam_mulai'   => '14:00',
                'jam_selesai' => '17:00',
            ])
            ->assertOk()
            ->assertJsonPath('order.status', OrderSetor::STATUS_DITERIMA);

        // 3. Input berat aktual (diterima -> ditimbang)
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.timbang', $order->order_number), [
                'berat_aktual' => 6.5,
                'metode_bayar' => OrderSetor::METODE_BAYAR_TUNAI,
            ])
            ->assertOk()
            ->assertJsonPath('order.status', OrderSetor::STATUS_DITIMBANG)
            ->assertJsonPath('order.total_aktual', 22750);

        // 9.3 · Mitra membayar tunai, lalu penyetor mengonfirmasi (ditimbang -> selesai)
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.bayar', $order->order_number))
            ->assertOk()
            ->assertJsonPath('order.status', OrderSetor::STATUS_DITIMBANG);
        $this->actingAs($order->user)
            ->post(route('setor.konfirmasi', $order->order_number))
            ->assertRedirect(route('setor.show', $order->order_number));

        $order->refresh();
        $this->assertSame(OrderSetor::STATUS_SELESAI, $order->status);
        $this->assertNotNull($order->completed_at);

        // Setelah selesai, tidak bisa ditimbang ulang atau ditolak
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.timbang', $order->order_number), ['berat_aktual' => 7.0])
            ->assertStatus(422);
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.tolak', $order->order_number), ['alasan' => 'Sudah selesai'])
            ->assertStatus(422);
    }
}
