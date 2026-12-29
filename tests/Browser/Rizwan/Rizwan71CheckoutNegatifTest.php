<?php

namespace Tests\Browser\Rizwan;

use App\Models\Listing;
use Laravel\Dusk\Browser;
use Tests\Browser\BlackboxTestCase;

/**
 * 7.1 Checkout dan pembayaran (Negatif) — Rizwan:
 * Checkout barang yang sedang dipesan pembeli lain -> Sistem menolak checkout.
 */
class Rizwan71CheckoutNegatifTest extends BlackboxTestCase
{
    public function test_71_checkout_barang_dipesan_pembeli_lain_negatif(): void
    {
        $otherBuyer = $this->account('UJI Pembeli Lain', 'other-rizwan@dusk.test');
        $this->listing->update(['status' => Listing::DIPESAN]);

        $this->scenario('rizwan-71-checkout-negatif', function (Browser $browser) use ($otherBuyer): void {
            $browser->loginAs($otherBuyer)
                ->visitReady('/barang/'.$this->listing->id.'/checkout')
                ->waitForLocation('/barang/'.$this->listing->id)
                ->assertSee('tidak tersedia')
                ->assertMissing('#form-checkout');

            $this->assertDatabaseCount('orders', 0);
        });
    }
}
