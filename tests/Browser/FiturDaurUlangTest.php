<?php

namespace Tests\Browser;

use App\Models\MitraHarga;
use App\Models\MitraPengepul;
use App\Models\OrderSetor;
use Laravel\Dusk\Browser;

class FiturDaurUlangTest extends BlackboxTestCase
{
    // Tabel 35 baris 1 Mitra pengepul Positif.
    public function test_admin_memverifikasi_mitra_dan_mitra_dapat_dicari(): void
    {
        $this->mitra->forceFill(['status' => MitraPengepul::MENUNGGU])->save();
        $this->scenario('T35-01-positif', function (Browser $browser): void {
            $browser->loginAs($this->admin)->visitReady('/admin/mitra/'.$this->mitra->id)
                ->press('Verifikasi')->waitForText('Terverifikasi')->assertSee('Terverifikasi')
                ->logout()->loginAs($this->buyer)->visitReady('/pengepul')->assertSee('UJI Mitra Hijau');
            $this->assertSame(MitraPengepul::TERVERIFIKASI, $this->mitra->fresh()->status);
        });
    }

    // Tabel 35 baris 2 Cari mitra Positif.
    public function test_cari_mitra_menurut_wilayah_dan_jenis(): void
    {
        $other = $this->account('UJI Pengepul Lain', 'collector2@dusk.test', 'pengepul');
        $unverified = $other->mitra()->create(['nama_usaha' => 'UJI Mitra Belum Disetujui', 'telepon' => '081234567891', 'alamat' => 'Fixture lokal', 'kelurahan_id' => $this->village]);
        $this->scenario('T35-02-positif', function (Browser $browser): void {
            $browser->loginAs($this->buyer)->visitReady('/pengepul?kecamatan_id='.$this->area.'&jenis=plastik')
                ->assertSee('UJI Mitra Hijau')->assertSee('Rp 3.500')->assertDontSee('UJI Mitra Belum Disetujui');
        });
    }

    // Tabel 35 baris 3 Order setor Negatif.
    public function test_di_luar_area_hanya_bisa_antar_sendiri(): void
    {
        $this->buyer->profile->update(['kelurahan_id' => $this->outsideVillage]);
        $this->scenario('T35-03-negatif', function (Browser $browser): void {
            $browser->loginAs($this->buyer)->visitReady('/pengepul/'.$this->mitra->id.'/setor')
                ->assertSee('di luar area layanan')->assertMissing('input[name="metode"][value="jemput"]')
                ->assertPresent('input[name="metode"][value="antar"]');
        });
    }

    // Tabel 35 baris 4 Proses setor Positif.
    public function test_berat_aktual_memakai_harga_terkunci(): void
    {
        $order = $this->deposit();
        MitraHarga::where('mitra_id', $this->mitra->id)->update(['harga_per_kg' => 12000]);
        $this->scenario('T35-04-positif', function (Browser $browser) use ($order): void {
            $browser->loginAs($this->collector)->visitReady('/mitra/order-setor/'.$order->order_number)
                ->type('#input-berat-aktual', '2.5')->waitForText('Rp 8.750');
            $browser->script('document.querySelector("#sec-timbang button[type=submit]").scrollIntoView({block:"center",behavior:"instant"})');
            $browser->press('Simpan Timbangan & Hitung Bayar')->waitForText('Ditimbang')->assertSee('Rp 8.750');
            $this->assertSame(OrderSetor::STATUS_DITIMBANG, $order->fresh()->status);
            $this->assertEquals(8750, $order->fresh()->total_aktual);
        });
    }

    // Tabel 35 tambahan (+): invalid weight is rejected before saving.
    public function test_berat_aktual_nol_tidak_dapat_disimpan(): void
    {
        $order = $this->deposit();
        $this->scenario('T35-04-negatif', function (Browser $browser) use ($order): void {
            $browser->loginAs($this->collector)->visitReady('/mitra/order-setor/'.$order->order_number)
                ->type('#input-berat-aktual', '0')
                ->scrollIntoView('form[wire\\:submit="simpanTimbang"] button[type="submit"]')
                ->press('Simpan Timbangan & Hitung Bayar');
            $this->assertFalse($browser->script('return document.querySelector("#input-berat-aktual").checkValidity()')[0]);
            $this->assertSame(OrderSetor::STATUS_DITERIMA, $order->fresh()->status);
            $this->assertNull($order->fresh()->berat_aktual);
        });
    }
}
