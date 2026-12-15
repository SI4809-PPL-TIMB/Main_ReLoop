<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * 12.2.1 & 12.2.2 · Cek konfigurasi production di Laravel Cloud.
 *
 * Memeriksa kesiapan konfigurasi tanpa pernah mencetak nilai rahasia (key/password):
 * - HTTPS pada APP_URL, APP_ENV=production, APP_DEBUG=false, APP_KEY terisi
 * - Koneksi database aktif
 * - Variabel Midtrans sandbox lengkap & URL webhook production (bukan ngrok)
 * - Variabel Mail lengkap (mailer produksi, host/port/user/password/from)
 * - Seluruh migration terbaru sudah dijalankan (0 pending)
 * - Scheduler aktif terdaftar (orders:process-auto & streak:reset 10.2)
 * - Penyimpanan foto permanen (Object Storage S3/R2, bukan disk lokal sementara)
 * - Perintah demo:reset siap dijalankan non-interaktif (--force) di production
 *
 * Cara jalankan di Laravel Cloud (menu Commands):
 *   php artisan production:check
 */
class CheckProductionConfig extends Command
{
    private const KOMPONEN_HTTPS = 'HTTPS (APP_URL)';

    private const KOMPONEN_MIGRATION = 'Migration Terbaru';

    private const KOMPONEN_FOTO = 'Penyimpanan Foto';

    protected $signature = 'production:check';

    protected $description = 'Periksa kesiapan konfigurasi production Laravel Cloud (HTTPS, .env, Midtrans, Mail, migration, scheduler, storage foto, demo:reset)';

    public function handle(): int
    {
        $database = $this->cekDatabase();

        $hasil = [
            $this->cekHttps(),
            $this->cekModeProduction(),
            $this->cekAppKey(),
            $database,
            $this->cekMidtrans(),
            $this->cekWebhook(),
            $this->cekMail(),
            $this->cekMigration($database[1] === 'PASS'),
            $this->cekScheduler(),
            $this->cekPenyimpananFoto(),
            $this->cekDemoReset(),
        ];

        $this->table(['Komponen', 'Status', 'Keterangan'], $hasil);

        $semuaPass = collect($hasil)->every(fn ($baris) => $baris[1] === 'PASS');

        if ($semuaPass) {
            $this->info('Semua konfigurasi production Laravel Cloud siap.');

            return self::SUCCESS;
        }

        $this->error('Masih ada konfigurasi production yang belum lengkap. Perbaiki item berstatus FAIL di atas.');

        return self::FAILURE;
    }

    /** Membuat satu baris hasil: [komponen, PASS/FAIL, keterangan]. */
    private function baris(string $komponen, bool $ok, string $keterangan): array
    {
        return [$komponen, $ok ? 'PASS' : 'FAIL', $keterangan];
    }

    private function appUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    private function isHttpsProduction(): bool
    {
        $appUrl = $this->appUrl();
        $isLocalOrTunnel = str_contains($appUrl, 'localhost')
            || str_contains($appUrl, '127.0.0.1')
            || str_contains($appUrl, 'ngrok');

        return str_starts_with($appUrl, 'https://') && ! $isLocalOrTunnel;
    }

    // 1. APP_URL HTTPS, APP_ENV, APP_DEBUG, APP_KEY
    private function cekHttps(): array
    {
        $appUrl = $this->appUrl();
        $ok = $this->isHttpsProduction();

        if ($ok) {
            return $this->baris(self::KOMPONEN_HTTPS, true, $appUrl);
        }

        $urlSaatIni = $appUrl === '' ? 'kosong' : $appUrl;

        return $this->baris(self::KOMPONEN_HTTPS, false, 'APP_URL harus domain production dengan https:// (saat ini: '.$urlSaatIni.')');
    }

    private function cekModeProduction(): array
    {
        $ok = config('app.env') === 'production' && config('app.debug') === false;
        $debug = config('app.debug') ? 'true' : 'false';

        return $this->baris('Mode Production', $ok, 'APP_ENV='.config('app.env').', APP_DEBUG='.$debug);
    }

    private function cekAppKey(): array
    {
        $ok = filled(config('app.key'));

        return $this->baris('APP_KEY', $ok, $ok ? 'Terisi' : 'APP_KEY belum diatur');
    }

    // 2. Database
    private function cekDatabase(): array
    {
        try {
            DB::connection()->getPdo();

            return $this->baris('Database', true, 'Terhubung ('.config('database.default').')');
        } catch (\Throwable $e) {
            return $this->baris('Database', false, 'Gagal terhubung ke database: '.$e->getMessage());
        }
    }

    // 3. Midtrans Sandbox
    private function cekMidtrans(): array
    {
        $serverKey = (string) config('services.midtrans.server_key');
        $clientKey = (string) config('services.midtrans.client_key');
        $isProd = (bool) config('services.midtrans.is_production', false);
        $ok = ! $isProd
            && $this->isSandboxKey($serverKey, 'SB-Mid-server-')
            && $this->isSandboxKey($clientKey, 'SB-Mid-client-');

        return $this->baris(
            'Midtrans Sandbox',
            $ok,
            $ok
                ? 'Sandbox aktif, server & client key terisi'
                : 'Pastikan MIDTRANS_IS_PRODUCTION=false serta MIDTRANS_SERVER_KEY (SB-Mid-server-...) dan MIDTRANS_CLIENT_KEY (SB-Mid-client-...) terisi'
        );
    }

