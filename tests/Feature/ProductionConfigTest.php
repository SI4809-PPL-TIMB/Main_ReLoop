<?php

namespace Tests\Feature;

use App\Models\ListingPhoto;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * 12.2.1 & 12.2.2 · Verifikasi konfigurasi production di Laravel Cloud
 * (HTTPS, .env, migration, scheduler, webhook Midtrans, penyimpanan foto permanen, demo:reset).
 */
class ProductionConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_trusted_proxy_mengenali_request_https_dari_laravel_cloud(): void
    {
        Route::get('/_test-https-proxy', fn (Request $request) => response()->json([
            'secure' => $request->isSecure(),
            'scheme' => $request->getScheme(),
        ]));

        $this->withServerVariables([
            'REMOTE_ADDR'            => '10.0.0.10',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_PORT'  => '443',
        ])->get('/_test-https-proxy')
            ->assertOk()
            ->assertExactJson([
                'secure' => true,
                'scheme' => 'https',
            ]);
    }

    public function test_url_helper_menghasilkan_https_ketika_skema_https_dipaksa(): void
    {
        URL::forceScheme('https');

        try {
            $this->assertStringStartsWith('https://', route('home'));
        } finally {
            URL::forceScheme(null);
        }
    }

    public function test_env_dan_file_rahasia_tidak_bocor_ke_repo(): void
    {
        $gitignore = file_get_contents(base_path('.gitignore'));
        $this->assertStringContainsString('.env', $gitignore);
        $this->assertStringContainsString('.env.production', $gitignore);

        $envExample = file_get_contents(base_path('.env.example'));
        $this->assertMatchesRegularExpression('/^APP_KEY=\s*$/m', $envExample);
        $this->assertMatchesRegularExpression('/^MAIL_PASSWORD=\s*$/m', $envExample);
        $this->assertMatchesRegularExpression('/^MIDTRANS_SERVER_KEY=\s*$/m', $envExample);
        $this->assertMatchesRegularExpression('/^MIDTRANS_CLIENT_KEY=\s*$/m', $envExample);
        $this->assertStringContainsString('MIDTRANS_IS_PRODUCTION=false', $envExample);
        $this->assertStringContainsString('SESSION_SECURE_COOKIE=', $envExample);
        $this->assertStringContainsString('MAIL_SCHEME=', $envExample);
        $this->assertStringContainsString('MEDIA_DISK=', $envExample);
        $this->assertStringContainsString('AWS_URL=', $envExample);
        $this->assertStringContainsString('AWS_ENDPOINT=', $envExample);
        $this->assertStringNotContainsString('SB-Mid-server-', $envExample);
        $this->assertStringNotContainsString('SB-Mid-client-', $envExample);
    }

    public function test_scheduler_mendaftarkan_orders_process_auto_tanpa_overlap(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'orders:process-auto'));

        $this->assertNotNull($event, 'Command orders:process-auto wajib terdaftar di routes/console.php');
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_penyimpanan_foto_mendukung_storage_permanen_dan_demo_lokal(): void
    {
        Storage::fake('s3', ['url' => 'https://cdn.reloop.test']);
        config(['filesystems.media_disk' => 's3']);

        // Foto demo bawaan tetap memakai aset lokal public/assets
        $demoPhoto = new ListingPhoto(['path' => 'assets/demo/barang/laptop-asus.jpg']);
        $this->assertStringContainsString('/assets/demo/barang/laptop-asus.jpg', $demoPhoto->url);

        // Foto unggahan pengguna memakai disk media permanen (bukan /storage lokal)
        $uploadedPhoto = new ListingPhoto(['path' => 'listings/10/foto-1.jpg']);
        $this->assertStringStartsWith('https://cdn.reloop.test/', $uploadedPhoto->url);
        $this->assertStringEndsWith('listings/10/foto-1.jpg', $uploadedPhoto->url);

        // Avatar pengguna juga memakai disk media permanen
        $user = User::factory()->create();
        $user->setRelation('profile', new Profile(['avatar' => 'avatars/1/me.jpg']));
        $this->assertStringStartsWith('https://cdn.reloop.test/', $user->avatarUrl());
        $this->assertStringEndsWith('avatars/1/me.jpg', $user->avatarUrl());
    }

    public function test_command_production_check_pass_jika_semua_konfigurasi_production_lengkap(): void
    {
        config([
            'app.env'                         => 'production',
            'app.debug'                       => false,
            'app.url'                         => 'https://reloop.laravel.cloud',
            'app.key'                         => 'base64:'.base64_encode(random_bytes(32)),
            'services.midtrans.server_key'    => 'SB-Mid-server-valid-sandbox-key',
            'services.midtrans.client_key'    => 'SB-Mid-client-valid-sandbox-key',
            'services.midtrans.is_production' => false,
            'mail.default'                    => 'smtp',
            'mail.mailers.smtp.host'          => 'smtp.gmail.com',
            'mail.mailers.smtp.port'          => 587,
            'mail.mailers.smtp.username'      => 'reloop@example.org',
            'mail.mailers.smtp.password'      => 'app-password-sample',
            'mail.from.address'               => 'reloop@example.org',
            'filesystems.media_disk'          => 's3',
            'filesystems.disks.s3.bucket'     => 'reloop-media-prod',
            'filesystems.disks.s3.key'        => 'r2-access-key-sample',
            'filesystems.disks.s3.secret'     => 'r2-secret-key-sample',
        ]);

        $this->artisan('production:check')
            ->expectsOutputToContain('https://reloop.laravel.cloud/api/midtrans/webhook')
            ->expectsOutputToContain('Semua konfigurasi production Laravel Cloud siap.')
            ->assertSuccessful();
    }

    public function test_command_production_check_fail_jika_masih_ngrok_atau_storage_lokal(): void
    {
        config([
            'app.env'                         => 'production',
            'app.debug'                       => false,
            'app.url'                         => 'https://abcd-123.ngrok-free.app',
            'app.key'                         => 'base64:'.base64_encode(random_bytes(32)),
            'services.midtrans.server_key'    => 'SB-Mid-server-valid-sandbox-key',
            'services.midtrans.client_key'    => 'SB-Mid-client-valid-sandbox-key',
            'services.midtrans.is_production' => false,
            'mail.default'                    => 'smtp',
            'mail.mailers.smtp.host'          => 'smtp.gmail.com',
            'mail.mailers.smtp.port'          => 587,
            'mail.mailers.smtp.username'      => 'reloop@example.org',
            'mail.mailers.smtp.password'      => 'app-password-sample',
            'mail.from.address'               => 'reloop@example.org',
            'filesystems.media_disk'          => 'public',
        ]);

        $this->artisan('production:check')
            ->expectsOutputToContain('Masih ada konfigurasi production yang belum lengkap.')
            ->assertFailed();
    }
}
