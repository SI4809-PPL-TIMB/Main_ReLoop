<?php

namespace Tests\Browser\Support;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Explicit artifact command, excluded from the default *Test.php suite.
 * Renders actual responses produced by BlackboxStreakTest; it does not simulate
 * time in the Dusk application server or claim another browser end-to-end pass.
 */
class StreakEvidenceRenderer extends DuskTestCase
{
    public function test_render_respons_phpunit_yang_sudah_lulus(): void
    {
        $ids = ['T36-01-positif', 'T36-01-negatif', 'T36-01-tambahan-7hari', 'T36-01-tambahan-duplikat', 'T36-02-tambahan-tetap'];
        $this->browse(function (Browser $browser) use ($ids): void {
            $browser->resize(600, 2400);
            $cdp = new ChromeDevToolsDriver($browser->driver);
            $cdp->execute('Emulation.setScriptExecutionDisabled', ['value' => true]);
            try {
                foreach ($ids as $id) {
                    $source = storage_path('app/blackbox-phpunit/'.$id.'.html');
                    $this->assertFileExists($source, 'Jalankan BlackboxStreakTest terlebih dahulu.');
                    $rendered = storage_path('app/blackbox-phpunit/'.$id.'-render.html');
                    file_put_contents($rendered, str_replace('<head>', '<head><base href="'.rtrim(config('app.url'), '/').'/">', file_get_contents($source)));
                    $browser->driver->get('file:///'.str_replace('\\', '/', $rendered));
                    $this->assertStringContainsString('Streak', $browser->driver->getPageSource());
                    usleep(350000); // Let the static response's short CSS entrance animation finish.
                    $browser->screenshot($id);
                    copy(base_path('tests/Browser/screenshots/'.$id.'.png'), base_path('docs/bukti-12.1/'.$id.'.png'));
                }
            } finally {
                $cdp->execute('Emulation.setScriptExecutionDisabled', ['value' => false]);
            }
        });
    }
}