    private function isSandboxKey(string $key, string $prefix): bool
    {
        return filled($key) && str_starts_with($key, $prefix) && ! str_contains($key, 'xxxx');
    }

    // 4. Webhook Midtrans (domain production, bukan ngrok)
    private function cekWebhook(): array
    {
        $ok = $this->isHttpsProduction() && Route::has('midtrans.webhook');

        return $this->baris(
            'Webhook Midtrans',
            $ok,
            $ok
                ? 'Endpoint siap: '.$this->appUrl().'/api/midtrans/webhook (pastikan disetel di Dashboard Midtrans Sandbox, bukan ngrok)'
                : 'Route midtrans.webhook / APP_URL production HTTPS belum valid (tidak boleh ngrok/localhost)'
        );
    }

    // 5. Mail
    private function cekMail(): array
    {
        $mailer = (string) config('mail.default');
        $fromAddress = (string) config('mail.from.address');
        $ok = ! in_array($mailer, ['', 'log', 'array'], true)
            && filled($fromAddress) && $fromAddress !== 'hello@example.com';

        if ($ok && $mailer === 'smtp') {
            $ok = filled(config('mail.mailers.smtp.host'))
                && filled(config('mail.mailers.smtp.port'))
                && filled(config('mail.mailers.smtp.username'))
                && filled(config('mail.mailers.smtp.password'));
        }

        return $this->baris(
            'Mail',
            $ok,
            $ok
                ? "Mailer {$mailer} siap (from: {$fromAddress})"
                : 'Konfigurasi MAIL_* belum lengkap untuk production (mailer, host, port, username, password, from address)'
        );
    }

    // 6. Migration terbaru
    private function cekMigration(bool $dbOk): array
    {
        if (! $dbOk) {
            return $this->baris(self::KOMPONEN_MIGRATION, false, 'Dilewati karena koneksi database gagal');
        }

        try {
            $migrator = app('migrator');
            $paths = array_merge([$this->laravel->databasePath('migrations')], $migrator->paths());
            $semuaFile = array_keys($migrator->getMigrationFiles($paths));
            $sudahJalan = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
            $pending = array_values(array_diff($semuaFile, $sudahJalan));

            $ok = count($semuaFile) > 0 && count($pending) === 0;

            return $this->baris(
                self::KOMPONEN_MIGRATION,
                $ok,
                $ok
                    ? count($semuaFile).' dari '.count($semuaFile).' migration sudah jalan'
                    : count($pending).' migration belum jalan (jalankan: php artisan migrate --force)'
            );
        } catch (\Throwable $e) {
            return $this->baris(self::KOMPONEN_MIGRATION, false, 'Gagal memeriksa status migration: '.$e->getMessage());
        }
    }

    // 7. Scheduler (orders:process-auto + jadwal streak 10.2 bila tersedia)
    private function cekScheduler(): array
    {
        $events = collect(app(Schedule::class)->events())
            ->map(fn ($e) => (string) $e->command);
        $hasOrdersAuto = $events->contains(fn ($cmd) => str_contains($cmd, 'orders:process-auto'));
        $perluStreak = class_exists(\App\Services\DailyStreak::class);
        $hasStreakReset = ! $perluStreak || $events->contains(fn ($cmd) => str_contains($cmd, 'streak:reset'));
        $ok = $hasOrdersAuto && $hasStreakReset;

        if (! $ok) {
            return $this->baris('Scheduler', false, 'Pastikan orders:process-auto dan streak:reset terdaftar di routes/console.php');
        }

        $terdaftar = $perluStreak ? 'orders:process-auto & streak:reset terdaftar' : 'orders:process-auto terdaftar';

        return $this->baris('Scheduler', true, $terdaftar);
    }

    // 8. Penyimpanan foto permanen (tidak hilang saat redeploy Laravel Cloud)
    private function cekPenyimpananFoto(): array
    {
        $mediaDisk = (string) config('filesystems.media_disk', 'public');
        $diskDriver = (string) config("filesystems.disks.{$mediaDisk}.driver");

        if ($diskDriver !== 's3') {
            return $this->baris(
                self::KOMPONEN_FOTO,
                false,
                "Disk media saat ini '{$mediaDisk}' (lokal sementara — hilang saat redeploy). Set FILESYSTEM_DISK=s3 atau MEDIA_DISK=s3 di Laravel Cloud"
            );
        }

        $hasAdapter = class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class);
        $hasBucket = filled(config("filesystems.disks.{$mediaDisk}.bucket"))
            && filled(config("filesystems.disks.{$mediaDisk}.key"))
            && filled(config("filesystems.disks.{$mediaDisk}.secret"));
        $ok = $hasAdapter && $hasBucket;

        return $this->baris(
            self::KOMPONEN_FOTO,
            $ok,
            $ok
                ? "Disk permanen {$mediaDisk} (S3/R2) siap"
                : 'Pastikan paket league/flysystem-aws-s3-v3 terpasang serta AWS_BUCKET, AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY terisi'
        );
    }

    // 9. Perintah demo:reset siap dijalankan di production (--force)
    private function cekDemoReset(): array
    {
        $demoCmd = Artisan::all()['demo:reset'] ?? null;
        $ok = $demoCmd !== null && $demoCmd->getDefinition()->hasOption('force');

        return $this->baris(
            'Perintah demo:reset',
            $ok,
            $ok
                ? 'Tersedia (jalankan di Laravel Cloud Commands: php artisan demo:reset --force)'
                : 'Command demo:reset atau opsi --force tidak ditemukan'
        );
    }
}
