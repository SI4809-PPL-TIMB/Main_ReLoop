<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;

/**
 * 5.2.2 — Tampil detail satu barang dan kartu penjualnya.
 */
class BarangDetailController extends Controller
{
    public function show(Request $request, Listing $listing): View
    {
        // Draft dan dihapus tidak tayang untuk siapa pun (termasuk pemilik)
        if (in_array($listing->status, [Listing::DRAFT, Listing::DIHAPUS])) {
            abort(404);
        }

        // Muat hanya relasi yang dipakai tampilan (kabupaten/provinsi tidak ditampilkan).
        // Setiap query ke DB remote ~60 ms, jadi relasi yang sama dipakai ulang, bukan diambil lagi.
        $listing->loadMissing(['photos', 'category', 'kelurahan.kecamatan', 'user.profile']);
        $this->muatPenjual($listing);

        // Jarak perkiraan dari profil penjual yang sudah dimuat.
        $profil = $request->user()?->profile;
        $jarak = $this->jarakDerajat2($profil, $listing->user?->profile);
        if ($jarak !== null) {
            $listing->setAttribute('jarak_derajat2', $jarak);
        }

        return view('barang.detail', ['listing' => $listing, 'serupa' => $this->serupa($listing, $profil)]);
    }

    /** Kuadrat jarak derajat (rumus sama dengan Listing::scopeTerdekat); null bila salah satu titik kosong. */
    private function jarakDerajat2(?Profile $pembeli, ?Profile $penjual): ?float
    {
        $titik = [$pembeli?->latitude, $pembeli?->longitude, $penjual?->latitude, $penjual?->longitude];
        if (in_array(null, $titik, true)) {
            return null;
        }
        [$latPembeli, $lngPembeli, $latPenjual, $lngPenjual] = $titik;

        return ($latPenjual - $latPembeli) ** 2 + ($lngPenjual - $lngPembeli) ** 2 * cos(deg2rad($latPembeli)) ** 2;
    }

    /** Profil penjual, memakai kelurahan barang bila sama supaya tidak query ulang. */
    private function muatPenjual(Listing $listing): void
    {
        $penjual = $listing->user?->profile;
        $kelurahan = $listing->kelurahan;
        if ($penjual?->kelurahan()->is($kelurahan)) {
            $penjual->setRelation('kelurahan', $kelurahan);
        } else {
            $penjual?->loadMissing('kelurahan.kecamatan');
        }
    }

    /**
     * Barang serupa: sekategori dulu (maks 6); bila kurang dari 3, ditambah barang terdekat lain sampai 6.
     * Satu query (sekategori diurutkan di depan) menggantikan dua query terpisah dengan hasil yang sama.
     */
    private function serupa(Listing $listing, $profil): Collection
    {
        $kategori = $listing->category_id;
        $query = Listing::aktif()
            ->where('listings.id', '!=', $listing->id)
            ->when($kategori, fn ($q) => $q->orderByRaw('CASE WHEN listings.category_id = ? THEN 0 ELSE 1 END', [$kategori]));
        $hasil = $query->terdekat($profil)->limit(6)->get();

        if ($kategori && $hasil->where('category_id', $kategori)->count() >= 3) {
            $hasil = $hasil->where('category_id', $kategori)->values();
        }

        // Barang milik penjual/kelurahan yang sama memakai relasi yang sudah dimuat.
        $penjual = $listing->user;
        $kelurahan = $listing->kelurahan;
        foreach ($hasil as $s) {
            if ($s->user()->is($penjual)) {
                $s->setRelation('user', $penjual);
            }
            if ($s->kelurahan()->is($kelurahan)) {
                $s->setRelation('kelurahan', $kelurahan);
            }
        }

        return $hasil->loadMissing(['primaryPhoto', 'user.profile', 'kelurahan']);
    }
}

