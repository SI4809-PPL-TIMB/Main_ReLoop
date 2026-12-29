<?php

namespace Tests\Browser\Rizwan;

use App\Models\Listing;
use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Laravel\Dusk\Browser;
use Tests\Browser\BlackboxTestCase;

/**
 * 7.1 Checkout dan pembayaran (Positif) — Rizwan:
 * Membayar pesanan melalui Midtrans sandbox -> Pesanan berstatus Dibayar dan barang berstatus Dipesan.
 */
class Rizwan71CheckoutPositifTest extends BlackboxTestCase
{
    public function test_71_checkout_dan_pembayaran_midtrans_sandbox_positif(): void
    {
        $this->scenario('rizwan-71-checkout-positif', function (Browser $browser): void {
            $browser->loginAs($this->buyer)
                ->visitReady('/barang/'.$this->listing->id.'/checkout')
                ->click('label:has(input[name="delivery_method"][value="cod"])')
                ->click('#btn-bayar-sekarang')
                ->waitFor('iframe[src*="midtrans"]', 15);

            $order = Order::where('listing_id', $this->listing->id)->latest('id')->firstOrFail();
            $this->assertSame(Listing::DIPESAN, $this->listing->fresh()->status);

            $serverKey = (string) config('services.midtrans.server_key');
            $grossAmount = (string) ((int) $order->agreed_price).'.00';
            $statusCode = '200';
            $signature = hash('sha512', $order->order_number.$statusCode.$grossAmount.$serverKey);

            $response = Http::post(route('midtrans.webhook'), [
                'order_id'           => $order->order_number,
                'status_code'        => $statusCode,
                'gross_amount'       => $grossAmount,
                'signature_key'      => $signature,
                'transaction_status' => 'settlement',
                'fraud_status'       => 'accept',
                'payment_type'       => 'bank_transfer',
                'transaction_id'     => 'dusk-tx-'.time(),
                'va_numbers'         => [['bank' => 'bca', 'va_number' => '1234567890']],
            ]);

            $this->assertTrue($response->successful());
            $this->assertSame(Order::STATUS_DIBAYAR, $order->fresh()->status);
            $this->assertSame(Listing::DIPESAN, $this->listing->fresh()->status);

            $browser->visitReady('/pesanan/'.$order->order_number)
                ->waitForText('Dibayar')
                ->assertSee('Dibayar');
        });
    }
}
