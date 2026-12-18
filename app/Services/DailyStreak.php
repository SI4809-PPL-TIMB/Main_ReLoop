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
                $profile->update([
                    'streak_count' => $this->streakBaru($profile, $date),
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
        [$run, $best, $previous] = $this->hitungRentetan($days);
        $profile = $user->profile()->first();
        $profileLast = $profile?->streak_last_at?->toDateString();
        [$run, $best] = $this->gabungkanProfil($profile, $previous?->toDateString(), $today, $run, $best);
        $latest = $this->tanggalTerakhir($previous?->toDateString(), $profileLast);
        $streak = $latest && $latest >= $today->subDay()->toDateString() && $latest <= $today->toDateString() ? $run : 0;
        $goal = (int) $this->rules()->days_per_level;
        $level = intdiv($days->count(), $goal) + 1;
        $progress = $days->count() % $goal;
        $metrics = $this->metrik($user, $best);
        [$badges, $badgeCount] = $this->daftarBadge($user, $metrics, $streak);

        return compact('today', 'days', 'streak', 'best', 'level', 'goal', 'progress', 'badges', 'badgeCount', 'metrics') + [
            'last' => $latest ? CarbonImmutable::parse($latest, self::TIMEZONE) : null, 'doneToday' => $days->contains($today->toDateString()) || $profileLast === $today->toDateString(),
            'broken' => $latest !== null && $streak === 0,
            'points' => (int) ($user->profile?->total_points ?? 0),
            'rules' => $this->rules(),
        ];
    }

    /** Nilai streak_count profil setelah ada aktivitas pada tanggal $date. */
    private function streakBaru(Profile $profile, string $date): int
    {
        $last = $profile->streak_last_at?->toDateString();
        if ($last === $date) {
            return max(1, $profile->streak_count);
        }

        $yesterday = CarbonImmutable::now(self::TIMEZONE)->subDay()->toDateString();

        return $last === $yesterday ? $profile->streak_count + 1 : 1;
    }

    /** @return array{int, int, ?CarbonImmutable} rentetan terakhir, rentetan terpanjang, hari aktif terakhir */
    private function hitungRentetan(iterable $days): array
    {
        $run = $best = 0;
        $previous = null;
        foreach ($days as $day) {
            $date = CarbonImmutable::parse($day, self::TIMEZONE);
            $run = $previous && $previous->addDay()->isSameDay($date) ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $date;
        }

        return [$run, $best, $previous];
    }

    /** Perhitungkan streak yang tersimpan di profil bila sejalan dengan riwayat hari aktif. */
    private function gabungkanProfil(?Profile $profile, ?string $hariTerakhir, CarbonImmutable $today, int $run, int $best): array
    {
        $profileLast = $profile?->streak_last_at?->toDateString();
        if (! $profileLast || ($hariTerakhir && $profileLast !== $hariTerakhir)) {
            return [$run, $best];
        }

        $best = max($best, (int) $profile->streak_count);
        if ($profileLast >= $today->subDay()->toDateString() && $profileLast <= $today->toDateString()) {
            $run = max($run, (int) $profile->streak_count);
        }

        return [$run, $best];
    }

    /** Tanggal aktivitas paling baru dari riwayat hari aktif atau profil. */
    private function tanggalTerakhir(?string $hariTerakhir, ?string $profileLast): ?string
    {
        if ($profileLast && (! $hariTerakhir || $profileLast > $hariTerakhir)) {
            return $profileLast;
        }

        return $hariTerakhir;
    }

    private function metrik(User $user, int $best): array
    {
        $events = DB::table('streak_events')->where('user_id', $user->id)
            ->selectRaw('kind, COUNT(*) as total')->groupBy('kind')->pluck('total', 'kind');

        return [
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
    }

    /** 10.3 · Daftar badge untuk ditampilkan beserta jumlah yang sudah didapat. */
    private function daftarBadge(User $user, array $metrics, int $streak): array
    {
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
            $badges[] = [$badge->name, $badge->image, $badge->target, $this->progresBadge($badge, $earned, $metrics, $streak), $badge->description];
        }

        return [$badges, $badgeCount];
    }

    /** Progres badge streak yang belum didapat memakai streak berjalan. */
    private function progresBadge(Badge $badge, bool $earned, array $metrics, int $streak): int
    {
        if ($earned) {
            return $badge->target;
        }

        return $badge->metric === 'streak' ? $streak : $metrics[$badge->metric];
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
