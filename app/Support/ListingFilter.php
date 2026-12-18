<?php

namespace App\Support;

use App\Models\Listing;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pembangun query pencarian, filter (kategori, harga, wilayah), dan pengurutan jarak Listing.
 */
final class ListingFilter
{
    private const RELASI_WILAYAH = [
        'kelurahan' => 'kelurahan',
        'kecamatan' => 'kelurahan.kecamatan',
        'kabupaten' => 'kelurahan.kecamatan.kabupaten',
        'provinsi'  => 'kelurahan.kecamatan.kabupaten.provinsi',
    ];

    public static function cari(Builder $query, ?string $keyword): Builder
    {
        $query->where('listings.status', Listing::AKTIF);

        $kata = trim((string) $keyword);
        if ($kata === '') {
            return $query;
        }

        $pola = '%' . addcslashes($kata, '%_\\') . '%';

        return $query->where(fn (Builder $q) => $q
            ->where('listings.title', 'like', $pola)
            ->orWhere('listings.description', 'like', $pola));
    }

    public static function kategori(Builder $query, mixed $kategori): Builder
    {
        if (empty($kategori)) {
            return $query;
        }

        if (is_numeric($kategori)) {
            return $query->where('listings.category_id', (int) $kategori);
        }

        return $query->whereHas('category', fn (Builder $q) => $q->where('slug', $kategori));
    }

    public static function harga(Builder $query, mixed $min = null, mixed $max = null): Builder
    {
        $minVal = NominalRupiah::parse($min);
        $maxVal = NominalRupiah::parse($max);

        if ($minVal !== null && $maxVal !== null) {
            return $query->whereBetween('listings.price', [min($minVal, $maxVal), max($minVal, $maxVal)]);
        }

        if ($minVal !== null) {
            return $query->where('listings.price', '>=', $minVal);
        }

        if ($maxVal !== null) {
            return $query->where('listings.price', '<=', $maxVal);
        }

        return $query;
    }

    public static function wilayah(Builder $query, array|int|string|null $wilayah = null, mixed ...$tingkat): Builder
    {
        $peta = self::normalisasiPetaWilayah($wilayah, $tingkat);

        foreach (self::RELASI_WILAYAH as $kunci => $relasi) {
            if (! empty($peta[$kunci])) {
                self::terapkanFilterRelasiWilayah($query, $relasi, $peta[$kunci]);
            }
        }

        return $query;
    }

    public static function terdekat(Builder $query, Profile|User|null $lokasi = null): Builder
    {
        $profile = $lokasi instanceof User ? $lokasi->profile : $lokasi;

        self::tambahkanJoinLokasi($query);
        self::urutkanBerdasarkanKoordinat($query, $profile);
        self::urutkanBerdasarkanWilayah($query, $profile);

        return $query->orderByDesc('listings.published_at')->orderByDesc('listings.id');
    }

    private const ALIAS_WILAYAH = [
        'provinsi'  => ['provinsi_id', 'provinsi'],
        'kabupaten' => ['kabupaten_id', 'kabupaten', 'kota'],
        'kecamatan' => ['kecamatan_id', 'kecamatan'],
        'kelurahan' => ['kelurahan_id', 'kelurahan', 'desa'],
    ];

    private static function normalisasiPetaWilayah(array|int|string|null $wilayah, array $tingkat): array
    {
        if (is_array($wilayah)) {
            $hasil = [];
            foreach (self::ALIAS_WILAYAH as $kunci => $daftarAlias) {
                $hasil[$kunci] = self::ambilNilaiPertama($wilayah, $daftarAlias);
            }
            return $hasil;
        }

        return [
            'provinsi'  => $wilayah,
            'kabupaten' => $tingkat[0] ?? null,
            'kecamatan' => $tingkat[1] ?? null,
            'kelurahan' => $tingkat[2] ?? null,
        ];
    }

    private static function ambilNilaiPertama(array $sumber, array $daftarKunci): mixed
    {
        foreach ($daftarKunci as $kunci) {
            if (array_key_exists($kunci, $sumber) && $sumber[$kunci] !== null) {
                return $sumber[$kunci];
            }
        }

        return null;
    }

    private static function terapkanFilterRelasiWilayah(Builder $query, string $relasi, mixed $nilai): void
    {
        $query->whereHas($relasi, function (Builder $q) use ($nilai) {
            if (is_numeric($nilai)) {
                $q->where('id', (int) $nilai);
            } else {
                $q->where('nama', 'like', '%' . $nilai . '%');
            }
        });
    }

    private static function tambahkanJoinLokasi(Builder $query): void
    {
        $query->select('listings.*')
            ->leftJoin('profiles as penjual', 'penjual.user_id', '=', 'listings.user_id')
            ->leftJoin('wilayah_kelurahan as lok_kel', 'lok_kel.id', '=', 'listings.kelurahan_id')
            ->leftJoin('wilayah_kecamatan as lok_kec', 'lok_kec.id', '=', 'lok_kel.kecamatan_id');
    }

    private static function urutkanBerdasarkanKoordinat(Builder $query, ?Profile $profile): void
    {
        if ($profile?->latitude === null || $profile->longitude === null) {
            return;
        }

        $lat = $profile->latitude;
        $lng = $profile->longitude;
        $skala = cos(deg2rad($lat)) ** 2;

        $query->selectRaw(
            'CASE WHEN penjual.latitude IS NULL OR penjual.longitude IS NULL THEN NULL'
            . ' ELSE (penjual.latitude - ?) * (penjual.latitude - ?) + (penjual.longitude - ?) * (penjual.longitude - ?) * ? END as jarak_derajat2',
            [$lat, $lat, $lng, $lng, $skala]
        )
            ->orderByRaw('CASE WHEN penjual.latitude IS NULL OR penjual.longitude IS NULL THEN 1 ELSE 0 END')
            ->orderBy('jarak_derajat2');
    }

    private static function urutkanBerdasarkanWilayah(Builder $query, ?Profile $profile): void
    {
        $kelurahan = $profile?->kelurahan;
        if (! $kelurahan) {
            return;
        }

        $query->orderByRaw(
            'CASE WHEN listings.kelurahan_id = ? THEN 0 WHEN lok_kel.kecamatan_id = ? THEN 1 WHEN lok_kec.kabupaten_id = ? THEN 2 ELSE 3 END',
            [$kelurahan->id, $kelurahan->kecamatan_id, $kelurahan->kecamatan?->kabupaten_id]
        );
    }
}
