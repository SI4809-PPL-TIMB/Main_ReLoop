<?php

namespace Database\Seeders;

use App\Models\WilayahKabupaten;
use App\Models\WilayahKecamatan;
use App\Models\WilayahKelurahan;
use App\Models\WilayahProvinsi;
use Illuminate\Database\Seeder;

/**
 * Seeder wilayah Jawa Barat — minimal Kab./Kota Bogor dan Depok
 * sesuai acceptance criteria PPLTIMB-31.
 *
 * Data kode BPS mengikuti BPS 2024.
 */
class WilayahSeeder extends Seeder
{
    public function run(): void
    {
        // Sudah ada wilayah lengkap dari `wilayah:impor` (kode Kemendagri, mis. Beji = 327606):
        // jangan tambah wilayah berkode BPS yang jadi dobel.
        if (WilayahKecamatan::where('kode', '327606')->exists()) {
            $this->command?->info('Lewati WilayahSeeder: wilayah sudah diimpor.');

            return;
        }

        // -------------------------
        // Provinsi Jawa Barat
        // -------------------------
        $jabar = WilayahProvinsi::updateOrCreate(['kode' => '32'], [
            'nama' => 'Jawa Barat',
            'kode' => '32',
        ]);

        // -------------------------
        // Kabupaten Bogor
        // -------------------------
        $kabBogor = WilayahKabupaten::updateOrCreate(['kode' => '3201'], [
            'provinsi_id' => $jabar->id,
            'nama'        => 'Kabupaten Bogor',
            'kode'        => '3201',
        ]);

        $kecCibinong = WilayahKecamatan::updateOrCreate(['kode' => '3201010'], [
            'kabupaten_id' => $kabBogor->id,
            'nama'         => 'Cibinong',
            'kode'         => '3201010',
        ]);
        $kelCibinong = [
            ['nama' => 'Cibinong',      'kode' => '3201010001'],
            ['nama' => 'Nanggewer',     'kode' => '3201010002'],
            ['nama' => 'Nanggewer Mekar','kode'=> '3201010003'],
            ['nama' => 'Karadenan',     'kode' => '3201010004'],
            ['nama' => 'Harapan Jaya',  'kode' => '3201010005'],
        ];
        $this->simpanKelurahan($kecCibinong, $kelCibinong);

        $kecBogorTimur = WilayahKecamatan::updateOrCreate(['kode' => '3201020'], [
            'kabupaten_id' => $kabBogor->id,
            'nama'         => 'Bogor Timur',
            'kode'         => '3201020',
        ]);
        $kelBogorTimur = [
            ['nama' => 'Katulampa',     'kode' => '3201020001'],
            ['nama' => 'Baranangsiang', 'kode' => '3201020002'],
            ['nama' => 'Sindangsari',   'kode' => '3201020003'],
        ];
        $this->simpanKelurahan($kecBogorTimur, $kelBogorTimur);

        $kecLeuwiliang = WilayahKecamatan::updateOrCreate(['kode' => '3201030'], [
            'kabupaten_id' => $kabBogor->id,
            'nama'         => 'Leuwiliang',
            'kode'         => '3201030',
        ]);
        $kelLeuwiliang = [
            ['nama' => 'Leuwiliang',    'kode' => '3201030001'],
            ['nama' => 'Barengkok',     'kode' => '3201030002'],
            ['nama' => 'Karehkel',      'kode' => '3201030003'],
        ];
        $this->simpanKelurahan($kecLeuwiliang, $kelLeuwiliang);

        // -------------------------
        // Kota Bogor
        // -------------------------
        $kotaBogor = WilayahKabupaten::updateOrCreate(['kode' => '3271'], [
            'provinsi_id' => $jabar->id,
            'nama'        => 'Kota Bogor',
            'kode'        => '3271',
        ]);

        $kecBogorTengah = WilayahKecamatan::updateOrCreate(['kode' => '3271010'], [
            'kabupaten_id' => $kotaBogor->id,
            'nama'         => 'Bogor Tengah',
            'kode'         => '3271010',
        ]);
        $kelBogorTengah = [
            ['nama' => 'Paledang',       'kode' => '3271010001'],
            ['nama' => 'Pabaton',        'kode' => '3271010002'],
            ['nama' => 'Sempur',         'kode' => '3271010003'],
            ['nama' => 'Cibogor',        'kode' => '3271010004'],
            ['nama' => 'Gudang',         'kode' => '3271010005'],
            ['nama' => 'Ciwaringin',     'kode' => '3271010006'],
        ];
        $this->simpanKelurahan($kecBogorTengah, $kelBogorTengah);

        $kecBogorSelatan = WilayahKecamatan::updateOrCreate(['kode' => '3271020'], [
            'kabupaten_id' => $kotaBogor->id,
            'nama'         => 'Bogor Selatan',
            'kode'         => '3271020',
        ]);
        $kelBogorSelatan = [
            ['nama' => 'Batutulis',      'kode' => '3271020001'],
            ['nama' => 'Empang',         'kode' => '3271020002'],
            ['nama' => 'Lawang Gintung', 'kode' => '3271020003'],
            ['nama' => 'Bondongan',      'kode' => '3271020004'],
            ['nama' => 'Muarasari',      'kode' => '3271020005'],
        ];
        $this->simpanKelurahan($kecBogorSelatan, $kelBogorSelatan);

        $kecBogorUtara = WilayahKecamatan::updateOrCreate(['kode' => '3271030'], [
            'kabupaten_id' => $kotaBogor->id,
            'nama'         => 'Bogor Utara',
            'kode'         => '3271030',
        ]);
        $kelBogorUtara = [
            ['nama' => 'Tanah Baru',     'kode' => '3271030001'],
            ['nama' => 'Cibuluh',        'kode' => '3271030002'],
            ['nama' => 'Kedung Halang',  'kode' => '3271030003'],
            ['nama' => 'Tegal Gundil',   'kode' => '3271030004'],
        ];
        $this->simpanKelurahan($kecBogorUtara, $kelBogorUtara);

        // -------------------------
        // Kota Depok
        // -------------------------
        $kotaDepok = WilayahKabupaten::updateOrCreate(['kode' => '3276'], [
            'provinsi_id' => $jabar->id,
            'nama'        => 'Kota Depok',
            'kode'        => '3276',
        ]);

        $kecBeji = WilayahKecamatan::updateOrCreate(['kode' => '3276010'], [
            'kabupaten_id' => $kotaDepok->id,
            'nama'         => 'Beji',
            'kode'         => '3276010',
        ]);
        $kelBeji = [
            ['nama' => 'Beji',           'kode' => '3276010001'],
            ['nama' => 'Beji Timur',     'kode' => '3276010002'],
            ['nama' => 'Pondok Cina',    'kode' => '3276010003'],
            ['nama' => 'Kukusan',        'kode' => '3276010004'],
            ['nama' => 'Tanah Baru',     'kode' => '3276010005'],
            ['nama' => 'Kemiri Muka',    'kode' => '3276010006'],
        ];
        $this->simpanKelurahan($kecBeji, $kelBeji);

        $kecSukmajaya = WilayahKecamatan::updateOrCreate(['kode' => '3276020'], [
            'kabupaten_id' => $kotaDepok->id,
            'nama'         => 'Sukmajaya',
            'kode'         => '3276020',
        ]);
        $kelSukmajaya = [
            ['nama' => 'Sukmajaya',      'kode' => '3276020001'],
            ['nama' => 'Mekarjaya',      'kode' => '3276020002'],
            ['nama' => 'Abadijaya',      'kode' => '3276020003'],
            ['nama' => 'Tirtajaya',      'kode' => '3276020004'],
            ['nama' => 'Bakti Jaya',     'kode' => '3276020005'],
            ['nama' => 'Cisalak',        'kode' => '3276020006'],
        ];
        $this->simpanKelurahan($kecSukmajaya, $kelSukmajaya);

        $kecDepokJaya = WilayahKecamatan::updateOrCreate(['kode' => '3276030'], [
            'kabupaten_id' => $kotaDepok->id,
            'nama'         => 'Pancoran Mas',
            'kode'         => '3276030',
        ]);
        $kelDepokJaya = [
            ['nama' => 'Depok',          'kode' => '3276030001'],
            ['nama' => 'Depok Jaya',     'kode' => '3276030002'],
            ['nama' => 'Pancoran Mas',   'kode' => '3276030003'],
            ['nama' => 'Mampang',        'kode' => '3276030004'],
            ['nama' => 'Rangkapan Jaya', 'kode' => '3276030005'],
            ['nama' => 'Rangkapan Jaya Baru', 'kode' => '3276030006'],
        ];
        $this->simpanKelurahan($kecDepokJaya, $kelDepokJaya);
    }

    private function simpanKelurahan(WilayahKecamatan $kecamatan, array $daftar): void
    {
        foreach ($daftar as $kel) {
            WilayahKelurahan::updateOrCreate(['kode' => $kel['kode']], array_merge($kel, ['kecamatan_id' => $kecamatan->id]));
        }
    }
}
