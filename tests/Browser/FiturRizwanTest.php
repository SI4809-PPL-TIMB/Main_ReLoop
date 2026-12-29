<?php

namespace Tests\Browser;

use App\Models\Listing;
use App\Models\MitraHarga;
use App\Models\MitraReview;
use App\Models\Order;
use App\Models\OrderSetor;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Laravel\Dusk\Browser;

/**
 * Pengujian Black-box Laravel Dusk khusus fitur milik Rizwan:
 * - 7.1 Checkout dan pembayaran (Positif & Negatif)
 * - 7.2 Kelola pesanan (Positif)
 * - 9.1 Buat order setor (Positif & Negatif)
 * - 9.4 Riwayat dan rating mitra (Positif)
 */
class FiturRizwanTest extends BlackboxTestCase
{
    /**
     * 7.1 Checkout dan pembayaran (Positif):
     * Membayar pesanan melalui Midtrans sandbox -> Pesanan berstatus Dibayar dan barang berstatus Dipesan.
     */
    public function test_71_checkout_dan_pembayaran_midtrans_sandbox_positif(): void
    {
        $this->scenario('rizwan-71-checkout-positif', function (Browser $browser): void {
            $browser->loginAs($this->buyer)
                ->visitReady('/barang/'.$this->listing->id.'/checkout')
                ->click('label:has(input[name="delivery_method"][value="cod"])')
                ->click('#btn-bayar-sekarang');

            $browser->waitUntil('document.body.innerText.includes("Menunggu pembayaran") || window.location.pathname.includes("/pesanan/")', 10);

            $order = Order::where('listing_id', $this->listing->id)->latest('id')->firstOrFail();
            $this->assertSame(Listing::DIPESAN, $this->listing->fresh()->status);

            // Simulasikan callback settlement resmi Midtrans Sandbox ke endpoint webhook
            $serverKey = (string) config('services.midtrans.server_key');
            $grossAmount = (string) ((int) $order->agreed_price).'.00';
            $statusCode = '200';
            $signature = hash('sha512', $order->order_number.$statusCode.$grossAmount.$serverKey);

            $response = Http::post(url('/webhooks/midtrans'), [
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

    /**
     * 7.1 Checkout dan pembayaran (Negatif):
     * Checkout barang yang sedang dipesan pembeli lain -> Sistem menolak checkout.
     */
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

    /**
     * 7.2 Kelola pesanan (Positif):
     * Penjual menandai pesanan diserahkan, lalu pembeli mengonfirmasi penerimaan
     * -> Pesanan berstatus Selesai dan dana dicairkan setelah dipotong komisi.
     */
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
            // 1. Penjual menandai barang sudah diserahkan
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

            // 2. Pembeli mengonfirmasi barang sudah diterima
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

    /**
     * 9.1 Buat order setor (Positif):
     * Membuat order Antar Sendiri dengan data lengkap
     * -> Order terbuat dan harga per kg terkunci saat order dibuat.
     */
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

            // Ubah harga di master mitra, pastikan harga pada order tetap terkunci Rp 3.500
            MitraHarga::where('mitra_id', $this->mitra->id)->update(['harga_per_kg' => 9000]);

            $browser->visitReady('/setor/'.$order->order_number)
                ->waitForText('Rp 3.500')
                ->assertSee('Rp 3.500');
        });
    }

    /**
     * 9.1 Buat order setor (Negatif):
     * Membuat order dari alamat di luar area layanan mitra
     * -> Opsi Jemput nonaktif, hanya Antar Sendiri yang dapat dipilih.
     */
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

    /**
     * 9.4 Riwayat dan rating mitra (Positif):
     * Penyetor memberi rating pada setoran yang sudah selesai
     * -> Rating tersimpan dan tampil di profil mitra.
     */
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
                ->waitForText($orderSetor->order_number)
                ->visitReady('/setor/'.$orderSetor->order_number)
                ->waitForText('Rating Pengepul')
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
