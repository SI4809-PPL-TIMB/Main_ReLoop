<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 12.2.1 · Cek konfigurasi production di Laravel Cloud.
 *
 * Memeriksa kesiapan konfigurasi tanpa pernah mencetak nilai rahasia (key/password):
 * - HTTPS pada APP_URL, APP_ENV=production, APP_DEBUG=false, APP_KEY terisi
 * - Koneksi database aktif
 * - Variabel Midtrans sandbox lengkap (server_key, client_key, is_production=false)
 * - Variabel Mail lengkap (mailer produksi, host/port/user/password/from)
 * - Seluruh migration terbaru sudah dijalankan (0 pending)
 *
 * Cara jalankan di Laravel Cloud (menu Commands):
 *   php artisan production:check
 */
class CheckProductionConfig extends Command
{
    protected $signature = 'production:check';

    protected $description = 'Periksa kesiapan konfigurasi production Laravel Cloud (HTTPS, .env, Midtrans sandbox, Mail, dan status migration)';

    public function handle(): int
    {
        $hasil = [];

        // 1. APP_URL HTTPS, APP_ENV, APP_DEBUG, APP_KEY
        $appUrl = (string) config('app.url');
        $httpsOk = str_starts_with($appUrl, 'https://') && ! str_contains($appUrl, 'localhost') && ! str_contains($appUrl, '127.0.0.1');
        $hasil[] = ['HTTPS (APP_URL)', $httpsOk ? 'PASS' : 'FAIL', $httpsOk ? $appUrl : 'APP_URL harus domain production dengan https:// (saat ini: '.($appUrl ?: 'kosong').')'];

        $envOk = config('app.env') === 'production' && config('app.debug') === false;
        $hasil[] = ['Mode Production', $envOk ? 'PASS' : 'FAIL', 'APP_ENV='.config('app.env').', APP_DEBUG='.(config('app.debug') ? 'true' : 'false')];

        $keyOk = filled(config('app.key'));
        $hasil[] = ['APP_KEY', $keyOk ? 'PASS' : 'FAIL', $keyOk ? 'Terisi' : 'APP_KEY belum diatur'];

        // 2. Database
        $dbDriver = (string) config('database.default');
        $dbOk = false;
        $dbKet = '';
        try {
            DB::connection()->getPdo();
            $dbOk = true;
            $dbKet = "Terhubung ({$dbDriver})";
        } catch (\Throwable $e) {
            $dbKet = 'Gagal terhubung ke database: '.$e->getMessage();
        }
        $hasil[] = ['Database', $dbOk ? 'PASS' : 'FAIL', $dbKet];

        // 3. Midtrans Sandbox
        $serverKey = (string) config('services.midtrans.server_key');
        $clientKey = (string) config('services.midtrans.client_key');
        $isProd = (bool) config('services.midtrans.is_production', false);
        $midtransOk = ! $isProd
            && filled($serverKey) && str_starts_with($serverKey, 'SB-Mid-server-') && ! str_contains($serverKey, 'xxxx')
            && filled($clientKey) && str_starts_with($clientKey, 'SB-Mid-client-') && ! str_contains($clientKey, 'xxxx');
        $hasil[] = [
            'Midtrans Sandbox',
            $midtransOk ? 'PASS' : 'FAIL',
            $midtransOk
                ? 'Sandbox aktif, server & client key terisi'
                : 'Pastikan MIDTRANS_IS_PRODUCTION=false serta MIDTRANS_SERVER_KEY (SB-Mid-server-...) dan MIDTRANS_CLIENT_KEY (SB-Mid-client-...) terisi',
        ];

        // 4. Mail
        $mailer = (string) config('mail.default');
        $fromAddress = (string) config('mail.from.address');
        $mailOk = ! in_array($mailer, ['', 'log', 'array'], true)
            && filled($fromAddress) && $fromAddress !== 'hello@example.com';

        if ($mailOk && $mailer === 'smtp') {
            $mailOk = filled(config('mail.mailers.smtp.host'))
                && filled(config('mail.mailers.smtp.port'))
                && filled(config('mail.mailers.smtp.username'))
                && filled(config('mail.mailers.smtp.password'));
        }
        $hasil[] = [
            'Mail',
            $mailOk ? 'PASS' : 'FAIL',
            $mailOk
                ? "Mailer {$mailer} siap (from: {$fromAddress})"
                : 'Konfigurasi MAIL_* belum lengkap untuk production (mailer, host, port, username, password, from address)',
        ];

        // 5. Migration terbaru
        $migrasiOk = false;
        $migrasiKet = '';
        if ($dbOk) {
            try {
                $migrator = app('migrator');
                $paths = array_merge([$this->laravel->databasePath('migrations')], $migrator->paths());
                $semuaFile = array_keys($migrator->getMigrationFiles($paths));
                $sudahJalan = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
                $pending = array_values(array_diff($semuaFile, $sudahJalan));

                $migrasiOk = count($semuaFile) > 0 && count($pending) === 0;
                $migrasiKet = $migrasiOk
                    ? count($semuaFile).' dari '.count($semuaFile).' migration sudah jalan'
                    : count($pending).' migration belum jalan (jalankan: php artisan migrate --force)';
            } catch (\Throwable $e) {
                $migrasiKet = 'Gagal memeriksa status migration: '.$e->getMessage();
            }
        } else {
            $migrasiKet = 'Dilewati karena koneksi database gagal';
        }
        $hasil[] = ['Migration Terbaru', $migrasiOk ? 'PASS' : 'FAIL', $migrasiKet];

        $this->table(['Komponen', 'Status', 'Keterangan'], $hasil);

        $semuaPass = collect($hasil)->every(fn ($baris) => $baris[1] === 'PASS');

        if ($semuaPass) {
            $this->info('Semua konfigurasi production Laravel Cloud siap.');

            return self::SUCCESS;
        }

        $this->error('Masih ada konfigurasi production yang belum lengkap. Perbaiki item berstatus FAIL di atas.');

        return self::FAILURE;
    }
}
