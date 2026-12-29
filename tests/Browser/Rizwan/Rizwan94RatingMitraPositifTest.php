<?php

namespace Tests\Browser\Rizwan;

use App\Models\MitraReview;
use App\Models\OrderSetor;
use Laravel\Dusk\Browser;
use Tests\Browser\BlackboxTestCase;

/**
 * 9.4 Riwayat dan rating mitra (Positif) — Rizwan:
 * Penyetor memberi rating pada setoran yang sudah selesai
 * -> Rating tersimpan dan tampil di profil mitra.
 */
class Rizwan94RatingMitraPositifTest extends BlackboxTestCase
{
    public function test_94_riwayat_dan_rating_mitra_positif(): void
    {
        $orderSetor = $this->deposit([
            'berat_aktual' => 5,
            'total_aktual' => 17500,
            'status'       => OrderSetor::STATUS_SELESAI,
            'completed_at' => now(),
        ]);

        $this->scenario('rizwan-94-rating-mitra-positif', function (Browser $browser) use ($orderSetor): void {
            $browser->loginAs($this->buyer)
                ->visitReady('/aktivitas?tab=riwayat&f=setor')
                ->waitForText('Setoran selesai')
                ->assertSee('UJI Mitra Hijau')
                ->visitReady('/setor/'.$orderSetor->order_number)
                ->waitFor('textarea[name="body"]')
                ->scrollIntoView('textarea[name="body"]')
                ->type('textarea[name="body"]', 'Penjemputan cepat dan timbangan jujur.')
                ->press('Kirim Rating')
                ->waitForText('★ 5 / 5');

            $this->assertDatabaseHas('mitra_reviews', [
                'order_setor_id' => $orderSetor->id,
                'mitra_id'       => $this->mitra->id,
                'reviewer_id'    => $this->buyer->id,
                'rating'         => 5,
            ]);
            $this->assertSame(1, MitraReview::where('order_setor_id', $orderSetor->id)->count());

            $browser->visitReady('/pengepul/'.$this->mitra->id)
                ->waitForText('5.0')
                ->assertSee('5.0');
        });
    }
}
