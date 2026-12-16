<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Impor seluruh wilayah Indonesia (Kepmendagri 2025, kode tanpa titik) dari CSV "kode,nama".
 * Aman dijalankan ulang: baris yang sudah ada dilewati. Baris seed lama dicocokkan lewat
 * (induk, nama) lalu kodenya diganti dengan kode resmi, jadi id dan relasi profil tetap.
 */
class ImportWilayah extends Command
{
    protected $signature = 'wilayah:impor {file? : Path CSV, default database/data/wilayah.csv}';

    protected $description = 'Impor provinsi, kab/kota, kecamatan, dan desa/kelurahan seluruh Indonesia';

    private const TABEL = ['wilayah_provinsi', 'wilayah_kabupaten', 'wilayah_kecamatan', 'wilayah_kelurahan'];

    private const FK = [1 => 'provinsi_id', 2 => 'kabupaten_id', 3 => 'kecamatan_id'];

    public function handle(): int
    {
        $path = $this->argument('file') ?? database_path('data/wilayah.csv');
        if (! is_file($path)) {
            $this->error("File tidak ditemukan: {$path}");

            return self::FAILURE;
        }

        $level = [[], [], [], []];
        $h = fopen($path, 'r');
        while (($row = fgetcsv($h)) !== false) {
            [$kode, $nama] = $row + [1 => ''];
            $n = substr_count($kode, '.');
            if ($n > 3 || $nama === '') {
                continue;
            }
            $level[$n][] = [str_replace('.', '', $kode), $nama];
        }
        fclose($h);

        $idPerKode = [];
        foreach ($level as $n => $baris) {
            $this->info(self::TABEL[$n].': '.count($baris).' baris');
            $idPerKode = $this->impor($n, $baris, $idPerKode);
        }

        return self::SUCCESS;
    }

    /** @return array<string,int> kode => id untuk level ini, dipakai level di bawahnya */
    private function impor(int $n, array $baris, array $induk): array
    {
        $tabel = self::TABEL[$n];
        $fk = self::FK[$n] ?? null;
        $ada = DB::table($tabel)->pluck('id', 'kode');
        $namaIdx = $this->indeksSeedLama($tabel, $fk, $baris);

        $baru = [];
        $now = now();
        foreach ($baris as [$kode, $nama]) {
            $parentId = $this->idInduk($kode, $n, $induk);
            if ($ada->has($kode) || $parentId === false) {
                continue;
            }
            // seed lama berkode non-resmi: cocokkan lewat (induk, nama), ganti kodenya
            if ($lama = $namaIdx[$parentId.'|'.mb_strtolower($nama)] ?? null) {
                DB::table($tabel)->where('id', $lama->id)->update(['kode' => $kode]);

                continue;
            }
            $baru[] = ($fk ? [$fk => $parentId] : []) + ['nama' => $nama, 'kode' => $kode, 'created_at' => $now, 'updated_at' => $now];
            $baru = $this->simpan($tabel, $baru, 500);
        }
        $this->simpan($tabel, $baru, 1);

        return $n < 3 ? DB::table($tabel)->pluck('id', 'kode')->all() : [];
    }

    /** Tulis $baru per batch supaya memori tetap kecil; kembalikan baris yang belum ditulis. */
    private function simpan(string $tabel, array $baru, int $batas): array
    {
        if (count($baru) < $batas) {
            return $baru;
        }
        DB::table($tabel)->insertOrIgnore($baru);

        return [];
    }

    /** Id induk dari kode resmi: null untuk provinsi (tanpa induk), false bila induknya tidak ada (baris dilewati). */
    private function idInduk(string $kode, int $n, array $induk): int|false|null
    {
        return isset(self::FK[$n]) ? ($induk[$this->kodeInduk($kode, $n)] ?? false) : null;
    }

    /** Baris seed lama (kode di luar CSV) per "induk|nama", untuk dicocokkan lewat nama. Provinsi: kosong. */
    private function indeksSeedLama(string $tabel, ?string $kolomInduk, array $baris): array
    {
        if (! $kolomInduk) {
            return [];
        }
        $resmi = array_flip(array_column($baris, 0));
        $idx = [];
        foreach (DB::table($tabel)->select('id', 'kode', 'nama', $kolomInduk)->cursor() as $lama) {
            if (! isset($resmi[$lama->kode])) {
                $idx[$lama->$kolomInduk.'|'.mb_strtolower($lama->nama)] = $lama;
            }
        }

        return $idx;
    }

    /** Panjang kode resmi: provinsi 2, kab/kota 4, kecamatan 6, desa 10. */
    private function kodeInduk(string $kode, int $n): string
    {
        return substr($kode, 0, [1 => 2, 2 => 4, 3 => 6][$n]);
    }
}
