<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\Category;
use App\Models\Listing;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

/** Bab 7 Tabel 36: time travel runs in the same PHP process as the HTTP tests. */
class BlackboxStreakTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new RuntimeException('BlackboxStreakTest hanya boleh memakai SQLite :memory:.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CategorySeeder::class);
        $this->travelTo(Carbon::parse('2026-12-14 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function publish(User $user): void
    {
        Listing::create(['user_id' => $user->id, 'category_id' => Category::bekas()->firstOrFail()->id,
            'title' => 'UJI Aktivitas Sah', 'price' => 10000, 'condition' => 'baik',
            'status' => Listing::AKTIF, 'published_at' => now()]);
    }

    private function evidence(string $id, User $user): void
    {
        $response = $this->withServerVariables([
            'HTTP_HOST' => '127.0.0.1:8187', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => 8187,
        ])->actingAs($user)->get('/streak')->assertOk();
        $directory = storage_path('app/blackbox-phpunit');
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        // The screenshot renderer uses this real HTTP-test response, with JavaScript disabled.
        file_put_contents($directory.'/'.$id.'.html', $response->getContent());
        file_put_contents(storage_path('logs/blackbox-phpunit.jsonl'), json_encode([
            'id' => $id, 'status' => 'Pass', 'method' => 'PHPUnit + travelTo', 'environment' => 'local SQLite :memory:',
            'streak' => $user->profile()->first()->streak_count, 'application_date' => now()->toDateString(),
            'executed_at' => (new \DateTimeImmutable)->format(DATE_ATOM),
            'evidence' => 'bukti-12.1/'.$id.'.png',
            'evidence_kind' => 'Screenshot rendered from the actual server response produced by the PHPUnit HTTP test, not a Dusk browser session.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL, FILE_APPEND);
    }

    // Tabel 36 baris 1 Streak Positif.
    public function test_dua_hari_berturut_turut_menambah_streak(): void
    {
        $user = User::factory()->create(['name' => 'UJI Streak']);
        $this->publish($user);
        $this->assertSame(1, $user->profile()->first()->streak_count);
        $this->travelTo(Carbon::parse('2026-12-15 10:00', 'Asia/Jakarta'));
        $this->publish($user);
        $this->assertSame(2, $user->profile()->first()->streak_count);
        $this->assertDatabaseCount('streak_days', 2);
        $this->evidence('T36-01-positif', $user);
    }

    // Tabel 36 baris 1 Streak Negatif.
    public function test_satu_hari_tanpa_aktivitas_mereset_streak(): void
    {
        $user = User::factory()->create(['name' => 'UJI Streak']);
        $this->publish($user);
        $this->travelTo(Carbon::parse('2026-12-16 10:00', 'Asia/Jakarta'));
        $this->artisan('streak:reset')->assertSuccessful();
        $this->assertSame(0, $user->profile()->first()->streak_count);
        $this->evidence('T36-01-negatif', $user);
    }

    // Tabel 36 tambahan (+): seven actual simulated consecutive days.
    public function test_tujuh_hari_berturut_turut(): void
    {
        $user = User::factory()->create(['name' => 'UJI Streak']);
        for ($day = 0; $day < 7; $day++) {
            $this->travelTo(Carbon::parse('2026-12-08 10:00', 'Asia/Jakarta')->addDays($day));
            $this->publish($user);
        }
        $this->assertSame(7, $user->profile()->first()->streak_count);
        $this->assertDatabaseCount('streak_days', 7);
        $this->evidence('T36-01-tambahan-7hari', $user);
    }

    // Tabel 36 tambahan (+): multiple activities in one day count once.
    public function test_dua_aktivitas_sehari_tidak_menggandakan_streak(): void
    {
        $user = User::factory()->create(['name' => 'UJI Streak']);
        $this->publish($user);
        $this->publish($user);
        $this->assertSame(1, $user->profile()->first()->streak_count);
        $this->assertDatabaseCount('streak_days', 1);
        $this->evidence('T36-01-tambahan-duplikat', $user);
    }

    // Tabel 36 tambahan (+): an earned badge survives a streak reset.
    public function test_badge_yang_sudah_didapat_tetap_ada_setelah_streak_putus(): void
    {
        $user = User::factory()->create(['name' => 'UJI Streak']);
        $badge = Badge::firstOrCreate(['name' => 'UJI Streak Dua Hari'], [
            'description' => 'Badge fixture lokal', 'metric' => 'streak', 'target' => 2,
            'image' => 'streak-7', 'is_active' => true, 'sort_order' => 99,
        ]);
        $this->publish($user);
        $this->travelTo(Carbon::parse('2026-12-15 10:00', 'Asia/Jakarta'));
        $this->publish($user);
        $this->assertDatabaseHas('user_badges', ['user_id' => $user->id, 'badge_id' => $badge->id]);
        $this->travelTo(Carbon::parse('2026-12-17 10:00', 'Asia/Jakarta'));
        $this->artisan('streak:reset')->assertSuccessful();
        $this->assertSame(0, $user->profile()->first()->streak_count);
        $this->assertDatabaseHas('user_badges', ['user_id' => $user->id, 'badge_id' => $badge->id]);
        $this->evidence('T36-02-tambahan-tetap', $user);
    }
}
