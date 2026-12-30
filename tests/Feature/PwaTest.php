<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_manifest_json_valid_dan_semua_ikon_tersedia(): void
    {
        $manifestPath = public_path('manifest.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertSame('ReLoop', $manifest['short_name'] ?? null);
        $this->assertSame('standalone', $manifest['display'] ?? null);
        $this->assertSame('/', $manifest['start_url'] ?? null);
        $this->assertSame('/', $manifest['scope'] ?? null);
        $this->assertSame('#9be600', $manifest['theme_color'] ?? null);

        $icons = $manifest['icons'] ?? [];
        $this->assertNotEmpty($icons);

        $sizes = array_column($icons, 'sizes');
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);

        foreach ($icons as $icon) {
            $iconFile = public_path(ltrim((string) ($icon['src'] ?? ''), '/'));
            $this->assertFileExists($iconFile);
            $this->assertGreaterThan(0, filesize($iconFile));
        }
    }

    public function test_service_worker_tersedia_dengan_aturan_cache_dan_pengecualian_aman(): void
    {
        $swPath = public_path('sw.js');
        $this->assertFileExists($swPath);

        $sw = (string) file_get_contents($swPath);
        $this->assertStringContainsString("const OFFLINE_URL = '/offline.html';", $sw);
        $this->assertStringContainsString("self.addEventListener('install'", $sw);
        $this->assertStringContainsString("self.addEventListener('activate'", $sw);
        $this->assertStringContainsString("self.addEventListener('fetch'", $sw);
        $this->assertStringContainsString('midtrans.com', $sw);
        $this->assertStringContainsString('/livewire', $sw);
        $this->assertStringContainsString("request.method !== 'GET'", $sw);
        $this->assertStringContainsString("request.mode === 'navigate'", $sw);
    }

    public function test_halaman_offline_fallback_tersedia_dan_memiliki_tombol_coba_lagi(): void
    {
        $offlinePath = public_path('offline.html');
        $this->assertFileExists($offlinePath);

        $html = (string) file_get_contents($offlinePath);
        $this->assertStringContainsString('Offline - ReLoop', $html);
        $this->assertStringContainsString('Koneksi internet terputus', $html);
        $this->assertStringContainsString('id="btn-retry"', $html);
        $this->assertStringContainsString('Coba Lagi', $html);
    }

    public function test_skrip_pwa_mendaftarkan_service_worker_dan_prompt_install(): void
    {
        $pwaJsPath = public_path('js/pwa.js');
        $this->assertFileExists($pwaJsPath);

        $js = (string) file_get_contents($pwaJsPath);
        $this->assertStringContainsString("navigator.serviceWorker.register('/sw.js')", $js);
        $this->assertStringContainsString('beforeinstallprompt', $js);
        $this->assertStringContainsString('appinstalled', $js);
        $this->assertStringContainsString('(display-mode: standalone)', $js);
        $this->assertStringContainsString('window.ReLoopPWA', $js);
    }

    public function test_halaman_aplikasi_memuat_meta_manifest_banner_install_dan_skrip_pwa(): void
    {
        $response = $this->get('/masuk');

        $response->assertOk()
            ->assertSee('<link rel="manifest" href="/manifest.json">', false)
            ->assertSee('<meta name="theme-color" content="#9be600">', false)
            ->assertSee('<link rel="apple-touch-icon" href="/images/icons/icon-192x192.png">', false)
            ->assertSee('data-pwa-install-banner', false)
            ->assertSee('data-pwa-install-trigger', false)
            ->assertSee('data-pwa-install-dismiss', false)
            ->assertSee('<script src="/js/pwa.js" defer></script>', false);
    }
}
