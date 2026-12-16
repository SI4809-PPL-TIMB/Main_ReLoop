<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Listing;
use App\Models\MitraPengepul;
use App\Models\Profile;
use App\Models\WilayahKelurahan;
use App\Services\DailyStreak;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class BerandaController extends Controller
{
    public function index(Request $request, DailyStreak $streak): View
    {
        $user = $request->user();
        $profile = $user->profile;
        $kelurahan = $user->lokasi();
        $achievement = $streak->summary($user);
        $barang = $this->barangTerdekat($profile);

        return view('beranda', [
            'lokasi'     => $kelurahan?->nama,
            'poin'       => $profile?->total_points ?? 0,
            'level'      => $achievement['level'],
            'streak'     => $achievement['streak'],
            'streakDoneToday' => $achievement['doneToday'],
            'kategori'   => Category::forSelect(Category::TYPE_BEKAS)->take(7),
            'barang'     => $barang->isNotEmpty() ? $barang : $this->contohBarang(),
            'pengepul'   => $this->pengepulTerdekat($kelurahan),
            'kecamatan'  => $kelurahan?->kecamatan?->nama,
            'kondisi'    => Listing::BADGE_KONDISI,
        ]);
    }

    private function barangTerdekat(?Profile $profile): Collection
    {
        $query = Listing::aktif()->terdekat($profile);

        return $query->with('user.profile', 'kelurahan', 'primaryPhoto')->limit(8)->get()
            ->map(fn (Listing $l) => $l->kartu());
    }

    // shortcut: data contoh dari mockup sampai fitur pasang barang selesai; ganti dengan query Listing yang dibatasi radius.
    private function contohBarang(): Collection
    {
        $kondisi = Listing::BADGE_KONDISI;

        return collect([
            ['judul' => 'Kursi Kayu Jati', 'harga' => 350000, 'kondisi' => $kondisi['baik'], 'rating' => 4.8, 'lokasi' => '1,4 km'],
            ['judul' => 'Kaos Band Original', 'harga' => 85000, 'kondisi' => $kondisi['seperti_baru'], 'rating' => 4.6, 'lokasi' => '2,1 km'],
            ['judul' => 'Sepeda Lipat 20"', 'harga' => 900000, 'kondisi' => $kondisi['baik'], 'rating' => 4.9, 'lokasi' => '3,5 km'],
        ]);
    }

    /**
     * Mitra terverifikasi yang melayani kecamatan pengguna (tanpa lokasi: semua mitra terverifikasi).
     * Lapak di kecamatan yang sama tampil lebih dulu. Mitra belum punya koordinat, jadi jarak diganti
     * nama daerah lapak. Pencarian lengkap + "Lihat semua" dikerjakan di 8.3.
     */
    private function pengepulTerdekat(?WilayahKelurahan $lokasi): Collection
    {
        $kecamatan = $lokasi?->kecamatan_id;
        $mitra = MitraPengepul::terverifikasi()
            ->with(['kelurahan.kecamatan', 'harga' => fn ($q) => $q->join('categories', 'categories.id', '=', 'mitra_harga.category_id')
                ->orderBy('categories.sort_order')->select('mitra_harga.*', 'categories.name as jenis')])
            ->melayani($kecamatan)
            ->get();

        $urut = $mitra->sortBy(fn (MitraPengepul $m) => [$m->kelurahan?->kecamatan_id === $kecamatan ? 0 : 1, $m->nama_usaha])->values();

        return $urut->take(5)->map(fn (MitraPengepul $m) => $m->kartu());
    }
}
