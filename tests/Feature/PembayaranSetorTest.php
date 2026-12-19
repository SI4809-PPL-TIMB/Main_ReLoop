<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MitraHarga;
use App\Models\MitraPengepul;
use App\Models\OrderSetor;
use App\Models\Payment;
use App\Models\SetorPayment;
use App\Models\User;
use App\Models\WilayahKecamatan;
use Database\Seeders\CategorySeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

/**
 * 9.3.4 · Testing pembayaran setoran lewat Midtrans sandbox dan konfirmasi penyetor (PPLTIMB-203).
 */
class PembayaranSetorTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_KEY = 'SB-Mid-server-TEST';

    private User $customer;
    private User $pengepul;
    private MitraPengepul $mitra;
    private Category $plastik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([WilayahSeeder::class, CategorySeeder::class]);
        config(['services.midtrans.server_key' => self::SERVER_KEY, 'services.midtrans.is_production' => false]);

        $this->plastik = Category::where('slug', 'plastik')->firstOrFail();
        $kecamatan = WilayahKecamatan::with('kelurahan')->firstOrFail();

        $this->customer = User::factory()->create(['role' => User::PENGGUNA]);
        $this->pengepul = User::factory()->create(['role' => User::PENGEPUL]);
        $this->mitra = $this->pengepul->mitra()->create([
            'nama_usaha'     => 'Bank Sampah Hijau Lestari',
            'telepon'        => '081234567890',
            'alamat'         => 'Jl. Margonda No. 10',
            'kelurahan_id'   => $kecamatan->kelurahan->first()->id,
            'layanan_jemput' => true,
            'layanan_antar'  => true,
        ]);
        $this->mitra->forceFill(['status' => MitraPengepul::TERVERIFIKASI])->save();
        MitraHarga::create(['mitra_id' => $this->mitra->id, 'category_id' => $this->plastik->id, 'harga_per_kg' => 3500]);
    }

    /** Order setor yang sudah ditimbang 5,2 kg × Rp 3.500 terkunci = Rp 18.200. */
    private function orderDitimbang(string $metodeBayar): OrderSetor
    {
        return OrderSetor::create([
            'order_number'    => OrderSetor::generateOrderNumber(),
            'user_id'         => $this->customer->id,
            'mitra_id'        => $this->mitra->id,
            'category_id'     => $this->plastik->id,
            'perkiraan_berat' => 5.0,
            'harga_per_kg'    => 3500,
            'total_estimasi'  => 17500,
            'metode'          => OrderSetor::METODE_ANTAR,
            'status'          => OrderSetor::STATUS_DITIMBANG,
            'berat_aktual'    => 5.2,
            'total_aktual'    => 18200,
            'metode_bayar'    => $metodeBayar,
            'confirmed_at'    => now(),
            'weighed_at'      => now(),
        ]);
    }

    private function fakeSnap(): void
    {
        Http::fake(['*/snap/v1/transactions' => Http::response(['token' => 'snap-token-123', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-123'])]);
    }

    private function webhook(string $midtransOrderId, string $status, string $gross = '18200.00', array $extra = [])
    {
        $code = $status === 'settlement' ? '200' : '202';

        return $this->postJson('/api/midtrans/webhook', array_merge([
            'order_id'           => $midtransOrderId,
            'status_code'        => $code,
            'gross_amount'       => $gross,
            'signature_key'      => hash('sha512', $midtransOrderId.$code.$gross.self::SERVER_KEY),
            'transaction_status' => $status,
            'transaction_id'     => 'trx-'.$midtransOrderId,
            'payment_type'       => 'qris',
        ], $extra));
    }

    public function test_bayar_tunai_lalu_penyetor_konfirmasi_menyelesaikan_order(): void
    {
        $order = $this->orderDitimbang(OrderSetor::METODE_BAYAR_TUNAI);

        $this->actingAs($this->pengepul)
            ->post(route('mitra.order-setor.bayar', $order->order_number))
            ->assertRedirect(route('mitra.order-setor.show', $order->order_number));

        $bayar = $order->fresh()->pembayaran;
        $this->assertSame(SetorPayment::METHOD_TUNAI, $bayar->method);
        $this->assertSame(Payment::STATUS_BERHASIL, $bayar->status);
        $this->assertSame(18200, $bayar->amount); // berat aktual × harga per kg terkunci
        $this->assertSame(OrderSetor::STATUS_DITIMBANG, $order->fresh()->status); // belum selesai sebelum dikonfirmasi
        $this->assertTrue($this->customer->notifications()->get()->contains(fn ($n) => $n->data['event'] === 'pembayaran_setoran'));

        $this->actingAs($this->customer)
            ->get(route('setor.show', $order->order_number))
            ->assertSee('Pembayaran Tercatat')
            ->assertSee('Uang Sudah Diterima');

        $this->actingAs($this->customer)
            ->post(route('setor.konfirmasi', $order->order_number))
            ->assertRedirect(route('setor.show', $order->order_number));

        $order->refresh();
        $this->assertSame(OrderSetor::STATUS_SELESAI, $order->status);
        $this->assertNotNull($order->completed_at);

        // Mitra ikut diberi tahu bahwa penyetor sudah menerima uangnya
        $notifMitra = $this->pengepul->notifications()->get()->where('data.event', 'setoran_dikonfirmasi');
        $this->assertCount(1, $notifMitra);
        $this->assertStringContainsString('Rp 18.200', $notifMitra->first()->data['body']);
    }

    public function test_konfirmasi_ditolak_sebelum_dibayar_dan_hanya_untuk_penyetor(): void
    {
        $order = $this->orderDitimbang(OrderSetor::METODE_BAYAR_TUNAI);

        $this->actingAs($this->customer)
            ->post(route('setor.konfirmasi', $order->order_number))
            ->assertSessionHas('error');
        $this->assertSame(OrderSetor::STATUS_DITIMBANG, $order->fresh()->status);

        $order->catatPembayaranTunai();
        $this->actingAs($this->pengepul)->post(route('setor.konfirmasi', $order->order_number))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('setor.konfirmasi', $order->order_number))->assertForbidden();
        $this->assertSame(OrderSetor::STATUS_DITIMBANG, $order->fresh()->status);
        $this->assertCount(0, $this->pengepul->notifications()->get()->where('data.event', 'setoran_dikonfirmasi'));
    }

    public function test_bayar_transfer_lewat_midtrans_sukses_dan_webhook_dobel_tidak_diproses_dua_kali(): void
    {
        $this->fakeSnap();
        $order = $this->orderDitimbang(OrderSetor::METODE_BAYAR_TRANSFER);

        $this->actingAs($this->pengepul)
            ->postJson(route('mitra.order-setor.bayar', $order->order_number))
            ->assertOk()
            ->assertJsonPath('token', 'snap-token-123');

        Http::assertSent(fn ($r) => $r['transaction_details']['gross_amount'] === 18200);
        $bayar = $order->fresh()->pembayaran;
        $this->assertSame(Payment::STATUS_MENUNGGU, $bayar->status);
        $this->assertStringStartsWith($order->order_number.'-', $bayar->midtrans_order_id);

        $this->webhook($bayar->midtrans_order_id, 'settlement')->assertOk()->assertJsonPath('status', Payment::STATUS_BERHASIL);
        $this->webhook($bayar->midtrans_order_id, 'settlement')->assertOk()->assertJsonPath('status', Payment::STATUS_BERHASIL);
        // Notifikasi susulan "expire" tidak boleh membatalkan pembayaran yang sudah berhasil.
        $this->webhook($bayar->midtrans_order_id, 'expire')->assertOk()->assertJsonPath('status', Payment::STATUS_BERHASIL);

        $bayar->refresh();
        $this->assertSame(Payment::STATUS_BERHASIL, $bayar->status);
        $this->assertSame(Payment::METHOD_QRIS, $bayar->method);
        $this->assertSame(1, $this->customer->notifications()->get()->where('data.event', 'pembayaran_setoran')->count());
        $this->assertSame(OrderSetor::STATUS_DITIMBANG, $order->fresh()->status);

        // Setelah dibayar, mitra tidak bisa bayar ulang atau mengubah berat.
        $this->actingAs($this->pengepul)->postJson(route('mitra.order-setor.bayar', $order->order_number))->assertStatus(422);
        $this->actingAs($this->pengepul)
            ->postJson(route('mitra.order-setor.timbang', $order->order_number), ['berat_aktual' => 9])
            ->assertStatus(422);
    }

    public function test_klik_bayar_dua_kali_hanya_membuat_satu_transaksi_midtrans(): void
    {
        $this->fakeSnap();
        $order = $this->orderDitimbang(OrderSetor::METODE_BAYAR_TRANSFER);

        $this->actingAs($this->pengepul)->postJson(route('mitra.order-setor.bayar', $order->order_number))->assertOk();
        $midtransOrderId = $order->fresh()->pembayaran->midtrans_order_id;

        $this->actingAs($this->pengepul)
            ->postJson(route('mitra.order-setor.bayar', $order->order_number))
            ->assertOk()
            ->assertJsonPath('token', 'snap-token-123');

        Http::assertSentCount(1);
        $this->assertSame($midtransOrderId, $order->fresh()->pembayaran->midtrans_order_id);
        $this->assertSame(1, SetorPayment::where('order_setor_id', $order->id)->count());
        // Lock dilepas setelah selesai, jadi percobaan berikutnya tidak tertahan.
        $this->assertTrue(Cache::lock('setor-snap:'.$order->id)->get());
    }

    public function test_bayar_saat_request_lain_masih_proses_dapat_pesan_tunggu(): void
    {
        $this->fakeSnap();
        $order = $this->orderDitimbang(OrderSetor::METODE_BAYAR_TRANSFER);

        $lock = Mockery::mock(Lock::class);
        $lock->shouldReceive('block')->andThrow(new LockTimeoutException);
        Cache::partialMock()->shouldReceive('lock')->with('setor-snap:'.$order->id, 30)->andReturn($lock);

        $this->actingAs($this->pengepul)
            ->postJson(route('mitra.order-setor.bayar', $order->order_number))
            ->assertStatus(409)
            ->assertJsonPath('message', 'Pembayaran sedang diproses. Tunggu sebentar lalu coba lagi.');

        Http::assertNothingSent();
    }

    public function test_pembayaran_midtrans_gagal_bisa_diulang_dengan_order_id_baru(): void
    {
        $this->fakeSnap();
        $order = $this->orderDitimbang(OrderSetor::METODE_BAYAR_TRANSFER);

        $this->actingAs($this->pengepul)->postJson(route('mitra.order-setor.bayar', $order->order_number))->assertOk();
        $idPertama = $order->fresh()->pembayaran->midtrans_order_id;

        $this->webhook($idPertama, 'deny')->assertOk()->assertJsonPath('status', Payment::STATUS_GAGAL);
        $this->assertFalse($order->fresh()->sudahDibayar());

        $this->actingAs($this->pengepul)->postJson(route('mitra.order-setor.bayar', $order->order_number))->assertOk();
        $idKedua = $order->fresh()->pembayaran->midtrans_order_id;
        $this->assertNotSame($idPertama, $idKedua);
        $this->assertSame(Payment::STATUS_MENUNGGU, $order->fresh()->pembayaran->status);
    }

    public function test_webhook_dengan_nominal_berbeda_atau_signature_salah_tidak_menandai_lunas(): void
    {
        $this->fakeSnap();
        $order = $this->orderDitimbang(OrderSetor::METODE_BAYAR_TRANSFER);
        $this->actingAs($this->pengepul)->postJson(route('mitra.order-setor.bayar', $order->order_number))->assertOk();
        $id = $order->fresh()->pembayaran->midtrans_order_id;

        $this->webhook($id, 'settlement', '1000.00')->assertOk()->assertJsonPath('status', Payment::STATUS_MENUNGGU);
        $this->webhook($id, 'settlement', '18200.00', ['signature_key' => 'palsu'])->assertForbidden();
        $this->webhook('ST-20260101-ZZZZ-ABC', 'settlement')->assertNotFound();

        $this->assertSame(Payment::STATUS_MENUNGGU, $order->fresh()->pembayaran->status);
    }

    public function test_hanya_mitra_pemilik_yang_bisa_membayar(): void
    {
        $order = $this->orderDitimbang(OrderSetor::METODE_BAYAR_TUNAI);
        $pengepulLain = User::factory()->create(['role' => User::PENGEPUL]);
        $pengepulLain->mitra()->create(['nama_usaha' => 'Lain', 'telepon' => '0812', 'alamat' => 'x', 'kelurahan_id' => $this->mitra->kelurahan_id]);

        $this->actingAs($pengepulLain)->post(route('mitra.order-setor.bayar', $order->order_number))->assertForbidden();
        $this->actingAs($this->customer)->post(route('mitra.order-setor.bayar', $order->order_number))->assertForbidden();
        $this->assertNull($order->fresh()->pembayaran);
    }
}
