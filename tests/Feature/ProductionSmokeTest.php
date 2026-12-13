<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Listing;
use App\Models\ListingPhoto;
use App\Models\MitraPengepul;
use App\Models\MitraReview;
use App\Models\Order;
use App\Models\OrderSetor;
use App\Models\Payment;
use App\Models\Review;
use App\Models\SetorPayment;
use App\Models\User;
use App\Support\ListingPhotos;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 12.2.4 · Uji cepat alur utama di production dengan akun demo.
 *
 * Mencakup:
 * 1. Alur belanja barang bekas end-to-end dengan akun demo (pembeli & penjual).
 * 2. Alur setor sampah ke pengepul end-to-end dengan akun demo (penyetor & pengepul).
 * 3. Verifikasi scheduler aktif (orders:process-auto & streak:reset).
 * 4. Verifikasi webhook Midtrans (validasi signature, tanpa CSRF, idempoten untuk belanja & setor).
 * 5. Verifikasi foto demo & penyimpanan foto permanen (media_disk s3) + readiness check production.
 */
class ProductionSmokeTest extends TestCase
{
    use RefreshDatabase;

    private const MIDTRANS_SERVER_KEY = 'SB-Mid-server-SMOKE-TEST-KEY';
    private const MIDTRANS_CLIENT_KEY = 'SB-Mid-client-SMOKE-TEST-KEY';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        config([
            'services.midtrans.server_key'    => self::MIDTRANS_SERVER_KEY,
            'services.midtrans.client_key'    => self::MIDTRANS_CLIENT_KEY,
            'services.midtrans.is_production' => false,
        ]);
    }

    private function webhookPayload(string $orderId, string $status, string $grossAmount, array $extra = []): array
    {
        $statusCode = $status === 'settlement' ? '200' : '202';

        return array_merge([
            'order_id'           => $orderId,
            'status_code'        => $statusCode,
            'gross_amount'       => $grossAmount,
            'signature_key'      => hash('sha512', $orderId . $statusCode . $grossAmount . self::MIDTRANS_SERVER_KEY),
            'transaction_status' => $status,
            'transaction_id'     => 'smoke-trx-' . $orderId,
            'payment_type'       => 'qris',
            'settlement_time'    => now()->toDateTimeString(),
        ], $extra);
    }

    public function test_alur_belanja_barang_bekas_end_to_end_dengan_akun_demo(): void
    {
        Http::fake([
            '*/snap/v1/transactions' => Http::response([
                'token'        => 'snap-belanja-smoke-001',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-belanja-smoke-001',
            ], 201),
        ]);

        // 1. Login pembeli demo lewat halaman /masuk
        $this->post(route('login.store'), [
            'identifier' => 'pembeli@reloop.test',
            'password'   => 'password',
        ])->assertRedirect();

        $pembeli = User::where('email', 'pembeli@reloop.test')->firstOrFail();
        $penjual = User::where('email', 'penjual@reloop.test')->firstOrFail();

        $this->assertAuthenticatedAs($pembeli);

        // 2. Akses beranda, pencarian, dan detail barang demo aktif milik penjual demo
        $listing = Listing::where('user_id', $penjual->id)
            ->where('status', Listing::AKTIF)
            ->where('title', 'like', 'Laptop Bekas ASUS VivoBook 14%')
            ->with('primaryPhoto')
            ->firstOrFail();

        $this->actingAs($pembeli)->get(route('beranda'))->assertOk();
        $this->actingAs($pembeli)->get(route('cari', ['q' => 'Laptop']))->assertOk()->assertSee($listing->title);
        $this->actingAs($pembeli)->get(route('barang.detail', $listing))->assertOk()->assertSee($listing->title);

        // 3. Checkout dan buat pesanan -> status menunggu_bayar & barang terkunci dipesan
        $this->actingAs($pembeli)->get(route('order.checkout', $listing))->assertOk();

        $checkoutResponse = $this->actingAs($pembeli)->postJson(route('order.store', $listing), [
            'delivery_method' => Order::DELIVERY_COD,
        ]);

        $checkoutResponse->assertStatus(201);
        $orderNumber = $checkoutResponse->json('order.order_number');
        $this->assertNotEmpty($orderNumber);

        $order = Order::with('payment')->where('order_number', $orderNumber)->firstOrFail();
        $this->assertSame(Order::STATUS_MENUNGGU_BAYAR, $order->status);
        $this->assertSame(Listing::DIPESAN, $listing->fresh()->status);
        $this->assertSame((int) round($order->agreed_price * Payment::KOMISI_RATE), (int) $order->payment->platform_fee);

        // 4. Minta Midtrans Snap token
        $this->actingAs($pembeli)
            ->postJson(route('order.snap_token', $orderNumber))
            ->assertOk()
            ->assertJsonPath('token', 'snap-belanja-smoke-001');

        // 5. Simulasi webhook Midtrans settlement (tanpa CSRF) -> status dibayar & payment berhasil
        $gross = number_format((float) $order->agreed_price, 2, '.', '');
        $this->postJson('/api/midtrans/webhook', $this->webhookPayload($orderNumber, 'settlement', $gross))
            ->assertOk()
            ->assertJsonPath('status', Order::STATUS_DIBAYAR);

        $order->refresh();
        $this->assertSame(Order::STATUS_DIBAYAR, $order->status);
        $this->assertSame(Payment::STATUS_BERHASIL, $order->payment->status);

        // 6. Penjual demo menandai barang diserahkan
        $this->actingAs($penjual)->get(route('aktivitas'))->assertOk();
        $this->actingAs($penjual)
            ->post(route('order.diserahkan', $orderNumber))
            ->assertRedirect(route('order.show', $orderNumber));

        $order->refresh();
        $this->assertSame(Order::STATUS_DISERAHKAN, $order->status);
        $this->assertNotNull($order->auto_complete_at);

        // 7. Pembeli demo mengonfirmasi penerimaan barang -> pesanan selesai & barang terjual
        $this->actingAs($pembeli)
            ->post(route('order.terima', $orderNumber))
            ->assertRedirect(route('order.show', $orderNumber));

        $order->refresh();
        $this->assertSame(Order::STATUS_SELESAI, $order->status);
        $this->assertSame(Listing::TERJUAL, $listing->fresh()->status);

        // 8. Pembeli memberi rating & ulasan penjual
        $this->actingAs($pembeli)
            ->get(route('ulasan.create', $orderNumber))
            ->assertOk();

        $this->actingAs($pembeli)
            ->post(route('ulasan.store', $orderNumber), [
                'rating' => 5,
                'body'   => 'Barang sesuai deskripsi dan serah terima lancar.',
            ])
            ->assertRedirect(route('order.show', $orderNumber));

        $this->assertTrue(Review::where('order_id', $order->id)->where('reviewer_id', $pembeli->id)->exists());
    }

    public function test_alur_setor_sampah_ke_pengepul_end_to_end_dengan_akun_demo(): void
    {
        Http::fake([
            '*/snap/v1/transactions' => Http::response([
                'token'        => 'snap-setor-smoke-001',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-setor-smoke-001',
            ], 201),
        ]);

        $penyetor = User::where('email', 'pembeli@reloop.test')->firstOrFail();
        $pengepul = User::where('email', 'hijaulestari@reloop.test')->firstOrFail();
        $mitra = MitraPengepul::where('user_id', $pengepul->id)->firstOrFail();
        $plastik = Category::where('slug', 'plastik')->firstOrFail();

        // 1. Penyetor mencari pengepul di Beji -> mitra terverifikasi tampil, mitra menunggu tidak tampil
        $this->actingAs($penyetor)
            ->get(route('pengepul.index'))
            ->assertOk()
            ->assertSee('Bank Sampah Hijau Lestari')
            ->assertDontSee('Bank Sampah Demo Beji');

        $this->actingAs($penyetor)->get(route('pengepul.show', $mitra))->assertOk();
        $this->actingAs($penyetor)->get(route('setor.create', $mitra))->assertOk();

        // 2. Penyetor membuat order setor (Plastik 5 kg, metode jemput, harga terkunci)
        $hargaPlastik = (int) $mitra->harga()->where('category_id', $plastik->id)->firstOrFail()->harga_per_kg;

        $this->actingAs($penyetor)
            ->post(route('setor.store', $mitra), [
                'category_id'     => $plastik->id,
                'perkiraan_berat' => 5,
                'metode'          => OrderSetor::METODE_JEMPUT,
                'patokan'         => 'Rumah pagar hijau dekat masjid',
                'catatan'         => 'Plastik sudah dipilah dan bersih.',
            ])
            ->assertRedirect();

        $orderSetor = OrderSetor::where('user_id', $penyetor->id)
            ->where('mitra_id', $mitra->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(OrderSetor::STATUS_MENUNGGU, $orderSetor->status);
        $this->assertSame($hargaPlastik, (int) $orderSetor->harga_per_kg);
        $this->assertSame(5 * $hargaPlastik, (int) $orderSetor->total_estimasi);

        // 3. Pengepul demo membuka Aktivitas & halaman proses order -> terima -> jadwal -> timbang
        $this->actingAs($pengepul)
            ->get(route('aktivitas'))
            ->assertOk()
            ->assertSee($orderSetor->order_number);

        $this->actingAs($pengepul)
            ->get(route('mitra.order-setor.show', $orderSetor->order_number))
            ->assertOk();

        $this->actingAs($pengepul)
            ->post(route('mitra.order-setor.terima', $orderSetor->order_number))
            ->assertRedirect(route('mitra.order-setor.show', $orderSetor->order_number));

        $this->assertSame(OrderSetor::STATUS_DITERIMA, $orderSetor->fresh()->status);

        $this->actingAs($pengepul)
            ->post(route('mitra.order-setor.jadwal', $orderSetor->order_number), [
                'tanggal'        => now()->addDay()->toDateString(),
                'jam_mulai'      => '10:00',
                'jam_selesai'    => '12:00',
                'catatan_jemput' => 'Kurir membawa timbangan digital.',
            ])
            ->assertRedirect(route('mitra.order-setor.show', $orderSetor->order_number));

        $this->assertNotNull($orderSetor->fresh()->jadwal_jemput_tanggal);

        // Input berat aktual 5,2 kg dengan metode bayar transfer (Midtrans)
        $this->actingAs($pengepul)
            ->post(route('mitra.order-setor.timbang', $orderSetor->order_number), [
                'berat_aktual'    => 5.2,
                'metode_bayar'    => OrderSetor::METODE_BAYAR_TRANSFER,
                'catatan_timbang' => 'Plastik bersih bebas campuran.',
            ])
            ->assertRedirect(route('mitra.order-setor.show', $orderSetor->order_number));

        $orderSetor->refresh();
        $expectedTotal = (int) round(5.2 * $hargaPlastik);
        $this->assertSame(OrderSetor::STATUS_DITIMBANG, $orderSetor->status);
        $this->assertSame($expectedTotal, (int) $orderSetor->total_aktual);

        // 4. Pengepul memulai pembayaran transfer Midtrans Snap -> webhook settlement ST-*
        $this->actingAs($pengepul)
            ->postJson(route('mitra.order-setor.bayar', $orderSetor->order_number))
            ->assertOk()
            ->assertJsonPath('token', 'snap-setor-smoke-001');

        $setorPayment = $orderSetor->fresh()->pembayaran;
        $this->assertNotNull($setorPayment);
        $this->assertSame(Payment::STATUS_MENUNGGU, $setorPayment->status);
        $this->assertStringStartsWith('ST-', $setorPayment->midtrans_order_id);

        $grossSetor = number_format((float) $expectedTotal, 2, '.', '');
        $this->postJson('/api/midtrans/webhook', $this->webhookPayload($setorPayment->midtrans_order_id, 'settlement', $grossSetor))
            ->assertOk()
            ->assertJsonPath('status', Payment::STATUS_BERHASIL);

        $this->assertSame(Payment::STATUS_BERHASIL, $setorPayment->fresh()->status);

        // 5. Penyetor konfirmasi uang diterima -> order setor selesai
        $this->actingAs($penyetor)
            ->get(route('setor.show', $orderSetor->order_number))
            ->assertOk()
            ->assertSee('Uang Sudah Diterima');

        $this->actingAs($penyetor)
            ->post(route('setor.konfirmasi', $orderSetor->order_number))
            ->assertRedirect(route('setor.show', $orderSetor->order_number));

        $this->assertSame(OrderSetor::STATUS_SELESAI, $orderSetor->fresh()->status);

        // 6. Cek riwayat setoran selesai & beri rating pengepul
        $this->actingAs($penyetor)
            ->get(route('aktivitas', ['tab' => 'riwayat', 'f' => 'setor', 'status_setor' => 'selesai']))
            ->assertOk()
            ->assertSee($orderSetor->order_number);

        $this->actingAs($penyetor)
            ->post(route('setor.rating.store', $orderSetor->order_number), [
                'rating' => 5,
                'body'   => 'Penjemputan tepat waktu dan timbangan transparan.',
            ])
            ->assertRedirect();

        $this->assertTrue(
            MitraReview::where('order_setor_id', $orderSetor->id)
                ->where('mitra_id', $mitra->id)
                ->where('reviewer_id', $penyetor->id)
                ->exists()
        );
    }

    public function test_scheduler_orders_process_auto_dan_streak_reset_terdaftar_dan_berjalan(): void
    {
        $events = collect(app(Schedule::class)->events());

        $ordersEvent = $events->first(fn ($e) => str_contains((string) $e->command, 'orders:process-auto'));
        $streakEvent = $events->first(fn ($e) => str_contains((string) $e->command, 'streak:reset'));

        $this->assertNotNull($ordersEvent, 'Scheduler orders:process-auto wajib terdaftar.');
        $this->assertTrue($ordersEvent->withoutOverlapping);

        $this->assertNotNull($streakEvent, 'Scheduler streak:reset wajib terdaftar.');
        $this->assertTrue($streakEvent->withoutOverlapping);
        $this->assertSame('Asia/Jakarta', $streakEvent->timezone);

        // Jalankan kedua command terjadwal secara nyata
        $this->artisan('orders:process-auto')
            ->expectsOutputToContain('Selesai!')
            ->assertSuccessful();

        $this->artisan('streak:reset')
            ->expectsOutputToContain('Streak harian diselaraskan.')
            ->assertSuccessful();
    }

    public function test_webhook_midtrans_aman_terhadap_signature_palsu_dan_idempoten(): void
    {
        $pembeli = User::where('email', 'pembeli@reloop.test')->firstOrFail();
        $penjual = User::where('email', 'penjual@reloop.test')->firstOrFail();
        $listing = Listing::where('user_id', $penjual->id)->where('status', Listing::AKTIF)->firstOrFail();

        $orderNumber = $this->actingAs($pembeli)
            ->postJson(route('order.store', $listing), ['delivery_method' => Order::DELIVERY_COD])
            ->assertStatus(201)
            ->json('order.order_number');

        $order = Order::where('order_number', $orderNumber)->firstOrFail();
        $gross = number_format((float) $order->agreed_price, 2, '.', '');

        // Payload tidak lengkap -> 400
        $this->postJson('/api/midtrans/webhook', ['order_id' => $orderNumber])->assertStatus(400);

        // Signature palsu -> 403
        $this->postJson('/api/midtrans/webhook', $this->webhookPayload($orderNumber, 'settlement', $gross, [
            'signature_key' => 'signature-tidak-valid',
        ]))->assertForbidden();

        $this->assertSame(Order::STATUS_MENUNGGU_BAYAR, $order->fresh()->status);

        // Settlement valid -> 200 dibayar
        $this->postJson('/api/midtrans/webhook', $this->webhookPayload($orderNumber, 'settlement', $gross))
            ->assertOk()
            ->assertJsonPath('status', Order::STATUS_DIBAYAR);

        // Pengiriman ulang / duplikat + expire susulan -> tetap dibayar (idempoten)
        $this->postJson('/api/midtrans/webhook', $this->webhookPayload($orderNumber, 'settlement', $gross))
            ->assertOk();
        $this->postJson('/api/midtrans/webhook', $this->webhookPayload($orderNumber, 'expire', $gross))
            ->assertOk();

        $this->assertSame(Order::STATUS_DIBAYAR, $order->fresh()->status);
    }

    public function test_foto_demo_tersedia_dan_penyimpanan_foto_permanen_production_berjalan(): void
    {
        // 1. Seluruh foto demo yang terpasang di listing seeder benar-benar ada di public/
        $demoPhotos = ListingPhoto::where('path', 'like', 'assets/demo/barang/%')->get();
        $this->assertNotEmpty($demoPhotos, 'Listing demo wajib memiliki foto bawaan.');

        foreach ($demoPhotos as $photo) {
            $fullPath = public_path($photo->path);
            $this->assertFileExists($fullPath, "Foto demo tidak ditemukan: {$photo->path}");
            $this->assertGreaterThan(0, filesize($fullPath), "Foto demo kosong: {$photo->path}");
        }

        // 2. Mode production dengan storage permanen (S3 / Cloudflare R2)
        Storage::fake('s3', ['url' => 'https://media.reloop.laravel.cloud']);
        config(['filesystems.media_disk' => 's3']);

        $this->assertSame('s3', ListingPhotos::disk());

        $sampleListingPath = 'listings/999/smoke-photo.jpg';
        $sampleAvatarPath = 'avatars/999/smoke-avatar.jpg';

        Storage::disk(ListingPhotos::disk())->put($sampleListingPath, 'fake-jpeg-bytes');
        Storage::disk(ListingPhotos::disk())->put($sampleAvatarPath, 'fake-avatar-bytes');

        Storage::disk('s3')->assertExists($sampleListingPath);
        Storage::disk('s3')->assertExists($sampleAvatarPath);

        $uploadedListingPhoto = new ListingPhoto(['path' => $sampleListingPath]);
        $this->assertSame('https://media.reloop.laravel.cloud/' . $sampleListingPath, $uploadedListingPhoto->url);

        $pembeli = User::where('email', 'pembeli@reloop.test')->with('profile')->firstOrFail();
        $pembeli->profile->avatar = $sampleAvatarPath;
        $this->assertSame('https://media.reloop.laravel.cloud/' . $sampleAvatarPath, $pembeli->avatarUrl());

        // 3. Halaman detail barang demo & panel admin demo bisa dibuka dengan akun demo
        $admin = User::where('email', 'admin@reloop.test')->firstOrFail();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.mitra.index'))->assertOk();
    }
}
