<?php

namespace App\Services;

use App\Models\Badge;
use App\Models\Order;
use App\Models\OrderSetor;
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
            if (! $inserted) {
                return false;
            }
            if (! $eligible) {
                // Tidak menambah streak, tapi tetap terhitung untuk badge jumlah aktivitas.
                $this->award($user, $this->summary($user)['metrics']);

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

                if ($last === $date) {
                    $streakCount = max(1, $profile->streak_count);
                } elseif ($last === $yesterday) {
                    $streakCount = $profile->streak_count + 1;
                } else {
                    $streakCount = 1;
                }

                $profile->update([
                    'streak_count' => $streakCount,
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
        $run = 0;
        $best = 0;
        $previous = null;
        foreach ($days as $day) {
            $date = CarbonImmutable::parse($day, self::TIMEZONE);
            if ($previous && $previous->addDay()->isSameDay($date)) {
                $run++;
            } else {
                $run = 1;
            }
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
        $streak = 0;
        if ($latest && $latest >= $today->subDay()->toDateString() && $latest <= $today->toDateString()) {
            $streak = $run;
        }
        $goal = (int) $this->rules()->days_per_level;
        $level = intdiv($days->count(), $goal) + 1;
        $progress = $days->count() % $goal;
        $events = DB::table('streak_events')->where('user_id', $user->id)
            ->selectRaw('kind, COUNT(*) as total')->groupBy('kind')->pluck('total', 'kind');
        $metrics = [
            'streak' => $best,
            // Setoran yang selesai sebelum 10.3 tidak tercatat sebagai aktivitas, jadi hitung dari order setor juga.
            'deposit_completed' => max(
                (int) ($events['deposit_completed'] ?? 0),
                OrderSetor::where('user_id', $user->id)->where('status', OrderSetor::STATUS_SELESAI)->count(),
            ),
            'items_sold' => Order::where('seller_id', $user->id)->where('status', Order::STATUS_SELESAI)->count(),
            'order_completed' => (int) ($events['order_completed'] ?? 0),
            'listing_published' => (int) ($events['listing_published'] ?? 0),
        ];

        // Badge yang sudah didapat tetap tampil walau streak putus, kriteria berubah, atau badge dinonaktifkan.
        $owned = DB::table('user_badges')->where('user_id', $user->id)->pluck('badge_id')->flip();
        $badges = [];
        $badgeCount = 0;
        foreach (Badge::orderBy('sort_order')->orderBy('id')->get() as $badge) {
            $earned = $owned->has($badge->id) || ($badge->is_active && $metrics[$badge->metric] >= $badge->target);
            if (! $earned && ! $badge->is_active) {
                continue;
            }
            $badgeCount += (int) $earned;
            // Progres badge streak yang belum didapat memakai streak berjalan.
            if ($earned) {
                $count = $badge->target;
            } elseif ($badge->metric === 'streak') {
                $count = $streak;
            } else {
                $count = $metrics[$badge->metric];
            }
            $badges[] = [$badge->name, $badge->image, $badge->target, $count, $badge->description];
        }

        return compact('today', 'days', 'streak', 'best', 'level', 'goal', 'progress', 'badges', 'badgeCount', 'metrics') + [
            'last' => $latest ? CarbonImmutable::parse($latest, self::TIMEZONE) : null, 'doneToday' => $days->contains($today->toDateString()) || $profileLast === $today->toDateString(),
            'broken' => $latest !== null && $streak === 0,
            'points' => (int) ($user->profile?->total_points ?? 0),
            'rules' => $this->rules(),
        ];
    }

    /** 10.3 · Simpan badge aktif yang kriterianya sudah terpenuhi. Aman dipanggil berulang. */
    public function award(User $user, array $metrics): void
    {
        $rows = Badge::where('is_active', true)->get()
            ->filter(fn (Badge $badge) => ($metrics[$badge->metric] ?? 0) >= $badge->target)
            ->map(fn (Badge $badge) => [
                'user_id' => $user->id, 'badge_id' => $badge->id, 'created_at' => now(), 'updated_at' => now(),
            ])->values()->all();

        if ($rows) {
            DB::table('user_badges')->insertOrIgnore($rows);
        }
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
            $this->award($user, $summary['metrics']);
        }, 5);
    }
}
