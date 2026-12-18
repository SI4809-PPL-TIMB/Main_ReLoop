<?php

namespace App\Support;

/**
 * Normalisasi input angka atau format nominal Rupiah (mis. "Rp 50.000", "1.500.000").
 */
final class NominalRupiah
{
    public static function parse(mixed $nilai): ?float
    {
        if ($nilai === null || $nilai === '') {
            return null;
        }

        if (is_int($nilai) || is_float($nilai)) {
            return max(0.0, (float) $nilai);
        }

        return is_string($nilai) ? self::parseString($nilai) : null;
    }

    private static function parseString(string $nilai): ?float
    {
        $bersih = preg_replace('/^[^\d]+/', '', trim($nilai));
        $bersih = self::hilangkanPemisahRibuan($bersih);

        return is_numeric($bersih) ? max(0.0, (float) $bersih) : null;
    }

    private static function hilangkanPemisahRibuan(string $teks): string
    {
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $teks)) {
            return str_replace('.', '', $teks);
        }

        $hanyaAngka = preg_replace('/[^\d.]/', '', $teks);

        return self::adalahSatuPemisahRibuan($hanyaAngka)
            ? str_replace('.', '', $hanyaAngka)
            : $hanyaAngka;
    }

    private static function adalahSatuPemisahRibuan(string $teks): bool
    {
        if (substr_count($teks, '.') !== 1) {
            return false;
        }

        return strlen(substr($teks, strrpos($teks, '.') + 1)) === 3;
    }
}
