<?php

namespace Tests\Feature;

use App\Livewire\ChatRoom;
use App\Livewire\ProsesOrderSetor;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\MitraHarga;
use App\Models\MitraPengepul;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderSetor;
use App\Models\Payment;
use App\Models\Profile;
use App\Models\Report;
use App\Models\User;
use App\Models\WilayahKecamatan;
use App\Notifications\AppNotification;
use App\Services\NotificationService;
use App\Services\OrderSetorNotificationService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 11.2 · Testing Notifikasi Dalam Aplikasi.
 *
 * Kriteria penerimaan:
 * - Notifikasi untuk tawaran, pesanan, pembayaran, order setor, hasil verifikasi mitra, dan hasil laporan
 * - Jumlah notifikasi belum dibaca tampil di ikon lonceng
 * - Notifikasi bisa ditandai dibaca dan membuka objek terkait
 * - Notifikasi pengguna lain tidak terlihat
 */
class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $pembeli;
    private User $penjual;
    private User $pengepul;
    private User $admin;
    private MitraPengepul $mitra;
    private Listing $listing;
    private Category $kategoriPlastik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([WilayahSeeder::class, CategorySeeder::class]);

        config(['services.midtrans.server_key' => 'test-server-key']);

        $kecamatan = WilayahKecamatan::with('kelurahan')->firstOrFail();
        $kelurahan = $kecamatan->kelurahan->firstOrFail();

        $this->admin = tap(User::factory()->create(['name' => 'Admin ReLoop']), function (User $u) {
            $u->forceFill(['role' => User::ADMIN])->save();
        });
        $this->admin->profile()->create(['kelurahan_id' => $kelurahan->id]);

        $this->pembeli = User::factory()->create(['name' => 'Siti Pembeli']);
        Profile::create(['user_id' => $this->pembeli->id, 'kelurahan_id' => $kelurahan->id]);

        $this->penjual = User::factory()->create(['name' => 'Budi Penjual']);
        Profile::create(['user_id' => $this->penjual->id, 'kelurahan_id' => $kelurahan->id]);

        $this->pengepul = tap(User::factory()->create(['name' => 'Dedi Pengepul']), function (User $u) {
            $u->forceFill(['role' => User::PENGEPUL])->save();
        });
        Profile::create(['user_id' => $this->pengepul->id, 'kelurahan_id' => $kelurahan->id]);

        $this->mitra = $this->pengepul->mitra()->create([
            'nama_usaha'     => 'Lapak Hijau Lestari',
            'telepon'        => '081234567890',
            'alamat'         => 'Jl. Margonda No. 12',
            'kelurahan_id'   => $kelurahan->id,
            'layanan_jemput' => true,
            'layanan_antar'  => true,
        ]);
        $this->mitra->forceFill(['status' => MitraPengepul::TERVERIFIKASI])->save();
        $this->mitra->area()->attach($kecamatan->id);

        $this->kategoriPlastik = Category::where('slug', 'plastik')->firstOrFail();
        MitraHarga::create([
            'mitra_id'     => $this->mitra->id,
            'category_id'  => $this->kategoriPlastik->id,
            'harga_per_kg' => 3500,
        ]);

        $kategoriBekas = Category::where('type', Category::TYPE_BEKAS)->firstOrFail();
        $this->listing = Listing::create([
            'user_id'       => $this->penjual->id,
            'category_id'   => $kategoriBekas->id,
            'title'         => 'Kursi Kayu Jati',
            'description'   => 'Masih kokoh dan terawat',
            'price'         => 350000,
            'condition'     => 'baik',
            'status'        => Listing::AKTIF,
            'is_negotiable' => true,
            'published_at'  => now(),
        ]);
    }

    public function test_guest_tidak_bisa_mengakses_rute_notifikasi(): void
    {
        $this->get(route('notifikasi.index'))->assertRedirect(route('login'));
        $this->get(route('notifikasi.unread_count'))->assertRedirect(route('login'));
        $this->post(route('notifikasi.baca_semua'))->assertRedirect(route('login'));
    }

    public function test_notifikasi_tawaran_masuk_dan_direspons(): void
    {
        $conversation = Conversation::create([
            'listing_id' => $this->listing->id,
            'buyer_id'   => $this->pembeli->id,
            'seller_id'  => $this->penjual->id,
        ]);

        // Pembeli mengajukan tawaran -> penjual menerima notifikasi
        $this->actingAs($this->pembeli)
            ->post(route('tawar.store', $conversation), ['amount' => 300000])
            ->assertRedirect(route('pesan.show', $conversation));

        $sellerNotif = $this->penjual->notifications()->latest()->first();
        $this->assertNotNull($sellerNotif);
        $this->assertSame(AppNotification::CATEGORY_TAWARAN, $sellerNotif->data['category']);
        $this->assertSame('tawaran_baru', $sellerNotif->data['event']);
        $this->assertSame(route('pesan.show', $conversation, false), $sellerNotif->data['url']);

        // Penjual menerima tawaran -> pembeli menerima notifikasi
        $offer = Offer::firstOrFail();
        $this->actingAs($this->penjual)
            ->post(route('tawar.respons', [$conversation, $offer]), ['action' => Offer::DITERIMA])
            ->assertRedirect(route('pesan.show', $conversation));

        $buyerNotif = $this->pembeli->notifications()->latest()->first();
        $this->assertNotNull($buyerNotif);
        $this->assertSame(AppNotification::CATEGORY_TAWARAN, $buyerNotif->data['category']);
        $this->assertSame('tawaran_diterima', $buyerNotif->data['event']);
        $this->assertSame(route('pesan.show', $conversation, false), $buyerNotif->data['url']);
    }

    public function test_notifikasi_tawaran_melalui_livewire_chat_room(): void
    {
        $conversation = Conversation::create([
            'listing_id' => $this->listing->id,
            'buyer_id'   => $this->pembeli->id,
            'seller_id'  => $this->penjual->id,
        ]);

        Livewire::actingAs($this->pembeli)
            ->test(ChatRoom::class, ['conversation' => $conversation])
            ->set('offerAmount', '310000')
            ->call('submitOffer');

        $this->assertSame(1, $this->penjual->unreadNotifications()->count());

        $offer = $conversation->offers()->firstOrFail();
        Livewire::actingAs($this->penjual)
            ->test(ChatRoom::class, ['conversation' => $conversation])
            ->call('rejectOffer', $offer->id);

        $buyerNotif = $this->pembeli->notifications()->latest()->first();
        $this->assertNotNull($buyerNotif);
        $this->assertSame('tawaran_ditolak', $buyerNotif->data['event']);
    }

    public function test_notifikasi_pesanan_dan_pembayaran_lengkap(): void
    {
        // 1. Pembeli buat pesanan -> penjual dapat notifikasi pesanan baru
        $this->actingAs($this->pembeli)
            ->post(route('order.store', $this->listing), [
                'delivery_method' => Order::DELIVERY_COD,
            ])
            ->assertRedirect();

        $order = Order::firstOrFail();
        $sellerNotif = $this->penjual->notifications()->latest()->first();
        $this->assertNotNull($sellerNotif);
        $this->assertSame(AppNotification::CATEGORY_PESANAN, $sellerNotif->data['category']);
        $this->assertSame('pesanan_dibuat', $sellerNotif->data['event']);
        $this->assertSame(route('order.show', $order->order_number, false), $sellerNotif->data['url']);

        // 2. Webhook pembayaran Midtrans settlement -> pembeli & penjual dapat notifikasi pembayaran
        $statusCode = '200';
        $grossAmount = number_format((float) $order->agreed_price, 2, '.', '');
        $signature = hash('sha512', $order->order_number.$statusCode.$grossAmount.'test-server-key');

        $payload = [
            'order_id'           => $order->order_number,
            'status_code'        => $statusCode,
            'gross_amount'       => $grossAmount,
            'signature_key'      => $signature,
            'transaction_status' => 'settlement',
            'payment_type'       => 'qris',
            'transaction_id'     => 'tx-12345',
        ];

        $this->postJson(route('midtrans.webhook'), $payload)->assertOk();
        // Idempoten: panggilan kedua tidak mengirim notifikasi ganda
        $this->postJson(route('midtrans.webhook'), $payload)->assertOk();

        $this->assertSame(1, $this->pembeli->notifications()->where('data->category', AppNotification::CATEGORY_PEMBAYARAN)->count());
        $this->assertSame(1, $this->penjual->notifications()->where('data->category', AppNotification::CATEGORY_PEMBAYARAN)->count());

        // 3. Penjual tandai barang diserahkan -> pembeli dapat notifikasi pesanan
        $this->actingAs($this->penjual)
            ->post(route('order.diserahkan', $order->order_number))
            ->assertRedirect();

        $this->assertTrue(
            $this->pembeli->notifications()->where('data->event', 'pesanan_diserahkan')->exists()
        );

        // 4. Pembeli konfirmasi penerimaan -> penjual dapat notifikasi pesanan selesai
        $this->actingAs($this->pembeli)
            ->post(route('order.terima', $order->order_number))
            ->assertRedirect();

        $this->assertTrue(
            $this->penjual->notifications()->get()->contains(fn ($n) => ($n->data['event'] ?? null) === 'pesanan_selesai')
        );
    }

    public function test_notifikasi_pembatalan_pesanan(): void
    {
        $order = Order::create([
            'order_number'    => Order::generateOrderNumber(),
            'listing_id'      => $this->listing->id,
            'buyer_id'        => $this->pembeli->id,
            'seller_id'       => $this->penjual->id,
            'agreed_price'    => 350000,
            'delivery_method' => Order::DELIVERY_COD,
            'status'          => Order::STATUS_MENUNGGU_BAYAR,
        ]);
        Payment::create([
            'order_id'     => $order->id,
            'amount'       => 350000,
            'platform_fee' => 10500,
            'status'       => Payment::STATUS_MENUNGGU,
        ]);

        $this->actingAs($this->pembeli)
            ->post(route('order.batal', $order->order_number), ['reason' => 'Berubah pikiran'])
            ->assertRedirect();

        $notif = $this->penjual->notifications()->latest()->first();
        $this->assertNotNull($notif);
        $this->assertSame(AppNotification::CATEGORY_PESANAN, $notif->data['category']);
        $this->assertSame('pesanan_dibatalkan', $notif->data['event']);
        $this->assertStringContainsString('Berubah pikiran', $notif->data['body']);
    }

    public function test_notifikasi_hasil_verifikasi_mitra(): void
    {
        $this->mitra->forceFill(['status' => MitraPengepul::MENUNGGU])->save();

        // Admin menolak dengan catatan
        $this->actingAs($this->admin)
            ->post(route('admin.mitra.verifikasi', $this->mitra), [
                'status'  => MitraPengepul::DITOLAK,
                'catatan' => 'Alamat lapak kurang lengkap.',
            ])
            ->assertRedirect();

        $tolakNotif = $this->pengepul->notifications()->latest()->first();
        $this->assertNotNull($tolakNotif);
        $this->assertSame(AppNotification::CATEGORY_VERIFIKASI_MITRA, $tolakNotif->data['category']);
        $this->assertSame('mitra_ditolak', $tolakNotif->data['event']);
        $this->assertStringContainsString('Alamat lapak kurang lengkap.', $tolakNotif->data['body']);
        $this->assertSame(route('mitra.pengaturan', [], false), $tolakNotif->data['url']);

        // Admin menyetujui verifikasi
        $this->actingAs($this->admin)
            ->post(route('admin.mitra.verifikasi', $this->mitra), [
                'status' => MitraPengepul::TERVERIFIKASI,
            ])
            ->assertRedirect();

        $events = $this->pengepul->notifications()->get()->pluck('data.event')->all();
        $this->assertContains('mitra_terverifikasi', $events);
    }

    public function test_notifikasi_order_setor_sisi_customer_dan_pengepul(): void
    {
        // 1. Customer buat order setor -> pengepul dapat notifikasi
        $this->actingAs($this->pembeli)
            ->post(route('setor.store', $this->mitra), [
                'category_id'     => $this->kategoriPlastik->id,
                'perkiraan_berat' => 5,
                'metode'          => OrderSetor::METODE_JEMPUT,
                'patokan'         => 'Depan warung hijau',
            ])
            ->assertRedirect();

        $orderSetor = OrderSetor::firstOrFail();
        $mitraNotif = $this->pengepul->notifications()->latest()->first();
        $this->assertNotNull($mitraNotif);
        $this->assertSame(AppNotification::CATEGORY_ORDER_SETOR, $mitraNotif->data['category']);
        $this->assertSame('order_setor_baru', $mitraNotif->data['event']);
        $this->assertSame(route('mitra.order-setor.show', $orderSetor->order_number, false), $mitraNotif->data['url']);

        // 2. Pengepul menerima, atur jadwal, timbang, bayar lewat Livewire ProsesOrderSetor; penyetor konfirmasi (9.3)
        Livewire::actingAs($this->pengepul)
            ->test(ProsesOrderSetor::class, ['order' => $orderSetor])
            ->call('terimaOrder')
            ->set('tanggal', now()->toDateString())
            ->set('jamMulai', '14:00')
            ->set('jamSelesai', '16:00')
            ->call('simpanJadwal')
            ->set('beratAktual', '6.5')
            ->set('metodeBayar', OrderSetor::METODE_BAYAR_TUNAI)
            ->call('simpanTimbang')
            ->call('bayarSetoran');
        $this->actingAs($this->pembeli)->post(route('setor.konfirmasi', $orderSetor->order_number))->assertRedirect();

        $customerNotifs = $this->pembeli->notifications()->get();
        $events = $customerNotifs->pluck('data.event')->all();
        $this->assertContains('order_setor_diterima', $events);
        $this->assertContains('order_setor_jadwal', $events);
        $this->assertContains('order_setor_ditimbang', $events);
        $this->assertContains('order_setor_selesai', $events);
        $this->assertSame(route('setor.show', $orderSetor->order_number, false), $customerNotifs->first()->data['url']);
    }

    public function test_notifikasi_order_setor_ditolak_dan_dibatalkan(): void
    {
        $orderSetor = OrderSetor::create([
            'order_number'    => OrderSetor::generateOrderNumber(),
            'user_id'         => $this->pembeli->id,
            'mitra_id'        => $this->mitra->id,
            'category_id'     => $this->kategoriPlastik->id,
            'perkiraan_berat' => 4,
            'harga_per_kg'    => 3500,
            'total_estimasi'  => 14000,
            'metode'          => OrderSetor::METODE_ANTAR,
            'status'          => OrderSetor::STATUS_MENUNGGU,
        ]);

        // Pengepul menolak via controller HTTP
        $this->actingAs($this->pengepul)
            ->post(route('mitra.order-setor.tolak', $orderSetor->order_number), [
                'alasan' => 'Gudang sedang penuh hari ini',
            ])
            ->assertRedirect();

        $notif = $this->pembeli->notifications()->latest()->first();
        $this->assertNotNull($notif);
        $this->assertSame('order_setor_ditolak', $notif->data['event']);
        $this->assertStringContainsString('Gudang sedang penuh hari ini', $notif->data['body']);
    }

    public function test_notifikasi_hasil_laporan_dan_sengketa(): void
    {
        // 1. Laporan barang -> dinonaktifkan admin
        $reportListing = Report::create([
            'reporter_id'     => $this->pembeli->id,
            'reportable_type' => Report::TYPE_LISTING,
            'reportable_id'   => $this->listing->id,
            'reason'          => 'penipuan',
            'description'     => 'Foto tidak sesuai',
            'status'          => Report::STATUS_PENDING,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.moderasi.deactive_listing', $reportListing), [
                'notes' => 'Terbukti melanggar ketentuan',
            ])
            ->assertRedirect();

        $pelaporNotif = $this->pembeli->notifications()->latest()->first();
        $this->assertNotNull($pelaporNotif);
        $this->assertSame(AppNotification::CATEGORY_LAPORAN, $pelaporNotif->data['category']);
        $this->assertSame(route('laporan.index', [], false), $pelaporNotif->data['url']);
        $this->assertStringContainsString('Terbukti melanggar ketentuan', $pelaporNotif->data['body']);

        // Pemilik barang juga mendapat notifikasi
        $penjualNotif = $this->penjual->notifications()->latest()->first();
        $this->assertNotNull($penjualNotif);
        $this->assertSame('barang_dinonaktifkan', $penjualNotif->data['event']);

        // 2. Sengketa pesanan -> refund ke pembeli
        $order = Order::create([
            'order_number'    => Order::generateOrderNumber(),
            'listing_id'      => $this->listing->id,
            'buyer_id'        => $this->pembeli->id,
            'seller_id'       => $this->penjual->id,
            'agreed_price'    => 350000,
            'delivery_method' => Order::DELIVERY_COD,
            'status'          => Order::STATUS_DISERAHKAN,
        ]);

        $reportDispute = Report::create([
            'reporter_id'     => $this->pembeli->id,
            'reportable_type' => Report::TYPE_ORDER,
            'reportable_id'   => $order->id,
            'reason'          => 'barang_rusak',
            'description'     => 'Barang rusak berat',
            'status'          => Report::STATUS_PENDING,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.moderasi.resolve_dispute', $reportDispute), [
                'decision' => Report::ACTION_REFUND_BUYER,
                'notes'    => 'Bukti kerusakan valid',
            ])
            ->assertRedirect();

        // Baik pembeli maupun penjual mendapat notifikasi sengketa (tanpa duplikasi untuk pelapor = pembeli)
        $this->assertSame(1, $this->pembeli->notifications()->where('data->event', 'sengketa_diputuskan')->count());
        $this->assertSame(1, $this->penjual->notifications()->where('data->event', 'sengketa_diputuskan')->count());
    }

    public function test_hook_service_untuk_story_9_3_dan_9_4(): void
    {
        $orderSetor = OrderSetor::create([
            'order_number'    => OrderSetor::generateOrderNumber(),
            'user_id'         => $this->pembeli->id,
            'mitra_id'        => $this->mitra->id,
            'category_id'     => $this->kategoriPlastik->id,
            'perkiraan_berat' => 5,
            'harga_per_kg'    => 3500,
            'total_estimasi'  => 17500,
            'berat_aktual'    => 5,
            'total_aktual'    => 17500,
            'metode'          => OrderSetor::METODE_ANTAR,
            'metode_bayar'    => OrderSetor::METODE_BAYAR_TRANSFER,
            'status'          => OrderSetor::STATUS_SELESAI,
        ]);

        $service = app(OrderSetorNotificationService::class);
        $service->pembayaranSetoranTercatat($orderSetor);
        $service->ratingSetoranDiterima($orderSetor, 5);

        $this->assertSame('pembayaran_setoran', $this->pembeli->notifications()->first()->data['event']);
        $this->assertSame('rating_setoran', $this->pengepul->notifications()->first()->data['event']);
    }

    public function test_jumlah_belum_dibaca_tampil_di_ikon_lonceng_dan_berkurang_saat_dibaca(): void
    {
        $service = app(NotificationService::class);

        // Awalnya 0 belum dibaca -> badge lonceng tidak tampil
        $this->actingAs($this->pembeli)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('data-testid="notification-bell"', false)
            ->assertDontSee('data-testid="notification-badge"', false);

        // Kirim 2 notifikasi ke pembeli
        $service->send($this->pembeli, AppNotification::CATEGORY_TAWARAN, 'tawaran_diterima', 'Tawaran diterima', 'Siap checkout.', '/pesan/1');
        $service->send($this->pembeli, AppNotification::CATEGORY_PESANAN, 'pesanan_diserahkan', 'Barang diserahkan', 'Segera konfirmasi.', '/aktivitas');

        // Lonceng di beranda menampilkan badge angka 2
        $this->actingAs($this->pembeli)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('data-testid="notification-badge"', false)
            ->assertSee('Notifikasi (2 belum dibaca)');

        // Endpoint JSON unread count mengembalikan 2
        $this->actingAs($this->pembeli)
            ->getJson(route('notifikasi.unread_count'))
            ->assertOk()
            ->assertJson(['unread_count' => 2]);

        // Buka notifikasi pertama -> otomatis ditandai dibaca & redirect ke objek terkait
        $firstNotif = $this->pembeli->notifications()->firstOrFail();
        $expectedUrl = $firstNotif->data['url'];

        $this->actingAs($this->pembeli)
            ->get(route('notifikasi.open', $firstNotif->id))
            ->assertRedirect($expectedUrl);

        $this->assertNotNull($firstNotif->fresh()->read_at);
        $this->assertSame(1, $this->pembeli->unreadNotifications()->count());

        // Tandai semua dibaca -> badge hilang
        $this->actingAs($this->pembeli)
            ->post(route('notifikasi.baca_semua'))
            ->assertRedirect();

        $this->assertSame(0, $this->pembeli->unreadNotifications()->count());

        $this->actingAs($this->pembeli)
            ->get(route('beranda'))
            ->assertOk()
            ->assertDontSee('data-testid="notification-badge"', false);
    }

    public function test_filter_kategori_dan_belum_dibaca_di_halaman_notifikasi(): void
    {
        $service = app(NotificationService::class);
        $service->send($this->pembeli, AppNotification::CATEGORY_TAWARAN, 'tawaran_diterima', 'Judul Tawaran Khusus', 'Isi tawaran', '/pesan/1');
        $service->send($this->pembeli, AppNotification::CATEGORY_LAPORAN, 'laporan_ditindak', 'Judul Laporan Khusus', 'Isi laporan', '/laporan');

        // Tandai notifikasi tawaran sebagai dibaca
        $tawaranNotif = $this->pembeli->notifications()->where('data->category', AppNotification::CATEGORY_TAWARAN)->firstOrFail();
        $tawaranNotif->markAsRead();

        // Filter belum dibaca hanya menampilkan laporan
        $this->actingAs($this->pembeli)
            ->get(route('notifikasi.index', ['filter' => 'belum_dibaca']))
            ->assertOk()
            ->assertSee('Judul Laporan Khusus')
            ->assertDontSee('Judul Tawaran Khusus');

        // Filter kategori tawaran hanya menampilkan tawaran
        $this->actingAs($this->pembeli)
            ->get(route('notifikasi.index', ['kategori' => AppNotification::CATEGORY_TAWARAN]))
            ->assertOk()
            ->assertSee('Judul Tawaran Khusus')
            ->assertDontSee('Judul Laporan Khusus');
    }

    public function test_notifikasi_pengguna_lain_tidak_terlihat_dan_tidak_bisa_diakses(): void
    {
        $service = app(NotificationService::class);
        $service->send($this->pembeli, AppNotification::CATEGORY_PESANAN, 'pesanan_diserahkan', 'Rahasia Pembeli', 'Detail pesanan pembeli', '/aktivitas');
        $service->send($this->penjual, AppNotification::CATEGORY_TAWARAN, 'tawaran_baru', 'Rahasia Penjual', 'Detail tawaran penjual', '/aktivitas');

        $notifPenjual = $this->penjual->notifications()->firstOrFail();

        // Pembeli hanya melihat notifikasi miliknya sendiri, bukan milik penjual
        $this->actingAs($this->pembeli)
            ->get(route('notifikasi.index'))
            ->assertOk()
            ->assertSee('Rahasia Pembeli')
            ->assertDontSee('Rahasia Penjual');

        // Jumlah belum dibaca pembeli hanya menghitung miliknya (1), bukan milik penjual
        $this->actingAs($this->pembeli)
            ->getJson(route('notifikasi.unread_count'))
            ->assertOk()
            ->assertJson(['unread_count' => 1]);

        // Pembeli mencoba membuka notifikasi milik penjual -> 403 Forbidden & tetap unread
        $this->actingAs($this->pembeli)
            ->get(route('notifikasi.open', $notifPenjual->id))
            ->assertForbidden();

        // Pembeli mencoba menandai dibaca notifikasi milik penjual -> 403 Forbidden
        $this->actingAs($this->pembeli)
            ->post(route('notifikasi.baca', $notifPenjual->id))
            ->assertForbidden();

        // Pembeli menandai semua dibaca -> notifikasi penjual tetap belum dibaca
        $this->actingAs($this->pembeli)
            ->post(route('notifikasi.baca_semua'))
            ->assertRedirect();

        $this->assertNull($notifPenjual->fresh()->read_at);
        $this->assertSame(1, $this->penjual->unreadNotifications()->count());
    }
}
