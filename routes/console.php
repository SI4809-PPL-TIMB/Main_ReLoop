<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 7.2.2 — Jadwal otomatisasi status pesanan: pembatalan tak dibayar dan penyelesaian otomatis (PPLTIMB-99)
Schedule::command('orders:process-auto')->hourly()->withoutOverlapping();

Artisan::command('streak:reset', function () {
    \App\Models\User::whereHas('profile')->chunkById(200, function ($users) {
        foreach ($users as $user) {
            app(\App\Services\DailyStreak::class)->sync($user);
        }
    });
    $this->info('Streak harian diselaraskan.');
})->purpose('Reset streak yang melewatkan hari aktif berdasarkan tanggal WIB');

Schedule::command('streak:reset')->dailyAt('00:00')->timezone('Asia/Jakarta')->withoutOverlapping();
