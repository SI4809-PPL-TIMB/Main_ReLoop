<?php

namespace Tests\Browser;

use App\Models\Order;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;

class FiturAdminTest extends BlackboxTestCase
{
    // Tabel 37 baris 2 Dashboard admin Positif.
    public function test_ekspor_csv_mengikuti_rentang_tanggal(): void
    {
        $in = Order::create(['order_number' => 'RL-UJI-IN', 'listing_id' => $this->listing->id,
            'buyer_id' => $this->buyer->id, 'seller_id' => $this->seller->id, 'agreed_price' => 100000,
            'delivery_method' => 'cod', 'status' => Order::STATUS_DIBATALKAN]);
        $in->forceFill(['created_at' => now(), 'updated_at' => now()])->save();
        $out = $in->replicate();
        $out->order_number = 'RL-UJI-OUT';
        $out->created_at = now()->subDays(20);
        $out->updated_at = now()->subDays(20);
        $out->save();
        $this->scenario('T37-02-positif', function (Browser $browser): void {
            $directory = storage_path('app/dusk-downloads/'.Str::uuid());
            mkdir($directory, 0777, true);
            $directory = realpath($directory);
            (new ChromeDevToolsDriver($browser->driver))->execute('Browser.setDownloadBehavior', [
                'behavior' => 'allow', 'downloadPath' => $directory,
            ]);
            $before = glob($directory.'/*.csv') ?: [];
            $browser->loginAs($this->admin)->visitReady('/admin/dashboard?dari='.now()->subDay()->toDateString().'&sampai='.now()->toDateString())
                ->assertSee('Dashboard Admin')->click('[aria-label="Ekspor laporan CSV"]')
                ->waitUsing(15, 100, fn () => count(glob($directory.'/*.csv') ?: []) > count($before), 'CSV tidak terunduh.');
            $files = array_values(array_diff(glob($directory.'/*.csv') ?: [], $before));
            $csv = file_get_contents($files[0]);
            $this->assertStringContainsString('RL-UJI-IN', $csv);
            $this->assertStringNotContainsString('RL-UJI-OUT', $csv);
        });
    }

    // Tabel 37 baris 3 Hak akses Negatif.
    public function test_pengguna_biasa_ditolak_dari_admin(): void
    {
        $this->scenario('T37-03-negatif', function (Browser $browser): void {
            $browser->loginAs($this->buyer)->visitReady('/admin/dashboard')->assertSee('403');
        });
    }

    // Tabel 37 baris 4 Kelola data master Positif: verify the report's promised UI exists.
    public function test_admin_menambah_kategori_daur_ulang(): void
    {
        $this->scenario('T37-04-positif', function (Browser $browser): void {
            $browser->loginAs($this->admin)->visitReady('/profil')
                ->assertPresent('a[href*="/admin/kategori"]')
                ->click('a[href*="/admin/kategori"]')->assertSee('Kategori')
                ->type('name', 'UJI Kategori Dusk')->type('slug', 'uji-kategori-dusk')
                ->select('type', 'daur_ulang')->press('Simpan')
                ->logout()->loginAs($this->buyer)->visitReady('/pengepul')->assertSee('UJI Kategori Dusk');
            $this->assertDatabaseHas('categories', ['slug' => 'uji-kategori-dusk', 'type' => 'daur_ulang']);
        });
    }

    // Tabel 37 tambahan (+): invalid ranges must not export data.
    public function test_dashboard_menolak_tanggal_akhir_sebelum_awal(): void
    {
        $this->scenario('T37-02-negatif', function (Browser $browser): void {
            $browser->loginAs($this->admin)->visitReady('/admin/dashboard')
                ->visitReady('/admin/dashboard?dari=2026-12-17&sampai=2026-12-16')
                ->assertSee('Sampai');
            $this->assertNotEmpty($browser->script('return document.querySelector("[role=alert]")?.innerText || ""')[0]);
        });
    }
}
