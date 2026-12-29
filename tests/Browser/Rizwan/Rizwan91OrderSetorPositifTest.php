<?php

namespace Tests\Browser\Rizwan;

use App\Models\MitraHarga;
use App\Models\OrderSetor;
use Laravel\Dusk\Browser;
use Tests\Browser\BlackboxTestCase;

/**
 * 9.1 Buat order setor (Positif) — Rizwan:
 * Membuat order Antar Sendiri dengan data lengkap
 * -> Order terbuat dan harga per kg terkunci saat order dibuat.
 */
class Rizwan91OrderSetorPositifTest extends BlackboxTestCase
{
    public function test_91_buat_order_setor_antar_sendiri_positif(): void
    {
        $this->scenario('rizwan-91-order-setor-positif', function (Browser $browser): void {
            $browser->loginAs($this->buyer)
                ->visitReady('/pengepul/'.$this->mitra->id.'/setor')
                ->waitFor('#form-setor')
                ->type('#berat', '5')
                ->click('label:has(input[name="metode"][value="antar"])')
                ->press('Kirim Order Setoran')
                ->waitUntil('window.location.pathname.startsWith("/setor/")', 10)
                ->ready();

            $order = OrderSetor::where('user_id', $this->buyer->id)->latest('id')->firstOrFail();
            $this->assertSame(OrderSetor::METODE_ANTAR, $order->metode);
            $this->assertSame(3500, $order->harga_per_kg);
            $this->assertSame(OrderSetor::STATUS_MENUNGGU, $order->status);

            MitraHarga::where('mitra_id', $this->mitra->id)->update(['harga_per_kg' => 9000]);

            $browser->visitReady('/setor/'.$order->order_number)
                ->waitForText('Rp 3.500')
                ->assertSee('Rp 3.500');
        });
    }
}
