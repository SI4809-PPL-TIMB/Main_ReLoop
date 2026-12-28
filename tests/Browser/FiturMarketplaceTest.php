<?php

namespace Tests\Browser;

use App\Models\Category;
use App\Models\Listing;
use App\Models\Offer;
use App\Models\Order;
use Laravel\Dusk\Browser;

class FiturMarketplaceTest extends BlackboxTestCase
{
    // Tabel 34 baris 1 Kategorisasi Positif.
    public function test_pilih_daur_ulang_menuju_mitra(): void
    {
        $this->scenario('T34-01-positif', function (Browser $browser): void {
            $browser->loginAs($this->buyer)->visitReady('/pilih-kategori')
                ->click('label:has(input[value="daur_ulang"])')
                ->waitForText('Lanjut ke Mitra Pengepul')->press('Lanjut ke Mitra Pengepul')
                ->waitForLocation('/pengepul')->ready()->waitForText('UJI Mitra Hijau')->assertSee('UJI Mitra Hijau');
        });
    }

    // Tabel 34 baris 2 Pasang barang Positif.
    public function test_pasang_barang_dan_foto_valid_muncul_di_pencarian(): void
    {
        $category = Category::where('slug', 'perabot')->value('id');
        $this->scenario('T34-02-positif', function (Browser $browser) use ($category): void {
            $browser->loginAs($this->seller)->visitReady('/jual')
                ->attach('#foto-galeri', public_path('assets/demo/barang/kursi-gaming.jpg'))
                ->waitFor('#fotos img')->click('label:has(input[name="category_id"][value="'.$category.'"])')
                ->type('title', 'UJI Kursi Terbit Dusk')->type('description', 'Kursi lokal untuk pengujian black-box.')
                ->type('price', '175000')->click('#next')->waitFor('#kirim')
                ->click('label:has(input[name="condition"][value="baik"])')->click('#kirim')
                ->waitForLocation('/barang-saya')->assertSee('UJI Kursi Terbit Dusk')
                ->visitReady('/cari?q=UJI%20Kursi%20Terbit%20Dusk')->assertSee('UJI Kursi Terbit Dusk');
            $listing = Listing::where('title', 'UJI Kursi Terbit Dusk')->firstOrFail();
            $this->assertSame(Listing::AKTIF, $listing->status);
            $this->assertSame(1, $listing->photos()->count());
        });
    }

    // Tabel 34 baris 2 Pasang barang Negatif.
    public function test_pasang_barang_tanpa_harga_ditolak(): void
    {
        $category = Category::where('slug', 'perabot')->value('id');
        $this->scenario('T34-02-negatif', function (Browser $browser) use ($category): void {
            $browser->loginAs($this->seller)->visitReady('/jual')
                ->attach('#foto-galeri', public_path('assets/demo/barang/kursi-gaming.jpg'))
                ->waitFor('#fotos img')->click('label:has(input[name="category_id"][value="'.$category.'"])')
                ->type('title', 'UJI Tanpa Harga')->type('description', 'Harga sengaja tidak diisi.')
                ->click('#next')->waitForText('Harga wajib diisi.')
                ->assertSee('Harga wajib diisi.')->assertVisible('input[name="price"]')->assertInputValue('price', '');
            $this->assertDatabaseMissing('listings', ['title' => 'UJI Tanpa Harga']);
        });
    }

    // Tabel 34 baris 3 Cari barang Positif: combined query, category and village.
    public function test_pencarian_kata_kategori_dan_wilayah(): void
    {
        $this->item('UJI Kursi Kategori Lain', 110000, ['category_id' => Category::where('slug', 'buku')->value('id')]);
        $this->item('UJI Kursi Wilayah Lain', 120000, ['kelurahan_id' => $this->outsideVillage]);
        $this->scenario('T34-03-positif', function (Browser $browser): void {
            $browser->loginAs($this->buyer)
                ->visitReady('/cari?q=UJI%20Kursi&kategori=perabot&kelurahan_id='.$this->village)
                ->assertSee('UJI Kursi Kayu')->assertDontSee('UJI Kursi Kategori Lain')->assertDontSee('UJI Kursi Wilayah Lain');
        });
    }

