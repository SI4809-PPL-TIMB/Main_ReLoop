<?php

namespace Tests\Browser;

use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;

class FiturUmumTest extends BlackboxTestCase
{
    // Tabel 33 baris 1 Registrasi Negatif.
    public function test_registrasi_email_yang_sudah_terdaftar(): void
    {
        $this->scenario('T33-01-negatif', function (Browser $browser): void {
            $browser->visitReady('/daftar')->type('name', 'UJI Duplikat')->type('identifier', $this->buyer->email)
                ->type('password', 'password')->check('terms')->press('Lanjut')
                ->waitForText('sudah terdaftar')->assertSee('sudah terdaftar');
            $this->assertDatabaseMissing('users', ['name' => 'UJI Duplikat']);
        });
    }

    // Tabel 33 baris 1 Registrasi Positif.
    public function test_registrasi_data_lengkap_dan_otp_benar(): void
    {
        $this->scenario('T33-01-positif', function (Browser $browser): void {
            $email = 'uji-daftar@dusk.test';

            $browser->visitReady('/daftar')
                ->type('name', 'UJI Pendaftar')->type('identifier', $email)
                ->type('password', 'password')->check('terms')->press('Lanjut')
                ->waitForLocation('/verifikasi');

            $user = User::where('email', $email)->firstOrFail();
            foreach (str_split($this->kodeOtpDariSesi($user->id)) as $i => $digit) {
                $browser->type('[aria-label="Digit '.($i + 1).'"]', $digit);
            }

            $browser->waitUntilEnabled('#lanjut')->click('#lanjut')->waitForLocation('/lokasi');

            $this->assertNotNull($user->fresh()->email_verified_at);
        });
    }

    // Tabel 33 baris 2 Login Positif: submit form, not loginAs.
    public function test_login_email_dan_sandi_valid(): void
    {
        $this->scenario('T33-02-positif', function (Browser $browser): void {
            $browser->visitReady('/masuk')->type('identifier', $this->buyer->email)->type('password', 'password')
                ->press('Masuk')->waitForLocation('/profil')->assertSee('UJI Pembeli');
        });
    }

    // Tabel 33 baris 2 Login Negatif.
    public function test_login_sandi_salah_ditolak(): void
    {
        $this->scenario('T33-02-negatif', function (Browser $browser): void {
            $browser->visitReady('/masuk')->type('identifier', $this->buyer->email)->type('password', 'sandi-salah')
                ->press('Masuk')->waitForText('Email atau kata sandi salah.')->assertPathIs('/masuk')
                ->assertInputValue('password', '');
        });
    }

    // Tabel 33 baris 3 Notifikasi Positif.
    public function test_tawaran_baru_menambah_notifikasi_penjual(): void
    {
        $conversation = $this->conversation();
        $this->scenario('T33-03-positif', function (Browser $browser) use ($conversation): void {
            $this->assertSame(0, $this->seller->unreadNotifications()->count());
            $this->submitOffer($browser, $conversation);
            $browser->waitUntilMissing('[role="dialog"]')->logout()->loginAs($this->seller)
                ->visitReady('/beranda')->waitFor('[data-testid="notification-badge"]')
                ->assertSeeIn('[data-testid="notification-badge"]', '1')->visitReady('/notifikasi')->assertSee('Tawaran baru masuk');
            $this->assertSame(1, $this->seller->unreadNotifications()->count());
        });
    }

    // Tabel 33 tambahan (+): notifikasi pengguna lain tidak boleh terbuka.
    public function test_notifikasi_pengguna_lain_ditolak(): void
    {
        $id = (string) Str::uuid();
        $this->buyer->notifications()->create(['id' => $id, 'type' => 'App\\Notifications\\AppNotification', 'data' => ['title' => 'UJI privat', 'message' => 'Fixture lokal']]);
        $this->scenario('T33-03-negatif', function (Browser $browser) use ($id): void {
            $browser->loginAs($this->seller)->visitReady('/notifikasi/'.$id.'/buka')->assertSee('403')->assertDontSee('UJI privat');
            $this->assertNull($this->buyer->notifications()->findOrFail($id)->read_at);
        });
    }

    /** OTP hanya ada di session server; ambil dari file session milik user ini. */
    private function kodeOtpDariSesi(int $userId): string
    {
        foreach (glob(storage_path('framework/sessions/*')) as $file) {
            $isi = file_get_contents($file);
            if (str_contains($isi, 'pending_user_id";i:'.$userId.';')
                && preg_match('/otp_code";s:5:"(\d{5})"/', $isi, $m)) {
                return $m[1];
            }
        }
        $this->fail('OTP tidak ditemukan di session.');
    }
}
