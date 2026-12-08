<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\Category;
use App\Models\MitraPengepul;
use App\Models\OrderSetor;
use App\Models\User;
use App\Services\DailyStreak;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 10.3.4 · Testing badge dan level (PPLTIMB-183). */
class BadgeTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return tap(User::factory()->create(), fn (User $u) => $u->forceFill(['role' => User::ADMIN])->save());
    }

    private function setoran(User $user, string $status = OrderSetor::STATUS_DITIMBANG): OrderSetor
    {
        $this->seed(CategorySeeder::class);
        $pengepul = tap(User::factory()->create(), fn (User $u) => $u->forceFill(['role' => User::PENGEPUL])->save());
        $mitra = MitraPengepul::create(['user_id' => $pengepul->id, 'nama_usaha' => 'Lapak Uji', 'telepon' => '081234567890', 'alamat' => 'Jl. Uji']);

        return OrderSetor::create([
            'order_number' => 'ST-UJI-'.$user->id, 'user_id' => $user->id, 'mitra_id' => $mitra->id,
            'category_id' => Category::where('slug', 'plastik')->value('id'),
            'perkiraan_berat' => 2, 'harga_per_kg' => 3000, 'total_estimasi' => 6000,
            'metode' => OrderSetor::METODE_ANTAR, 'status' => $status,
        ]);
    }

    private function dimiliki(User $user): array
    {
        return DB::table('user_badges')->join('badges', 'badges.id', '=', 'user_badges.badge_id')
            ->where('user_id', $user->id)->orderBy('badges.sort_order')->pluck('badges.name')->all();
    }

    public function test_setoran_selesai_membuka_badge_setoran_pertama_dan_tampil_di_streak(): void
    {
        $user = User::factory()->create();
        $order = $this->setoran($user);

        $order->update(['status' => OrderSetor::STATUS_SELESAI, 'completed_at' => now()]);

        $this->assertSame(['Setoran Pertama'], $this->dimiliki($user));
        $this->assertDatabaseHas('streak_events', ['user_id' => $user->id, 'kind' => 'deposit_completed', 'source_id' => (string) $order->id]);
        $this->actingAs($user)->get(route('account'))->assertOk()->assertSee('Level 1')->assertSee('Badge');
        $this->get(route('streak'))->assertOk()->assertSee('Setoran Pertama')->assertSee('Didapat');
    }

    public function test_setoran_yang_selesai_sebelum_ada_badge_tetap_terhitung(): void
    {
        $user = User::factory()->create();
        $this->setoran($user, OrderSetor::STATUS_SELESAI);

        $this->actingAs($user)->get(route('account'))->assertOk();

        $this->assertSame(['Setoran Pertama'], $this->dimiliki($user));
    }

    public function test_badge_tidak_diberikan_dua_kali(): void
    {
        $user = User::factory()->create();
        $service = app(DailyStreak::class);

        $service->record($user, 'deposit_completed', 1);
        $service->sync($user);
        $service->record($user, 'deposit_completed', 2);
        $this->actingAs($user)->get(route('account'));
        $this->get(route('streak'));

        $this->assertDatabaseCount('user_badges', 1);
    }

    public function test_badge_streak_7_terbuka_dan_tetap_ada_setelah_streak_putus(): void
    {
        $user = User::factory()->create();
        for ($hari = 1; $hari <= 7; $hari++) {
            app(DailyStreak::class)->record($user, 'listing_published', $hari);
            $this->travel(1)->days();
        }
        $this->travel(3)->days();

        $this->assertSame(['Streak 7'], $this->dimiliki($user));
        $this->assertSame(1, app(DailyStreak::class)->summary($user)['badgeCount']);
    }

    public function test_aktivitas_yang_tidak_dihitung_streak_tetap_dihitung_untuk_badge(): void
    {
        DB::table('streak_rules')->update(['deposit_completed' => false]);
        $user = User::factory()->create();

        app(DailyStreak::class)->record($user, 'deposit_completed', 1);

        $this->assertDatabaseCount('streak_days', 0);
        $this->assertSame(['Setoran Pertama'], $this->dimiliki($user));
    }

    public function test_admin_membuat_badge_baru_yang_langsung_diberikan(): void
    {
        $user = User::factory()->create();
        app(DailyStreak::class)->record($user, 'listing_published', 1);

        $this->actingAs($this->admin())->post(route('admin.badge.store'), [
            'name' => 'Penjual Baru', 'description' => 'Pasang barang pertama.', 'metric' => 'listing_published',
            'target' => 1, 'image' => 'terjual-10', 'is_active' => 1,
        ])->assertRedirect(route('admin.badge.index'));
        // Membuka halaman Akun sudah cukup untuk memberikan badge baru.
        $this->actingAs($user)->get(route('account'))->assertOk();

        $this->assertSame(['Penjual Baru'], $this->dimiliki($user));
    }

    public function test_ubah_kriteria_dan_nonaktifkan_tidak_mencabut_badge_yang_sudah_dimiliki(): void
    {
        $user = User::factory()->create();
        app(DailyStreak::class)->record($user, 'deposit_completed', 1);
        $badge = Badge::where('name', 'Setoran Pertama')->firstOrFail();

        $this->actingAs($this->admin())->put(route('admin.badge.update', $badge), [
            'name' => $badge->name, 'description' => $badge->description, 'metric' => $badge->metric,
            'target' => 50, 'image' => $badge->image, 'is_active' => 0,
        ])->assertRedirect(route('admin.badge.index'));
        $this->delete(route('admin.badge.destroy', $badge))->assertSessionHas('error');

        $this->assertModelExists($badge);
        $this->assertSame(1, app(DailyStreak::class)->summary($user)['badgeCount']);

        // Pengguna lain tidak lagi melihat atau mendapat badge nonaktif.
        $lain = User::factory()->create();
        app(DailyStreak::class)->record($lain, 'deposit_completed', 9);
        $this->assertSame([], $this->dimiliki($lain));
        $this->actingAs($lain)->get(route('streak'))->assertDontSee('Setoran Pertama');
    }

    public function test_hanya_admin_yang_bisa_mengatur_badge_dan_isian_divalidasi(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.badge.index'))->assertForbidden();
        $this->post(route('admin.badge.store'), [])->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.badge.index'))->assertOk()->assertSee('Streak 100');
        $this->get(route('admin.badge.create'))->assertOk();
        $this->get(route('admin.badge.edit', Badge::firstOrFail()))->assertOk();
        $this->post(route('admin.badge.store'), [
            'name' => 'Streak 7', 'description' => '', 'metric' => 'poin', 'target' => 0, 'image' => 'x', 'is_active' => 1,
        ])->assertSessionHasErrors(['name', 'description', 'metric', 'target', 'image']);
        $this->assertDatabaseCount('badges', 5);
    }
}
