<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\StreakService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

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
                $date = CarbonImmutable::now(StreakService::TIMEZONE)->subDays($ago)->toDateString();
                DB::table('streak_activities')->insertOrIgnore([
                    'user_id' => $user->id, 'activity_date' => $date,
                    'activity_type' => StreakService::DEPOSIT,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $user->profile()->updateOrCreate(['user_id' => $user->id], [
                'streak_count' => 2,
                'streak_last_at' => CarbonImmutable::now(StreakService::TIMEZONE)->toDateString(),
            ]);
        });
    }
}