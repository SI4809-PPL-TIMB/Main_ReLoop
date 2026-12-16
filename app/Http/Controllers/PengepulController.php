<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\MitraPengepul;
use App\Models\WilayahKecamatan;
use App\Models\WilayahKelurahan;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** 8.3 · Cari pengepul per daerah dan jenis sampah (PPLTIMB-150). Hanya mitra terverifikasi yang tampil. */
class PengepulController extends Controller
{
    private const PER_HALAMAN = 10;

    public function index(Request $request): View
    {
        $request->validate([
            'kecamatan_id' => ['nullable', 'integer', 'exists:wilayah_kecamatan,id'],
            'jenis'        => ['nullable', 'string', 'max:100'],
        ]);

        $lokasi = $request->user()->lokasi();
        $lokasi?->load('kecamatan.kabupaten');
        $jenisDaftar = Category::daurUlang()->orderBy('sort_order')->orderBy('name')->get();
        // Jenis yang tidak dikenal diabaikan (sama dengan "Semua"), bukan error.
        $jenis = $jenisDaftar->firstWhere('slug', $request->query('jenis'));

        // Daerah: kecamatan pilihan, atau kecamatan di profil pengguna.
        $kecamatan = $request->filled('kecamatan_id')
            ? WilayahKecamatan::with('kabupaten')->find($request->integer('kecamatan_id'))
            : $lokasi?->kecamatan;

        return view('pengepul.index', [
            'mitra'       => $this->perHalaman($this->cariMitra($kecamatan, $jenis, $lokasi), $request),
            'jenisDaftar' => $jenisDaftar,
            'jenis'       => $jenis,
            'kecamatan'   => $kecamatan,
            'dariProfil'  => ! $request->filled('kecamatan_id'),
        ]);
    }

    // shortcut: urutan jarak dihitung di PHP, jadi semua mitra dimuat lalu dipotong per halaman; pindah ke query SQL kalau mitra sudah ribuan.
    private function perHalaman(Collection $semua, Request $request): LengthAwarePaginator
    {
        $halaman = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator($semua->forPage($halaman, self::PER_HALAMAN)->values(), $semua->count(), self::PER_HALAMAN, $halaman, [
            'path'  => $request->url(),
            'query' => $request->query(),
        ]);
    }

    /** Terdekat dulu; dengan filter jenis, harga beli tertinggi dulu; lalu nama. */
    private function cariMitra(?WilayahKecamatan $kecamatan, ?Category $jenis, ?WilayahKelurahan $lokasi): Collection
    {
        $query = MitraPengepul::terverifikasi()->melayani($kecamatan?->id)->menerima($jenis?->id);
        $mitra = $query->with(['kelurahan.kecamatan', 'user.profile', 'harga.category'])->get();

        $mitra->each(function (MitraPengepul $m) use ($lokasi, $jenis) {
            $m->setAttribute('jarak', $m->kedekatan($lokasi));
            $m->setAttribute('harga_jenis', $m->hargaUntuk($jenis));
        });

        return $mitra->sortBy([['jarak', 'asc'], ['harga_jenis', 'desc'], ['nama_usaha', 'asc']])->values();
    }

    public function show(MitraPengepul $mitra): View
    {
        // Mitra menunggu / ditolak tidak boleh bisa dibuka lewat URL.
        abort_unless($mitra->status === MitraPengepul::TERVERIFIKASI, 404);

        $mitra->load([
            'kelurahan.kecamatan.kabupaten',
            'area' => fn ($q) => $q->orderBy('nama'),
            'harga' => fn ($q) => $q->join('categories', 'categories.id', '=', 'mitra_harga.category_id')
                ->orderBy('categories.sort_order')->select('mitra_harga.*', 'categories.name as jenis'),
            'jam',
            'user.profile',
        ]);

        return view('pengepul.show', [
            'mitra'       => $mitra,
            'jumlahUlasan' => $mitra->user?->receivedReviews()->count() ?? 0,
        ]);
    }
}
