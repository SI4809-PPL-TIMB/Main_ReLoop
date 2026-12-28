<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListingRequest;
use App\Models\Category;
use App\Models\Listing;
use App\Support\ListingPhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BarangController extends Controller
{
    private const TAB = ['aktif' => [Listing::AKTIF, Listing::DRAFT], 'dipesan' => [Listing::DIPESAN], 'terjual' => [Listing::TERJUAL]];

    public function index(Request $request): View
    {
        $tab = array_key_exists($request->query('tab'), self::TAB) ? $request->query('tab') : 'aktif';
        $hitung = Listing::milik($request->user())->toBase();
        $perStatus = $hitung->selectRaw('status, count(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status');
        $barang = Listing::milik($request->user())->whereIn('status', self::TAB[$tab])->with('primaryPhoto', 'kelurahan')->latest();

        return view('barang.index', [
            'tab' => $tab,
            'jumlah' => collect(self::TAB)->map(fn ($status) => $perStatus->only($status)->sum()),
            'barang' => $barang->paginate(12)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        $lokasi = $request->user()->lokasi();

        return view('barang.form', ['listing' => new Listing(['quantity' => 1, 'is_negotiable' => true]), 'kategori' => $this->kategori(), 'lokasi' => $lokasi?->breadcrumb()]);
    }

    public function store(ListingRequest $request): RedirectResponse
    {
        $user = $request->user();
        $lokasi = $user->profile?->kelurahan_id;
        if (! $lokasi) {
            return back()->withInput()->withErrors(['kelurahan_id' => 'Atur lokasimu dulu supaya pembeli tahu daerah barang ini.']);
        }

        $draft = $request->isDraft();
        DB::transaction(function () use ($request, $user, $lokasi, $draft) {
            $listing = $user->listings()->create($this->data($request) + [
                'kelurahan_id' => $lokasi,
                'status' => $draft ? Listing::DRAFT : Listing::AKTIF,
                'published_at' => $draft ? null : now(),
            ]);
            ListingPhotos::simpan($listing, $request->file('photos', []));
        });

        return redirect()->route('barang.index')->with('success', $draft ? 'Draft tersimpan.' : 'Barangmu sudah tayang!');
    }

    public function edit(Request $request, Listing $listing): View
    {
        Gate::authorize('update', $listing);

        return view('barang.form', ['listing' => $listing->load('photos'), 'kategori' => $this->kategori(), 'lokasi' => $listing->kelurahan?->breadcrumb()]);
    }

    public function update(ListingRequest $request, Listing $listing): RedirectResponse
    {
        Gate::authorize('update', $listing);

        DB::transaction(function () use ($request, $listing) {
            $listing = Listing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $publishing = $listing->status === Listing::DRAFT && ! $request->isDraft();

            $listing->update($this->data($request) + ($publishing ? ['status' => Listing::AKTIF, 'published_at' => now()] : []));

            $listing->photos()->find($request->input('remove_photos', []))->each(fn ($f) => ListingPhotos::hapus($f));
            ListingPhotos::simpan($listing, $request->file('photos', []));
        });

        return redirect()->route('barang.index')->with('success', 'Perubahan tersimpan.');
    }

    public function destroy(Listing $listing): RedirectResponse
    {
        Gate::authorize('delete', $listing);
        $listing->update(['status' => Listing::DIHAPUS]);

        return redirect()->route('barang.index')->with('success', 'Barang dihapus.');
    }

    public function terjual(Listing $listing): RedirectResponse
    {
        Gate::authorize('markSold', $listing);
        $listing->update(['status' => Listing::TERJUAL]);

        return redirect()->route('barang.index', ['tab' => 'terjual'])->with('success', 'Barang ditandai terjual.');
    }

    private function kategori()
    {
        return Category::forSelect(Category::TYPE_BEKAS);
    }

    private function data(ListingRequest $request): array
    {
        return $request->safe()->except(['photos', 'remove_photos', 'action']) + ['quantity' => $request->integer('quantity', 1) ?: 1];
    }
}
