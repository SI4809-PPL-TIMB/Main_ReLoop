<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Listing;
use App\Models\WilayahKabupaten;
use App\Models\WilayahKecamatan;
use App\Models\WilayahKelurahan;
use App\Models\WilayahProvinsi;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CariController extends Controller
{
    private const KONDISI = [
        'seperti_baru' => ['Seperti baru', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'baik'         => ['Baik', 'bg-sky-50 text-sky-700 ring-sky-200'],
        'ada_minus'    => ['Ada minus', 'bg-amber-50 text-amber-800 ring-amber-200'],
    ];

    public function index(Request $request): View
    {
        $keyword = trim((string) $request->query('q', ''));
        $kategori = $request->query('kategori') ?? $request->query('category_id');
        $minHarga = $request->query('min_harga') ?? $request->query('min_price');
        $maxHarga = $request->query('max_harga') ?? $request->query('max_price');

        $provinsi = $request->query('provinsi_id') ?? $request->query('provinsi');
        $kabupaten = $request->query('kabupaten_id') ?? $request->query('kabupaten');
        $kecamatan = $request->query('kecamatan_id') ?? $request->query('kecamatan');
        $kelurahan = $request->query('kelurahan_id') ?? $request->query('kelurahan') ?? $request->query('desa');

        $urut = $request->query('urut', 'dekat');
        $kondisiFilter = $request->query('kondisi');

        $profile = $request->user()?->profile;

        $query = Listing::cari($keyword)
            ->kategori($kategori)
            ->harga($minHarga, $maxHarga)
            ->wilayah($provinsi, $kabupaten, $kecamatan, $kelurahan);

        $this->terapkanKondisi($query, $kondisiFilter);
        $this->terapkanUrutan($query, $urut, $profile);

        $barang = $query
            // Hanya relasi yang dipakai kartu hasil (rating penjual, nama kelurahan, foto utama).
            ->with('user.profile', 'kelurahan', 'primaryPhoto')
            ->paginate(12)
            ->withQueryString();

        $daftarKategori = Category::forSelect(Category::TYPE_BEKAS);

        $kategoriTerpilih = $this->cariKategoriTerpilih($daftarKategori, $kategori);

        // Resolusi info label wilayah terpilih
        $wilayahTerpilih = $this->resolusiWilayahTerpilih($kelurahan);

        // Nama daerah untuk teks "X barang di sekitar [nama daerah]"
        $namaDaerah = $wilayahTerpilih['nama'] ?? $profile?->kelurahan?->nama ?? 'lokasimu';

        // Breadcrumb HTML sesuai mockup (Jawa Barat › Kab. Bogor › Ciomas › Sukamaju)
        $breadcrumbHtml = $this->bangunBreadcrumbHtml($wilayahTerpilih, $profile);

        // Rekomendasi wilayah untuk dialog cari lokasi
        // Satu query join (bukan 4 query eager load) untuk 10 rekomendasi wilayah.
        $daftarKelurahanRekomendasi = WilayahKelurahan::query()
            ->join('wilayah_kecamatan as kec', 'kec.id', '=', 'wilayah_kelurahan.kecamatan_id')
            ->join('wilayah_kabupaten as kab', 'kab.id', '=', 'kec.kabupaten_id')
            ->join('wilayah_provinsi as prov', 'prov.id', '=', 'kab.provinsi_id')
            ->orderBy('wilayah_kelurahan.id')
            ->limit(10)
            ->get(['wilayah_kelurahan.*', 'kec.nama as kec_nama', 'kab.nama as kab_nama', 'prov.nama as prov_nama'])
            ->map(function ($k) {
                $k->breadcrumb_pipe = $k->prov_nama.'|'.$k->kab_nama.'|'.$k->kec_nama.'|'.$k->nama;
                return $k;
            });

        // Hitung badge jumlah filter aktif untuk tombol filter di header
        $jumlahFilterAktif = count(array_filter([
            $minHarga !== null || $maxHarga !== null,
            ! empty($kondisiFilter) && count((array) $kondisiFilter) < 3,
            ! empty($kategori),
            ! empty($provinsi) || ! empty($kabupaten) || ! empty($kecamatan) || ! empty($kelurahan),
        ]));

        return view('cari', [
            'keyword'                    => $keyword,
            'kategori'                   => $kategori,
            'kategoriTerpilih'           => $kategoriTerpilih,
            'minHarga'                   => Listing::bersihkanNominal($minHarga),
            'maxHarga'                   => Listing::bersihkanNominal($maxHarga),
            'provinsi'                   => $provinsi,
            'kabupaten'                  => $kabupaten,
            'kecamatan'                  => $kecamatan,
            'kelurahan'                  => $kelurahan,
            'wilayahTerpilih'            => $wilayahTerpilih,
            'namaDaerah'                 => $namaDaerah,
            'breadcrumbHtml'             => $breadcrumbHtml,
            'urut'                       => $urut,
            'kondisiFilter'              => (array) ($kondisiFilter ?? ['seperti_baru', 'baik']),
            'jumlahFilterAktif'          => $jumlahFilterAktif,
            'daftarKelurahanRekomendasi' => $daftarKelurahanRekomendasi,
            'daftarKategori'             => $daftarKategori,
            'barang'                     => $barang,
            'kondisi'                    => self::KONDISI,
            'lokasi'                     => $profile?->kelurahan?->nama,
        ]);
    }

    private function terapkanKondisi($query, $kondisiFilter): void
    {
        if (empty($kondisiFilter)) {
            return;
        }

        $kondisiArr = is_array($kondisiFilter) ? $kondisiFilter : explode(',', (string) $kondisiFilter);
        $query->whereIn('listings.condition', $kondisiArr);
    }

    private function terapkanUrutan($query, string $urut, $profile): void
    {
        match ($urut) {
            'baru'  => $query->orderByDesc('listings.published_at')->orderByDesc('listings.id'),
            'murah' => $query->orderBy('listings.price')->orderByDesc('listings.id'),
            'mahal' => $query->orderByDesc('listings.price')->orderByDesc('listings.id'),
            default => $query->terdekat($profile),
        };
    }

    private function cariKategoriTerpilih($daftarKategori, $kategori)
    {
        if (empty($kategori)) {
            return null;
        }

        return $daftarKategori->first(
            fn ($c) => (string) $c->id === (string) $kategori || $c->slug === (string) $kategori
        );
    }

    private function resolusiWilayahTerpilih($kelurahan): ?array
    {
        if (empty($kelurahan)) {
            return null;
        }

        $dengan = WilayahKelurahan::with('kecamatan.kabupaten.provinsi');
        $kelObj = is_numeric($kelurahan)
            ? $dengan->find($kelurahan)
            : $dengan->where('nama', 'like', '%'.$kelurahan.'%')->first();

        if (! $kelObj) {
            return null;
        }

        $kab = $kelObj->kecamatan?->kabupaten;

        return [
            'level'      => 'kelurahan',
            'nama'       => $kelObj->nama,
            'induk'      => $kab?->nama,
            'label'      => 'Desa/Kel: '.$kelObj->nama,
            'breadcrumb' => $kelObj->breadcrumb(),
            'pipe'       => ($kab?->provinsi?->nama ?? '').'|'.($kab?->nama ?? '').'|'.($kelObj->kecamatan?->nama ?? '').'|'.$kelObj->nama,
        ];
    }

    private function bangunBreadcrumbHtml(?array $wilayahTerpilih, $profile): string
    {
        if ($wilayahTerpilih && ! empty($wilayahTerpilih['pipe'])) {
            $parts = explode('|', $wilayahTerpilih['pipe']);
            $lastIndex = count($parts) - 1;
            $html = '';
            foreach ($parts as $idx => $p) {
                if ($idx === $lastIndex) {
                    $html .= '<b class="font-semibold text-ink">'.e($p).'</b>';
                } else {
                    $html .= e($p).' <span>›</span> ';
                }
            }
            return $html;
        }

        $kel = $profile?->kelurahan;
        if ($kel) {
            $prov = $kel->kecamatan?->kabupaten?->provinsi?->nama ?? '';
            $kab  = $kel->kecamatan?->kabupaten?->nama ?? '';
            $kec  = $kel->kecamatan?->nama ?? '';
            $desa = $kel->nama;

            $parts = array_filter([$prov, $kab, $kec, $desa]);
            $lastIndex = count($parts) - 1;
            $html = '';
            $i = 0;
            foreach ($parts as $p) {
                if ($i === $lastIndex) {
                    $html .= '<b class="font-semibold text-ink">'.e($p).'</b>';
                } else {
                    $html .= e($p).' <span>›</span> ';
                }
                $i++;
            }
            return $html;
        }

        return 'Indonesia <span>›</span> <b class="font-semibold text-ink">Pilih Lokasi</b>';
    }
}
