<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\DailyStreak;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Explicit local preview fixture; never runs as part of the default production seed.
class StreakDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Fixture streak hanya untuk local/testing.');
        }
        $user = User::where('email', 'pembeli@reloop.test')->firstOrFail();
        DB::transaction(function () use ($user) {
            foreach ([1, 0] as $ago) {
                $date = CarbonImmutable::now(DailyStreak::TIMEZONE)->subDays($ago)->toDateString();
                DB::table('streak_events')->insertOrIgnore([
                    'user_id' => $user->id, 'kind' => 'deposit_completed', 'source_id' => 'demo-deposit-'.$date,
                    'activity_date' => $date, 'eligible' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('streak_days')->insertOrIgnore([
                    'user_id' => $user->id, 'activity_date' => $date, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            app(DailyStreak::class)->sync($user);
        });
    }
}
