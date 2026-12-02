<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Order;
use App\Models\User;
use App\Services\StreakService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StreakTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function listing(User $user, string $status = Listing::AKTIF): Listing
    {
        $category = Category::firstOrCreate(['slug' => 'streak-test'], ['name' => 'Bekas', 'type' => Category::TYPE_BEKAS]);
        return Listing::create(['user_id' => $user->id, 'category_id' => $category->id,
            'title' => 'Kursi bekas', 'price' => 10000, 'condition' => 'baik', 'status' => $status,
            'published_at' => $status === Listing::DRAFT ? null : now()]);
    }

    public function test_aktivitas_harian_unik_dan_hari_berturut_turut(): void
    {
        $user = User::factory()->create();
        $this->listing($user);
        $this->listing($user);
        $this->assertSame(1, $user->profile()->first()->streak_count);
        $this->assertDatabaseCount('streak_activities', 1);
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00', 'Asia/Jakarta'));
        $this->listing($user);
        $this->assertSame(2, $user->profile()->first()->streak_count);
        $this->assertDatabaseCount('streak_activities', 2);
    }

    public function test_draft_tidak_dihitung_hingga_terbit_dan_edit_tidak_menambah(): void
    {
        $user = User::factory()->create();
        $listing = $this->listing($user, Listing::DRAFT);
        $this->assertDatabaseCount('streak_activities', 0);
        $listing->update(['status' => Listing::AKTIF, 'published_at' => now()]);
        $listing->update(['title' => 'Kursi baru']);
        $this->assertSame(1, $user->profile()->first()->streak_count);
        $this->assertDatabaseCount('streak_activities', 1);
    }

    public function test_pesanan_selesai_menghitung_pembeli_dan_penjual_sekali(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $listing = $this->listing($seller);
        $order = Order::create(['order_number' => 'RL-TEST-1', 'listing_id' => $listing->id, 'buyer_id' => $buyer->id,
            'seller_id' => $seller->id, 'agreed_price' => 10000, 'delivery_method' => Order::DELIVERY_COD, 'status' => Order::STATUS_DISERAHKAN]);
        $order->update(['status' => Order::STATUS_SELESAI]);
        $this->assertSame(1, $seller->profile()->first()->streak_count);
        $this->assertSame(1, $buyer->profile()->first()->streak_count);
        $this->assertDatabaseCount('streak_activities', 2);
        $this->assertDatabaseHas('streak_activities', ['user_id' => $buyer->id, 'activity_type' => 'order']);
    }

    public function test_hari_terlewat_reset_dan_aktivitas_selanjutnya_memulai_lagi(): void
    {
        $user = User::factory()->create();
        $this->listing($user);
        Carbon::setTestNow(Carbon::parse('2026-12-03 00:00', 'Asia/Jakarta'));
        $this->assertSame(0, app(StreakService::class)->current($user->profile()->first()));
        $this->artisan('streak:reset-expired')->assertSuccessful();
        $this->assertSame(0, $user->profile()->first()->streak_count);
        $this->listing($user);
        $this->assertSame(1, $user->profile()->first()->streak_count);
    }

    public function test_streak_yang_sudah_aktif_hari_ini_tidak_berkurang_jika_catatan_harian_belum_ada(): void
    {
        $user = User::factory()->create();
        $user->profile()->create(['streak_count' => 5, 'streak_last_at' => '2026-12-01']);
        $this->listing($user);
        $this->assertSame(5, $user->profile()->first()->streak_count);
        $this->assertDatabaseHas('streak_activities', ['user_id' => $user->id, 'activity_date' => '2026-12-01']);
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00', 'Asia/Jakarta'));
        $this->listing($user);
        $this->assertSame(6, $user->profile()->first()->streak_count);
    }

    public function test_migrasi_mereset_hitungan_lama_tanpa_mengubah_poin(): void
    {
        $user = User::factory()->create();
        $user->profile()->create(['streak_count' => 8, 'streak_last_at' => '2026-12-01', 'total_points' => 100]);
        $migration = require database_path('migrations/2026_12_01_000001_create_streak_tables.php');
        $migration->down();
        $migration->up();
        $profile = $user->profile()->first();
        $this->assertSame(0, $profile->streak_count);
        $this->assertNull($profile->streak_last_at);
        $this->assertSame(100, $profile->total_points);
    }

    public function test_batas_hari_menggunakan_wib(): void
    {
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::parse('2026-12-01 16:59:00', 'UTC'));
        $this->listing($user);
        Carbon::setTestNow(Carbon::parse('2026-12-01 17:01:00', 'UTC'));
        $this->listing($user);
        $this->assertSame(2, $user->profile()->first()->streak_count);
        $this->assertDatabaseHas('streak_activities', ['user_id' => $user->id, 'activity_date' => '2026-12-02']);
    }

    public function test_admin_mengatur_aturan_dan_pengguna_lain_ditolak(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $admin->forceFill(['role' => User::ADMIN])->save();
        $this->actingAs($user)->get(route('admin.streak.edit'))->assertForbidden();
        $this->actingAs($user)->put(route('admin.streak.update'), [])->assertForbidden();
        $this->actingAs($admin)->get(route('admin.streak.edit'))->assertOk();
        $this->actingAs($admin)->put(route('admin.streak.update'), ['order_enabled' => '1'])->assertRedirect();
        $this->listing($user);
        $this->assertDatabaseCount('streak_activities', 0);
        $this->assertSame(1, DB::table('streak_rules')->where('id', 1)->value('order_enabled'));
    }

    public function test_halaman_streak_dilindungi_dan_menampilkan_data_pengguna(): void
    {
        $this->get(route('streak.show'))->assertRedirect(route('login'));
        $user = User::factory()->create();
        $this->listing($user);
        $this->actingAs($user)->get(route('streak.show'))->assertOk()->assertSee('Aktivitas hari ini sudah selesai')->assertSee('1');
        $this->assertDatabaseCount('streak_activities', 1);
    }

    public function test_admin_hanya_mengakses_aturan_streak_bukan_streak_pengguna(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => User::ADMIN])->save();
        $this->actingAs($admin)->get(route('aktivitas'))->assertOk()
            ->assertDontSee('Streak, badge, dan level')->assertDontSee('aria-label="Streak dan level"', false);
        $this->get(route('account'))->assertOk()->assertSee('Aturan streak')->assertDontSee('Streak harian');
        $this->get(route('beranda'))->assertOk()->assertDontSee('Lihat streak');
        $this->get(route('streak.show'))->assertForbidden();
        $this->get(route('admin.streak.edit'))->assertOk();

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('aktivitas'))->assertOk()->assertSee('Streak, badge, dan level');
        $this->get(route('streak.show'))->assertOk();
    }

    public function test_login_dan_chat_tidak_mencatat_streak(): void
    {
        $user = User::factory()->create(['password' => 'password']);
        $seller = User::factory()->create();
        $listing = $this->listing($seller, Listing::DRAFT);
        $conversation = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $user->id, 'seller_id' => $seller->id]);
        $this->post(route('login.store'), ['identifier' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->post(route('pesan.kirim', $conversation), ['body' => 'Halo'])->assertRedirect();
        $this->assertDatabaseHas('messages', ['body' => 'Halo']);
        $this->assertDatabaseCount('streak_activities', 0);
    }

    public function test_konfirmasi_pesanan_dan_penyelesaian_otomatis_mencatat_streak(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $listing = $this->listing($seller, Listing::DRAFT);
        $order = Order::create(['order_number' => 'RL-MANUAL', 'listing_id' => $listing->id, 'buyer_id' => $buyer->id,
            'seller_id' => $seller->id, 'agreed_price' => 10000, 'delivery_method' => Order::DELIVERY_COD, 'status' => Order::STATUS_DISERAHKAN]);
        $this->actingAs($buyer)->post(route('order.terima', $order->order_number))->assertRedirect();
        $this->assertDatabaseHas('streak_activities', ['user_id' => $seller->id, 'activity_type' => 'order']);
        $this->assertDatabaseHas('streak_activities', ['user_id' => $buyer->id, 'activity_type' => 'order']);

        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00', 'Asia/Jakarta'));
        $second = Order::create(['order_number' => 'RL-AUTO', 'listing_id' => $listing->id, 'buyer_id' => $buyer->id,
            'seller_id' => $seller->id, 'agreed_price' => 10000, 'delivery_method' => Order::DELIVERY_COD,
            'status' => Order::STATUS_DISERAHKAN, 'auto_complete_at' => now()->subMinute()]);
        $this->artisan('orders:process-auto')->assertSuccessful();
        $this->assertSame(Order::STATUS_SELESAI, $second->fresh()->status);
        $this->assertSame(2, $buyer->profile()->first()->streak_count);
        $this->assertSame(2, $seller->profile()->first()->streak_count);
    }

    public function test_aktivitas_streak_mengikuti_transaksi_yang_dibatalkan(): void
    {
        $user = User::factory()->create();
        DB::beginTransaction();
        $this->listing($user);
        DB::rollBack();
        $this->assertDatabaseCount('streak_activities', 0);
        $this->assertNull($user->profile()->first());
    }
}
