<?php

namespace App\Http\Controllers;

use App\Models\WilayahKabupaten;
use App\Models\WilayahKecamatan;
use App\Models\WilayahKelurahan;
use App\Models\WilayahProvinsi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class LokasiController extends Controller
{
    private const LEVEL = [
        'provinsi'  => [WilayahProvinsi::class, null],
        'kabupaten' => [WilayahKabupaten::class, 'provinsi_id'],
        'kecamatan' => [WilayahKecamatan::class, 'kabupaten_id'],
        'kelurahan' => [WilayahKelurahan::class, 'kecamatan_id'],
    ];

    /** Asal halaman (?from=) -> route tujuan tombol kembali dan setelah simpan. Tanpa from = onboarding. */
    private const ASAL = [
        'profil'      => 'account',
        'ubah-profil' => 'account.edit',
        'jual'        => 'barang.create',
        'beranda'     => 'beranda',
    ];

    public function edit(Request $request): View
    {
        $profile = $request->user()->profile;
        $kel = $profile?->kelurahan?->load('kecamatan.kabupaten.provinsi');

        return view('lokasi', [
            'profile' => $profile,
            'pilihan' => $kel ? $this->hasil($kel) : null,
            // Selain onboarding dan beranda, lokasi dibuka untuk diubah dari halaman lain.
            'dariProfil' => in_array($from = $request->query('from'), ['profil', 'ubah-profil', 'jual'], true),
            'from'       => $from,
            'kembali'    => route(self::ASAL[$from] ?? 'selesai'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kelurahan_id' => ['required', 'exists:wilayah_kelurahan,id'],
            'latitude'     => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude'    => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'patokan'      => ['nullable', 'string', 'max:255'],
        ], [
            'kelurahan_id.required' => 'Pilih desa/kelurahan dulu.',
            'kelurahan_id.exists'   => 'Desa/kelurahan tidak ditemukan.',
        ]);

        $user = $request->user();
        $user->profile()->updateOrCreate([], $data);

        // kembali ke halaman asal; onboarding ke beranda
        return redirect()->route(self::ASAL[$request->input('from')] ?? 'beranda')->with('success', 'Lokasi tersimpan.');
    }

    /** Daftar anak satu level, untuk kaskade provinsi > kab/kota > kecamatan > desa. */
    public function anak(Request $request, string $level): JsonResponse
    {
        abort_unless(isset(self::LEVEL[$level]), 404);
        [$model, $kolomInduk] = self::LEVEL[$level];

        $query = $model::orderBy('nama');
        if ($kolomInduk) {
            $query->where($kolomInduk, $request->integer('parent'));
        }

        return response()->json($query->get(['id', 'nama']));
    }

    public function cari(Request $request): JsonResponse
    {
        $kata = trim((string) $request->query('q'));
        if (mb_strlen($kata) < 2) {
            return response()->json([]);
        }

        $like = '%'.addcslashes($kata, '%_\\').'%';

        return response()->json(
            WilayahKelurahan::with('kecamatan.kabupaten.provinsi')
                ->where(fn ($kel) => $kel->where('nama', 'like', $like)
                    ->orWhereHas('kecamatan', fn ($kec) => $kec->where('nama', 'like', $like)
                        ->orWhereHas('kabupaten', fn ($kab) => $kab->where('nama', 'like', $like))))
                ->orderBy('nama')->limit(20)->get()
                ->map(fn ($k) => $this->hasil($k))
        );
    }

    /** "Gunakan lokasi saya": koordinat GPS browser -> desa terdekat via reverse geocoding. */
    public function gps(Request $request): JsonResponse
    {
        $koordinat = $request->validate(['latitude' => ['required', 'numeric', 'between:-90,90'], 'longitude' => ['required', 'numeric', 'between:-180,180']]);

        $res = Http::timeout(5)->withHeaders(['User-Agent' => config('app.name').' (reloop)'])
            ->get('https://nominatim.openstreetmap.org/reverse', [
                'format' => 'jsonv2', 'zoom' => 16, 'accept-language' => 'id',
                'lat' => $koordinat['latitude'], 'lon' => $koordinat['longitude'],
            ]);
        $alamat = $res->json('address', []);

        $kel = $this->cocokkan($alamat);
        if (! $kel) {
            Log::info('GPS tidak cocok dengan wilayah', ['status' => $res->status(), 'koordinat' => $koordinat, 'alamat' => $alamat]);
        }

        return $kel
            ? response()->json($this->hasil($kel))
            : response()->json(['message' => 'Daerah belum terdaftar. Pilih manual.'], 404);
    }

    /**
     * OSM di Indonesia tidak konsisten: nama desa bisa ada di village/suburb/city_district/hamlet,
     * dan kadang berejaan beda ("Catur Tunggal"). Jadi semua nilai alamat jadi kandidat, dibandingkan
     * tanpa spasi/huruf besar, lalu dipilih desa yang kecamatan atau kab/kotanya juga ikut cocok.
     * shortcut: tanpa jarak ke titik pusat desa; upgrade bila tabel wilayah punya koordinat.
     */
    private function cocokkan(array $alamat): ?WilayahKelurahan
    {
        $norm = $this->norm(...);
        $kand = array_values(array_unique(array_filter(array_map($norm, array_diff_key($alamat, array_flip(['road', 'postcode', 'country', 'country_code', 'state', 'ISO3166-2-lvl4']))))));
        if (! $kand) {
            return null;
        }
        $county = $norm($alamat['county'] ?? $alamat['city'] ?? $alamat['regency'] ?? '');
        $skor = fn (WilayahKelurahan $k) => $this->skor($k, $kand, $county);

        // tag paling spesifik dulu: nama desa yang sama dengan kecamatan ("Dayeuhkolot") kalah dari village
        $urut = array_map($norm, array_filter(array_map(fn ($tag) => $alamat[$tag] ?? null, ['village', 'suburb', 'neighbourhood', 'quarter', 'hamlet', 'city_district', 'town', 'municipality'])));
        $prioritas = fn (WilayahKelurahan $k) => (int) array_search($norm($k->nama), array_values($urut), true);

        $cocok = WilayahKelurahan::with('kecamatan.kabupaten.provinsi')
            ->whereRaw("REPLACE(LOWER(nama), ' ', '') in (".implode(',', array_fill(0, count($kand), '?')).')', $kand)
            ->get();

        return $cocok->sortByDesc(fn ($k) => $skor($k) * 100 - $prioritas($k))->first(fn ($k) => $skor($k) > 0);
    }

    /** +1 bila nama kecamatan ada di alamat OSM, +1 bila nama kab/kota memuat county OSM. */
    private function skor(WilayahKelurahan $k, array $kand, string $county): int
    {
        $kec = $k->kecamatan;

        return (int) in_array($this->norm($kec->nama), $kand, true)
            + (int) ($county !== '' && str_contains($this->norm($kec->kabupaten->nama), $county));
    }

    /** Huruf kecil tanpa spasi/tanda baca, untuk membandingkan ejaan OSM dan tabel wilayah. */
    private function norm($teks): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $teks));
    }

    private function opsi($wilayah): array
    {
        return ['id' => $wilayah->id, 'nama' => $wilayah->nama];
    }

    private function hasil(WilayahKelurahan $k): array
    {
        $kec = $k->kecamatan;
        $kab = $kec->kabupaten;

        return [
            'label'     => $k->breadcrumb(),
            'provinsi'  => $this->opsi($kab->provinsi),
            'kabupaten' => $this->opsi($kab),
            'kecamatan' => $this->opsi($kec),
            'kelurahan' => $this->opsi($k),
        ];
    }
}
