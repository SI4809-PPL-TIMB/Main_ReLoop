<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Listing;
use App\Models\Profile;
use App\Models\WilayahKelurahan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        $filter = $this->ekstrakFilter($request);
        $profile = $request->user()?->profile;

        $barang = $this->bangunQueryBarang($filter, $profile)
            ->with('user.profile', 'kelurahan', 'primaryPhoto')
            ->paginate(12)
            ->withQueryString();

        return view('cari', $this->siapkanDataView($filter, $profile, $barang));
    }

    private function ekstrakFilter(Request $request): array
    {
        return [
            'keyword'   => trim((string) $request->query('q', '')),
            'kategori'  => $this->queryPertama($request, ['kategori', 'category_id']),
            'min_harga' => $this->queryPertama($request, ['min_harga', 'min_price']),
            'max_harga' => $this->queryPertama($request, ['max_harga', 'max_price']),
            'urut'      => (string) $request->query('urut', 'dekat'),
            'kondisi'   => $request->query('kondisi'),
            'wilayah'   => $this->ekstrakFilterWilayah($request),
        ];
    }

    private function ekstrakFilterWilayah(Request $request): array
    {
        return [
            'provinsi'  => $this->queryPertama($request, ['provinsi_id', 'provinsi']),
            'kabupaten' => $this->queryPertama($request, ['kabupaten_id', 'kabupaten']),
            'kecamatan' => $this->queryPertama($request, ['kecamatan_id', 'kecamatan']),
            'kelurahan' => $this->queryPertama($request, ['kelurahan_id', 'kelurahan', 'desa']),
        ];
    }

    private function queryPertama(Request $request, array $daftarKunci): mixed
    {
        foreach ($daftarKunci as $kunci) {
            $nilai = $request->query($kunci);
            if ($nilai !== null) {
                return $nilai;
            }
        }

        return null;
    }

    private function bangunQueryBarang(array $filter, ?Profile $profile): Builder
    {
        $query = Listing::cari($filter['keyword'])
            ->kategori($filter['kategori'])
            ->harga($filter['min_harga'], $filter['max_harga'])
            ->wilayah($filter['wilayah']);

        $this->terapkanFilterKondisi($query, $filter['kondisi']);
        $this->terapkanUrutan($query, $filter['urut'], $profile);

        return $query;
    }

    private function terapkanFilterKondisi(Builder $query, mixed $kondisiFilter): void
    {
        if (empty($kondisiFilter)) {
            return;
        }

        $daftarKondisi = is_array($kondisiFilter) ? $kondisiFilter : explode(',', (string) $kondisiFilter);
        $query->whereIn('listings.condition', $daftarKondisi);
    }

    private function terapkanUrutan(Builder $query, string $urut, ?Profile $profile): void
    {
        match ($urut) {
            'baru'  => $query->orderByDesc('listings.published_at')->orderByDesc('listings.id'),
            'murah' => $query->orderBy('listings.price')->orderByDesc('listings.id'),
            'mahal' => $query->orderByDesc('listings.price')->orderByDesc('listings.id'),
            default => $query->terdekat($profile),
        };
    }

    private function siapkanDataView(array $filter, ?Profile $profile, mixed $barang): array
    {
        $daftarKategori = Category::forSelect(Category::TYPE_BEKAS);

        return array_merge(
            $this->siapkanDataWilayahView($filter['wilayah'], $profile),
            [
                'keyword'           => $filter['keyword'],
                'kategori'          => $filter['kategori'],
                'kategoriTerpilih'  => $this->cariKategoriTerpilih($daftarKategori, $filter['kategori']),
                'minHarga'          => Listing::bersihkanNominal($filter['min_harga']),
                'maxHarga'          => Listing::bersihkanNominal($filter['max_harga']),
                'urut'              => $filter['urut'],
                'kondisiFilter'     => (array) ($filter['kondisi'] ?? ['seperti_baru', 'baik']),
                'jumlahFilterAktif' => $this->hitungFilterAktif($filter),
                'daftarKategori'    => $daftarKategori,
                'barang'            => $barang,
                'kondisi'           => self::KONDISI,
            ]
        );
    }

    private function siapkanDataWilayahView(array $wilayah, ?Profile $profile): array
    {
        $wilayahTerpilih = $this->resolusiWilayahTerpilih($wilayah['kelurahan']);
        $namaKelurahanProfil = $profile?->kelurahan?->nama;

        return [
            'provinsi'                   => $wilayah['provinsi'],
            'kabupaten'                  => $wilayah['kabupaten'],
            'kecamatan'                  => $wilayah['kecamatan'],
            'kelurahan'                  => $wilayah['kelurahan'],
            'wilayahTerpilih'            => $wilayahTerpilih,
            'namaDaerah'                 => $wilayahTerpilih['nama'] ?? $namaKelurahanProfil ?? 'lokasimu',
            'breadcrumbHtml'             => $this->bangunBreadcrumbHtml($wilayahTerpilih, $profile),
            'daftarKelurahanRekomendasi' => WilayahKelurahan::rekomendasiDenganBreadcrumb(10),
            'lokasi'                     => $namaKelurahanProfil,
        ];
    }

    private function cariKategoriTerpilih(Collection $daftarKategori, mixed $kategori): ?Category
    {
        if (empty($kategori)) {
            return null;
        }

        return $daftarKategori->first(
            fn (Category $item) => (string) $item->id === (string) $kategori || $item->slug === (string) $kategori
        );
    }

    private function resolusiWilayahTerpilih(mixed $kelurahan): ?array
    {
        if (empty($kelurahan)) {
            return null;
        }

        return WilayahKelurahan::cariDenganHierarki($kelurahan)?->ringkasanFilter();
    }

    private function hitungFilterAktif(array $filter): int
    {
        $indikator = [
            $filter['min_harga'] !== null || $filter['max_harga'] !== null,
            ! empty($filter['kondisi']) && count((array) $filter['kondisi']) < 3,
            ! empty($filter['kategori']),
            count(array_filter($filter['wilayah'])) > 0,
        ];

        return count(array_filter($indikator));
    }

    private function bangunBreadcrumbHtml(?array $wilayahTerpilih, ?Profile $profile): string
    {
        $bagian = $this->ambilBagianBreadcrumb($wilayahTerpilih, $profile);

        if (empty($bagian)) {
            return 'Indonesia <span>›</span> <b class="font-semibold text-ink">Pilih Lokasi</b>';
        }

        return $this->formatBreadcrumbBagian($bagian);
    }

    private function ambilBagianBreadcrumb(?array $wilayahTerpilih, ?Profile $profile): array
    {
        if (! empty($wilayahTerpilih['pipe'])) {
            return explode('|', $wilayahTerpilih['pipe']);
        }

        return $profile?->kelurahan?->hierarkiNama() ?? [];
    }

    private function formatBreadcrumbBagian(array $bagian): string
    {
        $indeksTerakhir = count($bagian) - 1;
        $potongan = [];

        foreach (array_values($bagian) as $indeks => $nama) {
            $potongan[] = $indeks === $indeksTerakhir
                ? '<b class="font-semibold text-ink">' . e($nama) . '</b>'
                : e($nama);
        }

        return implode(' <span>›</span> ', $potongan);
    }
}
