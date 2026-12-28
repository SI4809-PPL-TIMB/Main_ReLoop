<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 8.1 · Menu "Jadi pengepul mitra" membuka info pendaftaran lewat admin. */
class JadiMitraTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_akun_mengarah_ke_halaman_jadi_mitra(): void
    {
        $this->actingAs(User::factory()->create())->get('/profil')
            ->assertOk()->assertSee('Jadi pengepul mitra')->assertSee(route('jadi-mitra'), false);
    }

    public function test_halaman_menampilkan_tombol_email_berisi_data_pengguna(): void
    {
        config(['app.kontak_admin_email' => 'tim@contoh.id']);
        $user = User::factory()->create(['name' => 'Sari Hijau', 'email' => 'sari@contoh.id']);

        $this->actingAs($user)->get('/jadi-mitra')->assertOk()
            ->assertSee('Punya lapak atau bank sampah?')
            ->assertSee('Kirim email ke admin')
            ->assertSee('https://mail.google.com/mail/?view=cm&amp;fs=1&amp;to=tim%40contoh.id', false)
            ->assertSee('mailto:tim@contoh.id?subject='.rawurlencode('Daftar jadi pengepul mitra ReLoop'), false)
            ->assertSee(rawurlencode('Email akun ReLoop: sari@contoh.id'), false);
    }

    public function test_tanpa_email_admin_tombol_disembunyikan(): void
    {
        config(['app.kontak_admin_email' => null]);

        $this->actingAs(User::factory()->create())->get('/jadi-mitra')->assertOk()
            ->assertDontSee('Kirim email ke admin')->assertSee('Kontak admin belum tersedia');
    }

    public function test_tamu_diarahkan_ke_halaman_masuk(): void
    {
        $this->get('/jadi-mitra')->assertRedirect('/masuk');
    }
}
