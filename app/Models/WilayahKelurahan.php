<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WilayahKelurahan extends Model
{
    protected $table = 'wilayah_kelurahan';

    protected $fillable = ['kecamatan_id', 'nama', 'kode'];

    /** "Kelurahan, Kecamatan, Kabupaten, Provinsi" — hanya nama daerah, tidak pernah alamat lengkap (BR-07). */
    public function breadcrumb(): string
    {
        $kec = $this->kecamatan;
        $kab = $kec->kabupaten;

        return implode(', ', [$this->nama, $kec->nama, $kab->nama, $kab->provinsi->nama]);
    }

    /** Daftar bagian hierarki wilayah dari provinsi sampai kelurahan (untuk tampilan breadcrumb). */
    public function hierarkiNama(): array
    {
        $kec = $this->kecamatan;
        $kab = $kec?->kabupaten;
        $prov = $kab?->provinsi;

        return array_values(array_filter([
            $prov?->nama,
            $kab?->nama,
            $kec?->nama,
            $this->nama,
        ]));
    }

    /** Ringkasan info wilayah terpilih untuk halaman pencarian. */
    public function ringkasanFilter(): array
    {
        $hierarki = $this->hierarkiNama();
        $induk = $this->kecamatan?->kabupaten?->nama;

        return [
            'level'      => 'kelurahan',
            'nama'       => $this->nama,
            'induk'      => $induk,
            'label'      => 'Desa/Kel: ' . $this->nama,
            'breadcrumb' => $this->breadcrumb(),
            'pipe'       => implode('|', $hierarki),
        ];
    }

    /** Cari kelurahan berdasarkan ID atau nama dengan relasi hierarki lengkap. */
    public static function cariDenganHierarki(int|string $nilai): ?self
    {
        $query = self::with('kecamatan.kabupaten.provinsi');

        return is_numeric($nilai)
            ? $query->find((int) $nilai)
            : $query->where('nama', 'like', '%' . $nilai . '%')->first();
    }

    /** Rekomendasi kelurahan dengan satu query join untuk dialog cari lokasi. */
    public static function rekomendasiDenganBreadcrumb(int $limit = 10): Collection
    {
        return self::query()
            ->join('wilayah_kecamatan as kec', 'kec.id', '=', 'wilayah_kelurahan.kecamatan_id')
            ->join('wilayah_kabupaten as kab', 'kab.id', '=', 'kec.kabupaten_id')
            ->join('wilayah_provinsi as prov', 'prov.id', '=', 'kab.provinsi_id')
            ->orderBy('wilayah_kelurahan.id')
            ->limit($limit)
            ->get(['wilayah_kelurahan.*', 'kec.nama as kec_nama', 'kab.nama as kab_nama', 'prov.nama as prov_nama'])
            ->each(function (self $kelurahan): void {
                $kelurahan->breadcrumb_pipe = implode('|', [
                    $kelurahan->prov_nama,
                    $kelurahan->kab_nama,
                    $kelurahan->kec_nama,
                    $kelurahan->nama,
                ]);
            });
    }

    public function kecamatan(): BelongsTo
    {
        return $this->belongsTo(WilayahKecamatan::class, 'kecamatan_id');
    }

    public function profiles(): HasMany
    {
        return $this->hasMany(Profile::class, 'kelurahan_id');
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'kelurahan_id');
    }
}
