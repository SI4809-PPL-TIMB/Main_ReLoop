<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Profile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DailyStreak
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const KINDS = ['order_completed', 'listing_published', 'deposit_completed'];

    public function rules(): object
    {
        return DB::table('streak_rules')->find(1);
    }

    // Internal integration boundary: callers must verify completion/publication first.
    // 9.3 can call this with deposit_completed and its immutable completed deposit ID.
    // No public endpoint accepts activity kind, source, date, or a user-supplied count.
    public function record(User $user, string $kind, string|int $sourceId): bool
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException('Aktivitas ini tidak dihitung untuk streak.');
        }

        return DB::transaction(function () use ($user, $kind, $sourceId) {
            // Serialize mixed activity types for the same user; unique constraints also
            // prevent replayed events and more than one active day under concurrency.
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $date = CarbonImmutable::now(self::TIMEZONE)->toDateString();
            $eligible = (bool) $this->rules()->{$kind};
            $inserted = DB::table('streak_events')->insertOrIgnore([
                'user_id' => $user->id, 'kind' => $kind, 'source_id' => (string) $sourceId,
                'activity_date' => $date, 'eligible' => $eligible,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if (! $inserted || ! $eligible) {
                return false;
            }
            $added = DB::table('streak_days')->insertOrIgnore([
                'user_id' => $user->id, 'activity_date' => $date,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($added) {
                $profile = Profile::firstOrCreate(['user_id' => $user->id]);
                $last = $profile->streak_last_at?->toDateString();
                $yesterday = CarbonImmutable::now(self::TIMEZONE)->subDay()->toDateString();
                $profile->update([
                    'streak_count' => $last === $date ? max(1, $profile->streak_count) : ($last === $yesterday ? $profile->streak_count + 1 : 1),
                    'streak_last_at' => $date,
                ]);
            }
            $this->sync($user);

            return (bool) $added;
        }, 5);
    }

    public function summary(User $user): array
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $days = DB::table('streak_days')->where('user_id', $user->id)
            ->where('activity_date', '<=', $today->toDateString())->orderBy('activity_date')->pluck('activity_date');
        $run = $best = 0;
        $previous = null;
        foreach ($days as $day) {
            $date = CarbonImmutable::parse($day, self::TIMEZONE);
            $run = $previous && $previous->addDay()->isSameDay($date) ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $date;
        }
        $profile = $user->profile()->first();
        $profileLast = $profile?->streak_last_at?->toDateString();
        if ($profileLast && (! $previous || $profileLast === $previous->toDateString())) {
            $best = max($best, (int) $profile->streak_count);
            if ($profileLast >= $today->subDay()->toDateString() && $profileLast <= $today->toDateString()) {
                $run = max($run, (int) $profile->streak_count);
            }
        }
        $latest = $previous?->toDateString();
        if ($profileLast && (! $latest || $profileLast > $latest)) {
            $latest = $profileLast;
        }
        $streak = $latest && $latest >= $today->subDay()->toDateString() && $latest <= $today->toDateString() ? $run : 0;
        $goal = (int) $this->rules()->days_per_level;
        $level = intdiv($days->count(), $goal) + 1;
        $progress = $days->count() % $goal;
        $deposits = DB::table('streak_events')->where('user_id', $user->id)->where('kind', 'deposit_completed')->count();
        $sold = Order::where('seller_id', $user->id)->where('status', Order::STATUS_SELESAI)->count();
        $badges = [
            ['Streak 7', 'streak-7', 7, $best, 'Aktif minimal satu aktivitas sah selama 7 hari berturut-turut.'],
            ['Setoran Pertama', 'setoran-pertama', 1, $deposits, 'Selesaikan setoran daur ulang pertamamu ke pengepul.'],
            ['10 Terjual', 'terjual-10', 10, $sold, 'Jual 10 barang bekas sampai pesanan selesai.'],
            ['Streak 30', 'streak-30', 30, $best, 'Jaga streak 30 hari berturut-turut. Terlewat sehari, hitungan mulai dari nol.'],
            ['Streak 100', 'streak-100', 100, $best, 'Jaga streak 100 hari berturut-turut. Terlewat sehari, hitungan mulai dari nol.'],
        ];
        // Earned badges persist; progress towards unearned streak badges uses current run.
        foreach ($badges as &$badge) {
            if (str_starts_with($badge[1], 'streak-') && $badge[3] < $badge[2]) {
                $badge[3] = $streak;
            }
        }
        unset($badge);

        return compact('today', 'days', 'streak', 'best', 'level', 'goal', 'progress', 'badges') + [
            'last' => $latest ? CarbonImmutable::parse($latest, self::TIMEZONE) : null, 'doneToday' => $days->contains($today->toDateString()) || $profileLast === $today->toDateString(),
            'broken' => $latest !== null && $streak === 0,
            'badgeCount' => count(array_filter($badges, fn ($b) => $b[3] >= $b[2])),
            'points' => (int) ($user->profile?->total_points ?? 0),
            'rules' => $this->rules(),
        ];
    }

    public function current(?Profile $profile): int
    {
        return $profile ? $this->summary($profile->user)['streak'] : 0;
    }

    public function sync(User $user): void
    {
        DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $summary = $this->summary($user);
            Profile::updateOrCreate(['user_id' => $user->id], [
                'streak_count' => $summary['streak'],
                'streak_last_at' => $summary['last']?->toDateString(),
                'level' => min(255, $summary['level']),
            ]);
        }, 5);
    }
}
