<?php

namespace Database\Seeders;

use App\Models\WilayahKecamatan;
use App\Models\WilayahKelurahan;

/**
 * Cari wilayah data demo lewat kode kab/kota + nama, bukan kode kecamatan/kelurahan.
 * Kode kecamatan/kelurahan di WilayahSeeder (BPS) beda dengan hasil `wilayah:impor` (Kemendagri),
 * tapi kode kab/kota dan namanya sama, jadi data demo tetap nyambung di dua-duanya.
 */
final class DemoWilayah
{
    public const KAB_BOGOR = '3201';
    public const KOTA_BOGOR = '3271';
    public const KOTA_DEPOK = '3276';

    /** @param array{0:string,1:string} $wilayah [kode kab/kota, nama kecamatan] */
    public static function kecamatan(array $wilayah): ?int
    {
        [$kab, $kec] = $wilayah;

        return WilayahKecamatan::where('nama', $kec)
            ->whereHas('kabupaten', fn ($q) => $q->where('kode', $kab))
            ->value('id');
    }

    /** @param array{0:string,1:string,2:string} $wilayah [kode kab/kota, nama kecamatan, nama kelurahan] */
    public static function kelurahan(array $wilayah): ?int
    {
        [$kab, $kec, $kel] = $wilayah;

        return WilayahKelurahan::where('nama', $kel)
            ->whereHas('kecamatan', fn ($q) => $q->where('nama', $kec)
                ->whereHas('kabupaten', fn ($q) => $q->where('kode', $kab)))
            ->value('id');
    }
}
