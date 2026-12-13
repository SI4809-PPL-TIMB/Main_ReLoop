<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * 12.2.1 · Verifikasi konfigurasi production di Laravel Cloud.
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
            'REMOTE_ADDR'          => '10.0.0.10',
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
        $this->assertStringNotContainsString('SB-Mid-server-', $envExample);
        $this->assertStringNotContainsString('SB-Mid-client-', $envExample);
    }

    public function test_command_production_check_pass_jika_semua_konfigurasi_production_lengkap(): void
    {
        config([
            'app.env'                      => 'production',
            'app.debug'                    => false,
            'app.url'                      => 'https://reloop.laravel.cloud',
            'app.key'                      => 'base64:'.base64_encode(random_bytes(32)),
            'services.midtrans.server_key' => 'SB-Mid-server-valid-sandbox-key',
            'services.midtrans.client_key' => 'SB-Mid-client-valid-sandbox-key',
            'services.midtrans.is_production' => false,
            'mail.default'                 => 'smtp',
            'mail.mailers.smtp.host'       => 'smtp.gmail.com',
            'mail.mailers.smtp.port'       => 587,
            'mail.mailers.smtp.username'   => 'reloop@example.org',
            'mail.mailers.smtp.password'   => 'app-password-sample',
            'mail.from.address'            => 'reloop@example.org',
        ]);

        $this->artisan('production:check')
            ->expectsOutputToContain('Semua konfigurasi production Laravel Cloud siap.')
            ->assertSuccessful();
    }

    public function test_command_production_check_fail_jika_konfigurasi_belum_lengkap(): void
    {
        config([
            'app.env'                         => 'local',
            'app.debug'                       => true,
            'app.url'                         => 'http://localhost',
            'services.midtrans.server_key'    => '',
            'services.midtrans.client_key'    => '',
            'services.midtrans.is_production' => true,
            'mail.default'                    => 'log',
            'mail.from.address'               => 'hello@example.com',
        ]);

        $this->artisan('production:check')
            ->expectsOutputToContain('Masih ada konfigurasi production yang belum lengkap.')
            ->assertFailed();
    }
}
