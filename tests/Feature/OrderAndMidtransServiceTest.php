<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Listing;
use App\Models\MitraPengepul;
use App\Models\Order;
use App\Models\OrderSetor;
use App\Models\Payment;
use App\Models\Profile;
use App\Models\SetorPayment;
use App\Models\User;
use App\Models\WilayahKelurahan;
use App\Services\MidtransSetorService;
use App\Services\OrderService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderAndMidtransServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;
    private User $seller;
    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([WilayahSeeder::class, CategorySeeder::class]);

        $kelurahan = WilayahKelurahan::firstOrFail();
        $kategori = Category::where('type', Category::TYPE_BEKAS)->firstOrFail();

        $this->buyer = User::factory()->create();
        Profile::create(['user_id' => $this->buyer->id, 'kelurahan_id' => $kelurahan->id]);

        $this->seller = User::factory()->create();
        Profile::create(['user_id' => $this->seller->id, 'kelurahan_id' => $kelurahan->id]);

        $this->listing = Listing::create([
            'user_id'      => $this->seller->id,
            'category_id'  => $kategori->id,
            'kelurahan_id' => $kelurahan->id,
            'title'        => 'Sepeda Lipat Bekas',
            'description'  => 'Kondisi masih mulus terawat.',
            'price'        => 500000,
            'condition'    => 'baik',
            'status'       => Listing::AKTIF,
        ]);
    }

    public function test_order_service_membuat_order_dan_mengunci_listing(): void
    {
        $service = app(OrderService::class);
        $order = $service->createOrder($this->listing, $this->buyer, [
            'delivery_method' => Order::DELIVERY_COD,
        ]);

        $this->assertSame(Order::STATUS_MENUNGGU_BAYAR, $order->status);
        $this->assertSame(500000, (int) $order->agreed_price);
        $this->assertSame(Listing::DIPESAN, $this->listing->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'order_id'     => $order->id,
            'amount'       => 500000,
            'platform_fee' => 15000,
            'status'       => Payment::STATUS_MENUNGGU,
        ]);
    }

    public function test_order_service_siklus_serah_terima_dan_batal(): void
    {
        $service = app(OrderService::class);
        $order = $service->createOrder($this->listing, $this->buyer, ['delivery_method' => Order::DELIVERY_COD]);

        // Belum dibayar tidak bisa diserahkan
        $this->assertFalse($service->markDiserahkan($order));

        $order->update(['status' => Order::STATUS_DIBAYAR]);
        $this->assertTrue($service->markDiserahkan($order));
        $this->assertSame(Order::STATUS_DISERAHKAN, $order->fresh()->status);

        // Sudah diserahkan tidak bisa dibatalkan
        $this->assertFalse($service->cancelOrder($order, $this->buyer, 'Ingin batal'));

        $this->assertTrue($service->markDiterima($order));
        $this->assertSame(Order::STATUS_SELESAI, $order->fresh()->status);
        $this->assertSame(Listing::TERJUAL, $this->listing->fresh()->status);
    }

    public function test_midtrans_setor_service_membuat_token_dan_validasi_nominal(): void
    {
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token'        => 'snap-setor-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-setor-123',
            ], 201),
        ]);

        $pengepulUser = User::factory()->create(['role' => User::PENGEPUL]);
        $kelurahan = WilayahKelurahan::firstOrFail();
        $mitra = $pengepulUser->mitra()->create([
            'nama_usaha'     => 'Lapak Daur Maju',
            'telepon'        => '081234567890',
            'alamat'         => 'Jl. Raya 1',
            'kelurahan_id'   => $kelurahan->id,
            'layanan_jemput' => true,
            'layanan_antar'  => true,
            'status'         => MitraPengepul::TERVERIFIKASI,
        ]);

        $kategori = Category::where('type', Category::TYPE_DAUR_ULANG)->firstOrFail();
        $orderSetor = OrderSetor::create([
            'order_number'    => OrderSetor::generateOrderNumber(),
            'user_id'         => $this->buyer->id,
            'mitra_id'        => $mitra->id,
            'category_id'     => $kategori->id,
            'perkiraan_berat' => 10,
            'berat_aktual'    => 10,
            'harga_per_kg'    => 3000,
            'total_estimasi'  => 30000,
            'total_aktual'    => 30000,
            'metode'          => OrderSetor::METODE_ANTAR,
            'status'          => OrderSetor::STATUS_DITIMBANG,
        ]);

        $setorService = app(MidtransSetorService::class);
        $snap = $setorService->createSnapToken($orderSetor);
        $this->assertSame('snap-setor-123', $snap['token']);

        $bayar = SetorPayment::where('order_setor_id', $orderSetor->id)->firstOrFail();

        // Nominal tidak cocok ditolak
        $statusMismatch = $setorService->applyPayload($bayar->midtrans_order_id, [
            'transaction_status' => 'settlement',
            'gross_amount'       => '10000',
            'transaction_id'     => 'tx-bad',
            'payment_type'       => 'qris',
        ]);
        $this->assertSame(Payment::STATUS_MENUNGGU, $statusMismatch);

        // Nominal cocok berhasil
        $statusOk = $setorService->applyPayload($bayar->midtrans_order_id, [
            'transaction_status' => 'settlement',
            'gross_amount'       => '30000',
            'transaction_id'     => 'tx-ok',
            'payment_type'       => 'qris',
        ]);
        $this->assertSame(Payment::STATUS_BERHASIL, $statusOk);
    }
}
