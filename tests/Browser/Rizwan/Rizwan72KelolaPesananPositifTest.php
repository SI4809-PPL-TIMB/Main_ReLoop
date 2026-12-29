<?php

namespace Tests\Browser\Rizwan;

use App\Models\Listing;
use App\Models\Order;
use App\Models\Payment;
use Laravel\Dusk\Browser;
use Tests\Browser\BlackboxTestCase;

/**
 * 7.2 Kelola pesanan (Positif) — Rizwan:
 * Penjual menandai pesanan diserahkan, lalu pembeli mengonfirmasi penerimaan
 * -> Pesanan berstatus Selesai dan dana dicairkan setelah dipotong komisi.
 */
class Rizwan72KelolaPesananPositifTest extends BlackboxTestCase
{
    public function test_72_kelola_pesanan_serah_terima_selesai_positif(): void
    {
        $order = Order::create([
            'order_number'    => 'RL-DUSK-72-POS',
            'listing_id'      => $this->listing->id,
            'buyer_id'        => $this->buyer->id,
            'seller_id'       => $this->seller->id,
            'agreed_price'    => 100000,
            'delivery_method' => Order::DELIVERY_COD,
            'status'          => Order::STATUS_DIBAYAR,
        ]);
        Payment::create([
            'order_id'     => $order->id,
            'amount'       => 100000,
            'platform_fee' => 3000,
            'status'       => Payment::STATUS_BERHASIL,
            'paid_at'      => now(),
        ]);
        $this->listing->update(['status' => Listing::DIPESAN]);

        $this->scenario('rizwan-72-kelola-pesanan-positif', function (Browser $browser) use ($order): void {
            $browser->loginAs($this->seller)
                ->visitReady('/pesanan/'.$order->order_number)
                ->waitForText('Tandai sudah diserahkan')
                ->press('Tandai sudah diserahkan')
                ->waitFor('#modal-serah[open]')
                ->within('#modal-serah', function (Browser $modal): void {
                    $modal->press('Sudah');
                })
                ->waitForText('Diserahkan penjual');

            $this->assertSame(Order::STATUS_DISERAHKAN, $order->fresh()->status);

            $browser->logout()->loginAs($this->buyer)
                ->visitReady('/pesanan/'.$order->order_number)
                ->waitForText('Barang sudah diterima')
                ->press('Barang sudah diterima')
                ->waitFor('#modal-konfirmasi[open]')
                ->within('#modal-konfirmasi', function (Browser $modal): void {
                    $modal->press('Ya, sudah diterima');
                })
                ->waitForText('Selesai')
                ->assertSee('Selesai')
                ->assertSee('Rp 97.000');

            $this->assertSame(Order::STATUS_SELESAI, $order->fresh()->status);
            $this->assertSame(Listing::TERJUAL, $this->listing->fresh()->status);
        });
    }
}
