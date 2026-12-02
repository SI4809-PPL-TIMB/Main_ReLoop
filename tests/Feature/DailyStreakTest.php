<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DailyStreak;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DailyStreakTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-02 12:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_mixed_activities_and_retries_count_once_per_day(): void
    {
        $user = User::factory()->create();
        $service = app(DailyStreak::class);
        $this->assertTrue($service->record($user, 'order_completed', 1));
        $this->assertFalse($service->record($user, 'order_completed', 1));
        $this->assertFalse($service->record($user, 'order_completed', 2));
        $this->assertFalse($service->record($user, 'listing_published', 1));
        $this->assertFalse($service->record($user, 'deposit_completed', 1));
        $this->assertDatabaseCount('streak_days', 1);
        $this->assertDatabaseCount('streak_events', 4);
        $this->assertSame(1, $service->summary($user)['streak']);
        $this->travel(1)->days();
        $this->assertFalse($service->record($user, 'order_completed', 1));
        $this->assertTrue($service->record($user, 'listing_published', 2));
        $this->assertSame(2, $service->summary($user)['streak']);
    }

    public function test_wib_midnight_is_a_new_day_even_when_utc_date_is_same(): void
    {
        $user = User::factory()->create();
        $service = app(DailyStreak::class);
        Carbon::setTestNow(Carbon::parse('2026-12-02 16:59:59', 'UTC'));
        $service->record($user, 'listing_published', 1);
        Carbon::setTestNow(Carbon::parse('2026-12-02 17:00:00', 'UTC'));
        $service->record($user, 'order_completed', 1);
        $this->assertSame(2, $service->summary($user)['streak']);
        $this->assertDatabaseHas('streak_days', ['activity_date' => '2026-12-03']);
    }

    public function test_missed_day_resets_database_and_next_activity_starts_at_one(): void
    {
        $user = User::factory()->create();
        $service = app(DailyStreak::class);
        $service->record($user, 'listing_published', 1);
        $this->travel(1)->days();
        $service->record($user, 'order_completed', 1);
        $this->travel(1)->days();
        $this->assertSame(2, $service->summary($user)['streak']);
        $this->travel(1)->days();
        $this->assertSame(0, $service->summary($user)['streak']);
        $this->artisan('streak:reset')->assertSuccessful();
        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'streak_count' => 0]);
        $service->record($user, 'listing_published', 2);
        $this->assertSame(1, $service->summary($user)['streak']);
        $this->assertSame(2, $service->summary($user)['best']);
    }

    public function test_login_chat_and_profile_views_do_not_count(): void
    {
        $user = User::factory()->create();
        $this->post('/masuk', ['identifier' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->get('/profil')->assertOk();
        $this->get('/pesan')->assertOk();
        $this->get('/streak')->assertOk();
        foreach (['login', 'chat'] as $kind) {
            try {
                app(DailyStreak::class)->record($user, $kind, 1);
                $this->fail('Unsupported activity accepted');
            } catch (\InvalidArgumentException) {
                $this->assertDatabaseCount('streak_days', 0);
            }
        }
    }

    public function test_admin_rules_are_protected_validated_and_applied_prospectively(): void
    {
        $this->get('/admin/aturan-streak')->assertRedirect('/masuk');
        $user = User::factory()->create();
        $payload = ['order_completed' => 1, 'listing_published' => 0, 'deposit_completed' => 1];
        $this->actingAs($user)->get('/admin/aturan-streak')->assertForbidden();
        $this->put('/admin/aturan-streak', $payload)->assertForbidden();
        $user->forceFill(['role' => 'admin'])->save();
        $this->get('/admin/aturan-streak')->assertOk();
        $this->put('/admin/aturan-streak', array_replace($payload, ['order_completed' => 2]))->assertSessionHasErrors('order_completed');
        $this->put('/admin/aturan-streak', $payload)->assertRedirect();
        $this->assertFalse(app(DailyStreak::class)->record($user, 'listing_published', 1));
        $this->assertDatabaseCount('streak_days', 0);
        $this->put('/admin/aturan-streak', array_replace($payload, ['listing_published' => 1]))->assertRedirect();
        $this->assertFalse(app(DailyStreak::class)->record($user, 'listing_published', 1));
        $this->assertTrue(app(DailyStreak::class)->record($user, 'listing_published', 2));
        $this->assertDatabaseHas('streak_rules', ['updated_by' => $user->id]);
    }

    public function test_day_two_badges_calendar_and_account_use_recorded_activity(): void
    {
        $user = User::factory()->create();
        $service = app(DailyStreak::class);
        $service->record($user, 'deposit_completed', 1);
        $this->travel(1)->days();
        $service->record($user, 'deposit_completed', 2);
        $summary = $service->summary($user);
        $this->assertSame(1, $summary['badgeCount']);
        $this->assertSame(2, $summary['progress']);
        $html = $this->actingAs($user)->get('/streak')->assertOk()->assertSee('2/7')->assertSee('2/30')->assertSee('2/100')->assertSee('Aktivitas hari ini sudah selesai')->getContent();
        $this->assertSame(1, substr_count($html, '>Didapat</p>'));
        $this->assertSame(2, substr_count($html, '>✓</span>'));
        $this->get('/profil')->assertOk()->assertSee('2 hari');
    }

    public function test_badge_is_earned_at_seven_days_and_persists_after_reset(): void
    {
        $user = User::factory()->create();
        $service = app(DailyStreak::class);
        for ($day = 1; $day <= 7; $day++) {
            $service->record($user, 'listing_published', $day);
            $this->travel(1)->days();
        }
        $this->assertSame(1, $service->summary($user)['badgeCount']);
        $this->travel(1)->days();
        $summary = $service->summary($user);
        $this->assertSame(0, $summary['streak']);
        $this->assertSame(7, $summary['best']);
        $this->assertSame(1, $summary['badgeCount']);
    }

    public function test_reset_schedule_is_daily_in_wib(): void
    {
        $events = app(Schedule::class)->events();
        $event = collect($events)->first(fn ($e) => str_contains($e->command ?? '', 'streak:reset'));
        $this->assertNotNull($event);
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);
    }

    public function test_admin_sees_rules_without_access_to_personal_streak(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => User::ADMIN])->save();
        $this->actingAs($admin)->get(route('account'))->assertOk()->assertSee('Aturan streak')->assertDontSee('Level dan pencapaian')->assertDontSee('Streak harian');
        $this->get(route('aktivitas'))->assertOk()->assertDontSee('Streak, badge, dan level');
        $this->get(route('streak'))->assertForbidden();
        $this->get(route('admin.streak.edit'))->assertOk();

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('aktivitas'))->assertOk()->assertSee('Streak, badge, dan level');
        $this->get(route('streak'))->assertOk();
    }
}
