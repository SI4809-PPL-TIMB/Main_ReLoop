<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Badge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** 10.3 · Admin mengatur badge dan kriterianya (PPLTIMB-183). */
class BadgeController extends Controller
{
    public function index(): View
    {
        return view('admin.badge.index', [
            'badges' => Badge::withCount('users')->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.badge.form', ['badge' => new Badge(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Badge::create($this->validated($request) + ['sort_order' => (int) Badge::max('sort_order') + 1]);

        return redirect()->route('admin.badge.index')->with('sukses', 'Badge ditambahkan.');
    }

    public function edit(Badge $badge): View
    {
        return view('admin.badge.form', ['badge' => $badge->loadCount('users')]);
    }

    public function update(Request $request, Badge $badge): RedirectResponse
    {
        // Badge yang sudah didapat tetap milik penerimanya walau kriterianya diubah.
        $badge->update($this->validated($request, $badge));

        return redirect()->route('admin.badge.index')->with('sukses', 'Badge disimpan.');
    }

    public function destroy(Badge $badge): RedirectResponse
    {
        if ($badge->users()->exists()) {
            return back()->with('error', 'Badge sudah dimiliki pengguna, jadi tidak bisa dihapus. Nonaktifkan saja.');
        }

        $badge->delete();

        return redirect()->route('admin.badge.index')->with('sukses', 'Badge dihapus.');
    }

    private function validated(Request $request, ?Badge $badge = null): array
    {
        return $request->validate([
            'name'        => ['required', 'string', 'max:40', Rule::unique('badges', 'name')->ignore($badge)],
            'description' => ['required', 'string', 'max:200'],
            'metric'      => ['required', Rule::in(array_keys(Badge::METRICS))],
            'target'      => ['required', 'integer', 'min:1', 'max:10000'],
            'image'       => ['required', Rule::in(array_keys(Badge::IMAGES))],
            'is_active'   => ['required', 'boolean'],
        ], [
            'name.required'        => 'Nama badge wajib diisi.',
            'name.unique'          => 'Sudah ada badge dengan nama ini.',
            'name.max'             => 'Nama badge maksimal 40 karakter.',
            'description.required' => 'Tulis cara mendapatkan badge ini.',
            'description.max'      => 'Keterangan maksimal 200 karakter.',
            'metric.*'             => 'Pilih kriteria badge.',
            'target.*'             => 'Target harus angka bulat 1 sampai 10.000.',
            'image.*'              => 'Pilih gambar badge.',
        ]);
    }
}
