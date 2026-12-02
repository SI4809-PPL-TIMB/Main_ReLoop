<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class StreakMigrationCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_preserves_profile_role_settings_and_legacy_history(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'admin'])->save();
        $user->profile()->create(['streak_count' => 5, 'streak_last_at' => '2026-12-01', 'total_points' => 30]);
        DB::table('streak_rules')->where('id', 1)->update(['listing_published' => false, 'listing_enabled' => true]);
        DB::table('streak_activities')->insert([
            'user_id' => $user->id, 'activity_date' => '2026-12-01', 'activity_type' => 'listing',
        ]);
        $migration = require database_path('migrations/2026_12_03_000001_reconcile_streak_rules_and_history.php');
        $migration->up();
        $migration->up();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'admin']);
        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'streak_count' => 5, 'total_points' => 30]);
        $this->assertDatabaseHas('streak_rules', ['id' => 1, 'listing_published' => false]);
        $this->assertDatabaseHas('streak_days', ['user_id' => $user->id, 'activity_date' => '2026-12-01']);
        $this->assertDatabaseHas('streak_events', ['user_id' => $user->id, 'kind' => 'listing_published', 'eligible' => true]);
        $this->assertDatabaseCount('streak_days', 1);
        $this->assertDatabaseCount('streak_events', 1);
    }

    public function test_existing_legacy_rule_values_are_copied_when_new_columns_are_missing(): void
    {
        DB::table('streak_rules')->where('id', 1)->update(['listing_enabled' => false, 'order_enabled' => true, 'deposit_enabled' => false]);
        Schema::table('streak_rules', fn (Blueprint $table) => $table->dropColumn(['listing_published', 'order_completed', 'deposit_completed']));
        $migration = require database_path('migrations/2026_12_03_000001_reconcile_streak_rules_and_history.php');
        $migration->up();
        $this->assertDatabaseHas('streak_rules', [
            'id' => 1, 'listing_published' => false, 'order_completed' => true, 'deposit_completed' => false,
        ]);
    }
}
