<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 7.2.2 — Jadwal otomatisasi status pesanan: pembatalan tak dibayar dan penyelesaian otomatis (PPLTIMB-99)
Schedule::command('orders:process-auto')->hourly();

Artisan::command('streak:reset-expired', function (\App\Services\StreakService $streak) {
    $this->info('Streak kedaluwarsa direset: '.$streak->resetExpired());
})->purpose('Reset streak setelah satu hari tanpa aktivitas sah');

Schedule::command('streak:reset-expired')->dailyAt('00:00')->timezone(\App\Services\StreakService::TIMEZONE)->withoutOverlapping();
