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
 * 9.2.4 · Testing proses order setor (PPLTIMB-178).
 *
 * Skenario utama:
 * 1. Terima, tolak (wajib alasan), dan jadwalkan order (metode Jemput).
 * 2. Nilai bayar dihitung benar dari berat aktual × harga terkunci (dari 9.1).
 * 3. Pengepul lain dan pengguna biasa (serta admin) tidak bisa mengakses order (403).
 * 4. Status berubah sesuai tahap & menolak transisi loncat / terminal state.
 */
class ProsesOrderSetorTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private User $penggunaLain;
    private User $admin;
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

        $this->admin = User::factory()->create(['role' => User::ADMIN]);
        $this->customer = User::factory()->create(['name' => 'Rina Wijaya', 'role' => User::PENGGUNA]);
        $this->penggunaLain = User::factory()->create(['name' => 'Pengguna Biasa', 'role' => User::PENGGUNA]);

        Profile::create([
            'user_id'      => $this->customer->id,
            'kelurahan_id' => $kelurahan->id,
            'patokan'      => 'Pagar hitam depan pos satpam',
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

    // -------------------------------------------------------------------------
    // 1. Terima, tolak, dan jadwalkan order
    // -------------------------------------------------------------------------

    public function test_terima_order_mengubah_status_menunggu_ke_diterima(): void
    {
        $order = $this->buatOrder($this->mitraA);

        $this->actingAs($this->pengepulA)
            ->post(route('mitra.order-setor.terima', $order->order_number))
            ->assertRedirect(route('mitra.order-setor.show', $order->order_number));

        $order->refresh();
        $this->assertSame(OrderSetor::STATUS_DITERIMA, $order->status);
        $this->assertNotNull($order->confirmed_at);
    }

    public function test_tolak_order_mewajibkan_alasan_minimal_5_karakter(): void
    {
        $order = $this->buatOrder($this->mitraA);

        // Kosong ditolak validasi
        $this->actingAs($this->pengepulA)
            ->post(route('mitra.order-setor.tolak', $order->order_number), ['alasan' => '   '])
            ->assertSessionHasErrors('alasan');

        // Terlalu pendek (< 5 karakter) ditolak validasi
        $this->actingAs($this->pengepulA)
            ->post(route('mitra.order-setor.tolak', $order->order_number), ['alasan' => 'Pen'])
            ->assertSessionHasErrors('alasan');

        $this->assertSame(OrderSetor::STATUS_MENUNGGU, $order->fresh()->status);

        // Alasan valid -> status ditolak + cancel_reason tersimpan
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

    public function test_jadwal_penjemputan_validasi_tanggal_jam_dan_pembaruan_jadwal(): void
    {
        $order = $this->buatOrder($this->mitraA, [
            'metode'       => OrderSetor::METODE_JEMPUT,
            'status'       => OrderSetor::STATUS_DITERIMA,
            'confirmed_at' => now(),
        ]);

        // Tanggal kemarin -> gagal validasi
        $this->actingAs($this->pengepulA)
            ->post(route('mitra.order-setor.jadwal', $order->order_number), [
                'tanggal'     => now()->subDay()->toDateString(),
                'jam_mulai'   => '09:00',
                'jam_selesai' => '11:00',
            ])
            ->assertSessionHasErrors('tanggal');

        // Jam selesai <= jam mulai -> gagal validasi
        $this->actingAs($this->pengepulA)
            ->post(route('mitra.order-setor.jadwal', $order->order_number), [
                'tanggal'     => now()->toDateString(),
                'jam_mulai'   => '14:00',
                'jam_selesai' => '14:00',
            ])
            ->assertSessionHasErrors('jam_selesai');

        // Jadwal valid pertama
        $besok = now()->addDay()->toDateString();
        $this->actingAs($this->pengepulA)
            ->post(route('mitra.order-setor.jadwal', $order->order_number), [
                'tanggal'        => $besok,
                'jam_mulai'      => '08:00',
                'jam_selesai'    => '11:00',
                'catatan_jemput' => 'Petugas datang pagi',
            ])
            ->assertRedirect(route('mitra.order-setor.show', $order->order_number));

        $order->refresh();
        $this->assertSame($besok, $order->jadwal_jemput_tanggal->toDateString());
        $this->assertSame('08:00', $order->jadwal_jemput_mulai);
        $this->assertSame('11:00', $order->jadwal_jemput_selesai);

        // Jadwal dapat diperbarui selama status masih diterima
        $lusa = now()->addDays(2)->toDateString();
        $this->actingAs($this->pengepulA)
            ->post(route('mitra.order-setor.jadwal', $order->order_number), [
                'tanggal'        => $lusa,
                'jam_mulai'      => '14:00',
                'jam_selesai'    => '17:00',
                'catatan_jemput' => 'Pindah ke jadwal sore',
            ])
            ->assertRedirect(route('mitra.order-setor.show', $order->order_number));

        $order->refresh();
        $this->assertSame($lusa, $order->jadwal_jemput_tanggal->toDateString());
        $this->assertSame('14:00', $order->jadwal_jemput_mulai);
        $this->assertSame('17:00', $order->jadwal_jemput_selesai);
        $this->assertSame('Pindah ke jadwal sore', $order->catatan_jemput);
    }

    public function test_jadwal_penjemputan_ditolak_untuk_metode_antar_sendiri(): void
    {
        $orderAntar = $this->buatOrder($this->mitraA, [
            'metode'        => OrderSetor::METODE_ANTAR,
            'alamat_jemput' => null,
            'status'        => OrderSetor::STATUS_DITERIMA,
            'confirmed_at'  => now(),
        ]);

        // Via HTTP backend -> 422
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.jadwal', $orderAntar->order_number), [
                'tanggal'     => now()->toDateString(),
                'jam_mulai'   => '10:00',
                'jam_selesai' => '12:00',
            ])
            ->assertStatus(422);

        // Via Livewire -> modal tidak terbuka & jadwal tetap kosong
        Livewire::actingAs($this->pengepulA)
            ->test(ProsesOrderSetor::class, ['order' => $orderAntar])
            ->call('bukaModal', 'jadwal')
            ->assertSet('modal', null);

        $this->assertNull($orderAntar->fresh()->jadwal_jemput_tanggal);
    }

    // -------------------------------------------------------------------------
    // 2. Nilai bayar dihitung benar dari berat aktual × harga terkunci
    // -------------------------------------------------------------------------

    public function test_nilai_bayar_dihitung_benar_dari_berat_aktual_kali_harga_terkunci(): void
    {
        $order = $this->buatOrder($this->mitraA, [
            'harga_per_kg' => 3500,
            'status'       => OrderSetor::STATUS_DITERIMA,
            'confirmed_at' => now(),
        ]);

        // Ubah harga di pengaturan mitra (3500 -> 12000) untuk memastikan harga terkunci tetap dipakai
        MitraHarga::where('mitra_id', $this->mitraA->id)
            ->where('category_id', $this->kategoriPlastik->id)
            ->update(['harga_per_kg' => 12000]);

        // Input berat desimal: 2.75 kg × Rp 3.500 = Rp 9.625 (bebas komisi)
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.timbang', $order->order_number), [
                'berat_aktual' => 2.75,
                'metode_bayar' => OrderSetor::METODE_BAYAR_TUNAI,
            ])
            ->assertOk()
            ->assertJsonPath('order.status', OrderSetor::STATUS_DITIMBANG)
            ->assertJsonPath('order.total_aktual', 9625);

        // Koreksi berat aktual saat masih status ditimbang: 4.5 kg × Rp 3.500 = Rp 15.750
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.timbang', $order->order_number), [
                'berat_aktual' => 4.5,
                'metode_bayar' => OrderSetor::METODE_BAYAR_TRANSFER,
            ])
            ->assertOk()
            ->assertJsonPath('order.total_aktual', 15750);

        $order->refresh();
        $this->assertEquals(4.5, $order->berat_aktual);
        $this->assertSame(15750, $order->total_aktual);
        $this->assertSame('transfer', $order->metode_bayar);
    }

    public function test_validasi_berat_aktual_menolak_nilai_tidak_valid(): void
    {
        $order = $this->buatOrder($this->mitraA, [
            'status'       => OrderSetor::STATUS_DITERIMA,
            'confirmed_at' => now(),
        ]);

        foreach (['', 0, -1.5, 5001, 'bukan-angka'] as $beratSalah) {
            $this->actingAs($this->pengepulA)
                ->post(route('mitra.order-setor.timbang', $order->order_number), [
                    'berat_aktual' => $beratSalah,
                ])
                ->assertSessionHasErrors('berat_aktual');
        }

        $this->assertSame(OrderSetor::STATUS_DITERIMA, $order->fresh()->status);
        $this->assertNull($order->fresh()->berat_aktual);
    }

    // -------------------------------------------------------------------------
    // 3. Pengepul lain dan pengguna biasa tidak bisa mengakses order (403)
    // -------------------------------------------------------------------------

    public function test_pengguna_biasa_dan_admin_mendapat_403_pada_semua_endpoint_dan_livewire(): void
    {
        $order = $this->buatOrder($this->mitraA);

        foreach ([$this->customer, $this->penggunaLain, $this->admin] as $aktor) {
            $this->actingAs($aktor)->get(route('mitra.order-setor.index'))->assertForbidden();
            $this->actingAs($aktor)->get(route('mitra.order-setor.show', $order->order_number))->assertForbidden();
            $this->actingAs($aktor)->post(route('mitra.order-setor.terima', $order->order_number))->assertForbidden();
            $this->actingAs($aktor)->post(route('mitra.order-setor.tolak', $order->order_number), ['alasan' => 'Alasan uji coba'])->assertForbidden();
            $this->actingAs($aktor)->post(route('mitra.order-setor.jadwal', $order->order_number), [
                'tanggal'     => now()->toDateString(),
                'jam_mulai'   => '09:00',
                'jam_selesai' => '11:00',
            ])->assertForbidden();
            $this->actingAs($aktor)->post(route('mitra.order-setor.timbang', $order->order_number), ['berat_aktual' => 5.0])->assertForbidden();
            $this->actingAs($aktor)->post(route('mitra.order-setor.bayar', $order->order_number))->assertForbidden();

            Livewire::actingAs($aktor)
                ->test(ProsesOrderSetor::class, ['order' => $order])
                ->assertForbidden();
        }
    }

    public function test_pengepul_lain_mendapat_403_pada_semua_endpoint_dan_komponen_livewire(): void
    {
        $orderMilikA = $this->buatOrder($this->mitraA);

        // Semua route HTTP -> 403 (termasuk saat payload sengaja tidak lengkap)
        $this->actingAs($this->pengepulB)->get(route('mitra.order-setor.show', $orderMilikA->order_number))->assertForbidden();
        $this->actingAs($this->pengepulB)->post(route('mitra.order-setor.terima', $orderMilikA->order_number))->assertForbidden();
        $this->actingAs($this->pengepulB)->post(route('mitra.order-setor.tolak', $orderMilikA->order_number), ['alasan' => ''])->assertForbidden();
        $this->actingAs($this->pengepulB)->post(route('mitra.order-setor.jadwal', $orderMilikA->order_number), [])->assertForbidden();
        $this->actingAs($this->pengepulB)->post(route('mitra.order-setor.timbang', $orderMilikA->order_number), [])->assertForbidden();
        $this->actingAs($this->pengepulB)->post(route('mitra.order-setor.bayar', $orderMilikA->order_number))->assertForbidden();

        // Livewire mount langsung ke dashboard / detail milik mitra lain -> 403
        Livewire::actingAs($this->pengepulB)
            ->test(DashboardPengepul::class, ['mitra' => $this->mitraA])
            ->assertForbidden();

        Livewire::actingAs($this->pengepulB)
            ->test(ProsesOrderSetor::class, ['order' => $orderMilikA])
            ->assertForbidden();

        // Status order milik mitra A tetap utuh
        $this->assertSame(OrderSetor::STATUS_MENUNGGU, $orderMilikA->fresh()->status);
    }

    public function test_order_tidak_ditemukan_mengembalikan_404(): void
    {
        $this->actingAs($this->pengepulA)
            ->get(route('mitra.order-setor.show', 'ST-TIDAK-ADA'))
            ->assertNotFound();
    }

    // -------------------------------------------------------------------------
    // 4. Status berubah sesuai tahap & proteksi terminal / loncat tahap
    // -------------------------------------------------------------------------

    public function test_alur_status_metode_antar_sendiri_tanpa_jadwal_hingga_selesai(): void
    {
        $order = $this->buatOrder($this->mitraA, [
            'metode'        => OrderSetor::METODE_ANTAR,
            'alamat_jemput' => null,
            'harga_per_kg'  => 2000,
            'total_estimasi' => 10000,
        ]);

        // menunggu -> diterima
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.terima', $order->order_number))
            ->assertOk()
            ->assertJsonPath('order.status', OrderSetor::STATUS_DITERIMA);

        // diterima -> ditimbang (7.5 kg × Rp 2.000 = Rp 15.000)
        $this->actingAs($this->pengepulA)
            ->postJson(route('mitra.order-setor.timbang', $order->order_number), [
                'berat_aktual' => 7.5,
                'metode_bayar' => OrderSetor::METODE_BAYAR_TUNAI,
            ])
            ->assertOk()
            ->assertJsonPath('order.status', OrderSetor::STATUS_DITIMBANG)
            ->assertJsonPath('order.total_aktual', 15000);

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
        $this->assertNotNull($order->confirmed_at);
        $this->assertNotNull($order->weighed_at);
        $this->assertNotNull($order->completed_at);
    }

    public function test_terminal_state_ditolak_dibatalkan_dan_selesai_tidak_dapat_diproses_lagi(): void
    {
        $terminalOrders = [
            $this->buatOrder($this->mitraA, ['status' => OrderSetor::STATUS_DITOLAK, 'cancel_reason' => 'Penuh', 'cancelled_at' => now()]),
            $this->buatOrder($this->mitraA, ['status' => OrderSetor::STATUS_DIBATALKAN, 'cancel_reason' => 'Batal customer', 'cancelled_at' => now()]),
            $this->buatOrder($this->mitraA, ['status' => OrderSetor::STATUS_SELESAI, 'berat_aktual' => 5.0, 'total_aktual' => 17500, 'completed_at' => now()]),
        ];

        foreach ($terminalOrders as $order) {
            $statusAwal = $order->status;

            $this->actingAs($this->pengepulA)->postJson(route('mitra.order-setor.terima', $order->order_number))->assertStatus(422);
            $this->actingAs($this->pengepulA)->postJson(route('mitra.order-setor.tolak', $order->order_number), ['alasan' => 'Alasan uji coba'])->assertStatus(422);
            $this->actingAs($this->pengepulA)->postJson(route('mitra.order-setor.jadwal', $order->order_number), [
                'tanggal'     => now()->toDateString(),
                'jam_mulai'   => '09:00',
                'jam_selesai' => '11:00',
            ])->assertStatus(422);
            $this->actingAs($this->pengepulA)->postJson(route('mitra.order-setor.timbang', $order->order_number), ['berat_aktual' => 5.0])->assertStatus(422);
            $this->actingAs($this->pengepulA)->postJson(route('mitra.order-setor.bayar', $order->order_number))->assertStatus(422);

            $this->assertSame($statusAwal, $order->fresh()->status);
        }
    }
}
