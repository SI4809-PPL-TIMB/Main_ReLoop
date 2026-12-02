<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\User;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StreakService
{
    public const TIMEZONE = 'Asia/Jakarta';
    public const LISTING = 'listing';
    public const ORDER = 'order';
    public const DEPOSIT = 'deposit';

    /** Record only one qualifying day, even if requests happen concurrently. */
    public function record(int $userId, string $type): bool
    {
        $column = match ($type) {
            self::LISTING => 'listing_enabled',
            self::ORDER => 'order_enabled',
            self::DEPOSIT => 'deposit_enabled',
            default => throw new InvalidArgumentException('Unknown streak activity.'),
        };

        return DB::transaction(function () use ($userId, $type, $column) {
            // Lock the user first, including for accounts without a profile yet.
            User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            if (! DB::table('streak_rules')->where('id', 1)->value($column)) {
                return false;
            }

            $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
            $date = $today->toDateString();
            $inserted = DB::table('streak_activities')->insertOrIgnore([
                'user_id' => $userId, 'activity_date' => $date, 'activity_type' => $type,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if (! $inserted) {
                return false;
            }

            $profile = Profile::query()->firstOrCreate(['user_id' => $userId]);
            $lastDate = $profile->streak_last_at?->toDateString();
            // A profile from before 10.2 may already have today's streak but no daily record.
            // Preserve it when introducing the activity ledger; it has already counted today.
            $count = match ($lastDate) {
                $date => max(1, (int) $profile->streak_count),
                $today->subDay()->toDateString() => $profile->streak_count + 1,
                default => 1,
            };
            $profile->update([
                'streak_count' => $count,
                'streak_last_at' => $date,
            ]);

            return true;
        }, 3);
    }

    /** A missed day is effective immediately even if the scheduler is delayed. */
    public function current(?Profile $profile): int
    {
        $yesterday = CarbonImmutable::now(self::TIMEZONE)->subDay()->toDateString();
        return $profile?->streak_last_at && $profile->streak_last_at->toDateString() >= $yesterday
            ? (int) $profile->streak_count : 0;
    }

    /** Data for the progress card and badge screen, based on recorded days. */
    public function summary(User $user): array
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $dates = DB::table('streak_activities')->where('user_id', $user->id)
            ->where('activity_date', '<=', $today->toDateString())
            ->orderBy('activity_date')->pluck('activity_date');
        $run = $best = 0;
        $previous = null;
        foreach ($dates as $day) {
            $date = CarbonImmutable::parse($day, self::TIMEZONE)->startOfDay();
            $run = $previous && $previous->addDay()->isSameDay($date) ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $date;
        }
        $count = $this->current($user->profile);
        $level = intdiv($dates->count(), 15) + 1;
        $progress = $dates->count() % 15;
        $deposits = DB::table('streak_activities')->where('user_id', $user->id)
            ->where('activity_type', self::DEPOSIT)->count();
        $sold = Order::where('seller_id', $user->id)->where('status', Order::STATUS_SELESAI)->count();
        $badges = [
            ['Streak 7', 'streak-7', 7, $best >= 7 ? $best : $count, 'Aktif minimal satu aktivitas sah selama 7 hari berturut-turut.'],
            ['Setoran Pertama', 'setoran-pertama', 1, $deposits, 'Selesaikan setoran daur ulang pertamamu ke pengepul.'],
            ['10 Terjual', 'terjual-10', 10, $sold, 'Jual 10 barang bekas sampai pesanan selesai.'],
            ['Streak 30', 'streak-30', 30, $best >= 30 ? $best : $count, 'Jaga streak 30 hari berturut-turut.'],
            ['Streak 100', 'streak-100', 100, $best >= 100 ? $best : $count, 'Jaga streak 100 hari berturut-turut.'],
        ];

        return compact('today', 'count', 'best', 'level', 'progress', 'badges') + [
            'goal' => 15,
            'points' => (int) ($user->profile?->total_points ?? 0),
            'badgeCount' => count(array_filter($badges, fn ($badge) => $badge[3] >= $badge[2])),
            'doneToday' => $dates->contains($today->toDateString()),
            'broken' => $previous !== null && $count === 0,
        ];
    }

    public function resetExpired(): int
    {
        $yesterday = CarbonImmutable::now(self::TIMEZONE)->subDay()->toDateString();
        return Profile::query()->where('streak_count', '>', 0)
            ->where(function ($query) use ($yesterday) {
                $query->whereNull('streak_last_at')->orWhere('streak_last_at', '<', $yesterday);
            })->update(['streak_count' => 0]);
    }
}
