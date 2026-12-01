<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\User;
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

    public function resetExpired(): int
    {
        $yesterday = CarbonImmutable::now(self::TIMEZONE)->subDay()->toDateString();
        return Profile::query()->where('streak_count', '>', 0)
            ->where(function ($query) use ($yesterday) {
                $query->whereNull('streak_last_at')->orWhere('streak_last_at', '<', $yesterday);
            })->update(['streak_count' => 0]);
    }
}