    // 5.2 Detail barang Positif: buka detail dari hasil pencarian.
    public function test_buka_detail_barang_dari_hasil_pencarian(): void
    {
        $this->scenario('detail-barang-positif', function (Browser $browser): void {
            $detail = '/barang/'.$this->listing->id;
            $browser->loginAs($this->buyer)->visitReady('/cari?q=UJI%20Kursi%20Kayu')
                ->assertSee('UJI Kursi Kayu')->click('a[href$="'.$detail.'"]')
                ->waitForLocation($detail)->ready()
                ->assertSeeIn('h1', 'UJI Kursi Kayu')
                ->assertSeeIn('section[aria-label="Penjual"]', 'UJI Penjual')
                ->assertPresent('section[aria-label="Penjual"] a[href$="/penjual/'.$this->seller->id.'"]');
        });
    }

    // Tabel 34 baris 4 Chat dan tawar Positif.
    public function test_tawaran_diterima_menjadi_harga_checkout(): void
    {
        $conversation = $this->conversation();
        $this->scenario('T34-04-positif', function (Browser $browser) use ($conversation): void {
            $this->submitOffer($browser, $conversation);
            $browser->waitUntilMissing('[role="dialog"]')->logout()->loginAs($this->seller)
                ->visitReady('/pesan/'.$conversation->id)->press('Terima Rp 80.000')->waitForText('Kamu menerima tawaran ini.')
                ->logout()->loginAs($this->buyer)->visitReady('/barang/'.$this->listing->id.'/checkout')
                ->assertSee('Rp 80.000');
            $this->assertSame('diterima', Offer::firstOrFail()->status);
        });
    }

    // Tabel 34 baris 5 Checkout Negatif.
    public function test_barang_dipesan_pembeli_lain_tidak_dapat_checkout(): void
    {
        $other = $this->account('UJI Pembeli Lain', 'other@dusk.test');
        $this->listing->update(['status' => Listing::DIPESAN]);
        $this->scenario('T34-05-negatif', function (Browser $browser) use ($other): void {
            $browser->loginAs($other)->visitReady('/barang/'.$this->listing->id.'/checkout')
                ->waitForLocation('/barang/'.$this->listing->id)->assertSee('tidak tersedia')->assertMissing('#form-checkout');
            $this->assertDatabaseCount('orders', 0);
        });
    }

    // Tabel 34 tambahan (+): invalid offer must not be stored.
    public function test_tawaran_nol_ditolak(): void
    {
        $conversation = $this->conversation();
        $this->scenario('T34-04-negatif', function (Browser $browser) use ($conversation): void {
            $this->submitOffer($browser, $conversation, '0');
            $browser->waitForText('Tawaran harus')->assertSee('Tawaran harus');
            $this->assertDatabaseCount('offers', 0);
        });
    }

    // Tabel 34 tambahan (+): an unpaid order must not be delivered.
    public function test_pesanan_belum_dibayar_tidak_dapat_diserahkan(): void
    {
        $order = $this->unpaidOrder();
        $this->scenario('T34-06-negatif', function (Browser $browser) use ($order): void {
            $browser->loginAs($this->seller)->visitReady('/pesanan/'.$order->order_number)
                ->waitForText($order->order_number)->assertSee($order->order_number)
                ->assertDontSee('Tandai diserahkan');
            $this->assertSame(Order::STATUS_MENUNGGU_BAYAR, $order->fresh()->status);
        });
    }

    // Tabel 34 tambahan (+): rating before completion is forbidden.
    public function test_rating_sebelum_pesanan_selesai_ditolak(): void
    {
        $order = $this->unpaidOrder();
        $this->scenario('T34-07-negatif', function (Browser $browser) use ($order): void {
            $browser->loginAs($this->buyer)->visitReady('/pesanan/'.$order->order_number.'/ulasan')
                ->assertPathIs('/pesanan/'.$order->order_number)->assertSee('Detail Pesanan')
                ->assertMissing('input[name="rating"]');
            $this->assertDatabaseCount('reviews', 0);
        });
    }

    private function unpaidOrder(): Order
    {
        return Order::create(['order_number' => 'RL-UJI-DUSK', 'listing_id' => $this->listing->id,
            'buyer_id' => $this->buyer->id, 'seller_id' => $this->seller->id,
            'agreed_price' => 100000, 'delivery_method' => 'cod', 'status' => Order::STATUS_MENUNGGU_BAYAR]);
    }
}
