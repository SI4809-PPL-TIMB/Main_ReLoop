<?php

namespace Tests\Browser;

use App\Models\Category;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\MitraHarga;
use App\Models\MitraPengepul;
use App\Models\OrderSetor;
use App\Models\User;
use App\Models\WilayahKecamatan;
use Database\Seeders\CategorySeeder;
use Database\Seeders\DemoListingPhotos;
use Database\Seeders\WilayahSeeder;
use Facebook\WebDriver\Exception\TimeOutException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Throwable;

abstract class BlackboxTestCase extends DuskTestCase
{
    use DatabaseMigrations;

    protected User $buyer;

    protected User $seller;

    protected User $admin;

    protected User $collector;

    protected MitraPengepul $mitra;

    protected Listing $listing;

    protected Category $plastic;

    protected int $area;

    protected int $village;

    protected int $outsideVillage;

    protected function setUp(): void
    {
        parent::setUp();
        Browser::$waitSeconds = 10;
        Browser::macro('ready', function () {
            return $this->waitUntil('document.readyState === "complete" && document.getAnimations().every(a => a.effect.getTiming().iterations === Infinity || a.playState !== "running")', 10);
        });
        Browser::macro('visitReady', function (string $url) {
            return $this->visit($url)->ready();
        });
        $this->seed([WilayahSeeder::class, CategorySeeder::class]);
        $areas = WilayahKecamatan::with('kelurahan')->orderBy('id')->take(2)->get();
        $this->area = $areas[0]->id;
        $this->village = $areas[0]->kelurahan->first()->id;
        $this->outsideVillage = $areas[1]->kelurahan->first()->id;
        $this->buyer = $this->account('UJI Pembeli', 'buyer@dusk.test');
        $this->seller = $this->account('UJI Penjual', 'seller@dusk.test');
        $this->admin = $this->account('UJI Admin', 'admin@dusk.test', User::ADMIN);
        $this->collector = $this->account('UJI Pengepul', 'collector@dusk.test', User::PENGEPUL);
        $this->plastic = Category::where('slug', 'plastik')->firstOrFail();
        $this->mitra = $this->collector->mitra()->create([
            'nama_usaha' => 'UJI Mitra Hijau', 'telepon' => '081234567890',
            'alamat' => 'Alamat fixture lokal', 'kelurahan_id' => $this->village,
            'layanan_jemput' => true, 'layanan_antar' => true,
        ]);
        $this->mitra->forceFill(['status' => MitraPengepul::TERVERIFIKASI])->save();
        $this->mitra->area()->attach($this->area);
        MitraHarga::create(['mitra_id' => $this->mitra->id, 'category_id' => $this->plastic->id, 'harga_per_kg' => 3500]);
        $this->listing = $this->item('UJI Kursi Kayu', 100000);
    }

    protected function tearDown(): void
    {
        // Do not reuse a previous scenario's auth, service worker, pending poll,
        // autofill or browser state while DatabaseMigrations rebuilds fixtures.
        static::closeAll();
        parent::tearDown();
    }

    protected function account(string $name, string $email, string $role = User::PENGGUNA): User
    {
        $user = User::factory()->create(compact('name', 'email'));
        $user->forceFill(['role' => $role, 'email_verified_at' => now()])->save();
        $user->profile()->updateOrCreate([], ['kelurahan_id' => $this->village, 'patokan' => 'UJI lokasi lokal']);

        return $user;
    }

    protected function item(string $title, int $price, array $attributes = []): Listing
    {
        $listing = Listing::create(array_merge([
            'user_id' => $this->seller->id,
            'category_id' => Category::where('slug', 'perabot')->value('id'),
            'kelurahan_id' => $this->village,
            'title' => $title, 'description' => 'Barang fixture lokal untuk pengujian Bab 7.',
            'price' => $price, 'condition' => 'baik', 'is_negotiable' => true,
            'status' => Listing::AKTIF, 'published_at' => now(),
        ], $attributes));
        DemoListingPhotos::attach($listing, 'kursi-gaming');

        return $listing;
    }

    protected function conversation(): Conversation
    {
        return Conversation::create(['listing_id' => $this->listing->id, 'buyer_id' => $this->buyer->id, 'seller_id' => $this->seller->id]);
    }

    protected function submitOffer(Browser $browser, Conversation $conversation, string $amount = '80000'): void
    {
        $browser->loginAs($this->buyer)->visitReady('/pesan/'.$conversation->id)
            ->waitUntil('typeof window.Livewire?.all === "function" && window.Livewire.all().length > 0')
            ->press('Tawar')->waitFor('[role="dialog"]')->ready()
            ->type('[placeholder="0"]', $amount)->press('Kirim tawaran');
    }

    protected function deposit(array $attributes = []): OrderSetor
    {
        return OrderSetor::create(array_merge([
            'order_number' => OrderSetor::generateOrderNumber(), 'user_id' => $this->buyer->id,
            'mitra_id' => $this->mitra->id, 'category_id' => $this->plastic->id,
            'perkiraan_berat' => 5, 'harga_per_kg' => 3500, 'total_estimasi' => 17500,
            'metode' => OrderSetor::METODE_ANTAR, 'status' => OrderSetor::STATUS_DITERIMA,
        ], $attributes));
    }

    /** Each screenshot is captured from the actual browser, including assertion failures. */
    protected function scenario(string $id, callable $assertions): void
    {
        $this->browse(function (Browser $browser) use ($id, $assertions): void {
            $status = 'Pass';
            $message = '';
            try {
                $browser->logout()->visitReady('/masuk');
                // A real user can dismiss the install banner before using the form.
                // Do this through its visible close control, not by hiding DOM elements.
                if ($browser->script('return sessionStorage.getItem("reloop-pwa-install-dismissed")')[0] !== '1') {
                    try {
                        $browser->waitFor('[data-pwa-install-banner]:not([hidden])', 3)
                            ->click('[data-pwa-install-dismiss]');
                    } catch (TimeOutException) {
                        // No install offer, or the banner was already dismissed in this tab.
                    }
                }
                $assertions($browser);
            } catch (Throwable $error) {
                $status = 'Fail';
                $message = strtok($error->getMessage(), "\n");
                throw $error;
            } finally {
                $browser->screenshot($id);
                $destination = base_path('docs/bukti-12.1/'.$id.'.png');
                if (! is_dir(dirname($destination))) {
                    mkdir(dirname($destination), 0777, true);
                }
                copy(base_path('tests/Browser/screenshots/'.$id.'.png'), $destination);
                file_put_contents(storage_path('logs/blackbox-dusk.jsonl'), json_encode([
                    'id' => $id, 'status' => $status, 'message' => $message,
                    'method' => 'Laravel Dusk', 'environment' => 'local',
                    'url' => $browser->driver->getCurrentURL(), 'executed_at' => now()->toIso8601String(),
                    'evidence' => 'bukti-12.1/'.$id.'.png',
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL, FILE_APPEND);
            }
        });
    }
}
