<?php

namespace Tests\Browser\Rizwan;

use Laravel\Dusk\Browser;
use Tests\Browser\BlackboxTestCase;

/**
 * 9.1 Buat order setor (Negatif) — Rizwan:
 * Membuat order dari alamat di luar area layanan mitra
 * -> Opsi Jemput nonaktif, hanya Antar Sendiri yang dapat dipilih.
 */
class Rizwan91OrderSetorNegatifTest extends BlackboxTestCase
{
    public function test_91_order_setor_di_luar_area_layanan_negatif(): void
    {
        $this->buyer->profile->update(['kelurahan_id' => $this->outsideVillage]);

        $this->scenario('rizwan-91-order-setor-negatif', function (Browser $browser): void {
            $browser->loginAs($this->buyer)
                ->visitReady('/pengepul/'.$this->mitra->id.'/setor')
                ->waitFor('#form-setor')
                ->assertSee('di luar area layanan')
                ->assertMissing('input[name="metode"][value="jemput"]')
                ->assertPresent('input[name="metode"][value="antar"]');
        });
    }
}
