<?php

namespace App\Livewire;

use App\Models\MitraPengepul;
use App\Models\OrderSetor;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * 9.2.3 · Livewire Dashboard Pengepul: daftar order setor masuk, ringkasan antrean, pencarian & filter.
 */
class DashboardPengepul extends Component
{
    public MitraPengepul $mitra;

    public string $status = 'semua';

    public string $metode = 'semua';

    public string $cari = '';

    public function mount(MitraPengepul $mitra, ?string $status = null, ?string $metode = null, ?string $cari = null): void
    {
        abort_unless((int) $mitra->user_id === (int) Auth::id(), 403, 'Anda tidak memiliki akses ke dashboard mitra ini.');

        $this->mitra = $mitra->loadMissing('kelurahan.kecamatan');
        $this->status = ($status && (array_key_exists($status, OrderSetor::STATUS) || $status === 'diproses')) ? $status : 'semua';
        $this->metode = ($metode && array_key_exists($metode, OrderSetor::METODE)) ? $metode : 'semua';
        $this->cari = trim((string) $cari);
    }

    public function pilihStatus(string $status): void
    {
        $valid = ['semua', 'diproses', ...array_keys(OrderSetor::STATUS)];
        $this->status = in_array($status, $valid, true) ? $status : 'semua';
    }

    public function pilihMetode(string $metode): void
    {
        $valid = ['semua', ...array_keys(OrderSetor::METODE)];
        $this->metode = in_array($metode, $valid, true) ? $metode : 'semua';
    }

    public function resetFilter(): void
    {
        $this->status = 'semua';
        $this->metode = 'semua';
        $this->cari = '';
    }

    public function render(): View
    {
        $base = OrderSetor::query()->milikMitra($this->mitra);

        $ringkasan = [
            'semua'      => (clone $base)->count(),
            'menunggu'   => (clone $base)->where('status', OrderSetor::STATUS_MENUNGGU)->count(),
            'diterima'   => (clone $base)->where('status', OrderSetor::STATUS_DITERIMA)->count(),
            'ditimbang'  => (clone $base)->where('status', OrderSetor::STATUS_DITIMBANG)->count(),
            'diproses'   => (clone $base)->whereIn('status', [OrderSetor::STATUS_DITERIMA, OrderSetor::STATUS_DITIMBANG])->count(),
            'selesai'    => (clone $base)->where('status', OrderSetor::STATUS_SELESAI)->count(),
            'ditolak'    => (clone $base)->where('status', OrderSetor::STATUS_DITOLAK)->count(),
            'kg_selesai' => (float) (clone $base)->where('status', OrderSetor::STATUS_SELESAI)->sum('berat_aktual'),
        ];

        $term = trim($this->cari);

        $orders = OrderSetor::query()
            ->milikMitra($this->mitra)
            ->with(['user.profile.kelurahan.kecamatan', 'category'])
            ->when($this->status === 'diproses', fn ($q) => $q->whereIn('status', [OrderSetor::STATUS_DITERIMA, OrderSetor::STATUS_DITIMBANG]))
            ->when($this->status !== 'semua' && $this->status !== 'diproses' && array_key_exists($this->status, OrderSetor::STATUS), fn ($q) => $q->where('status', $this->status))
            ->when($this->metode !== 'semua' && array_key_exists($this->metode, OrderSetor::METODE), fn ($q) => $q->where('metode', $this->metode))
            ->when($term !== '', function ($q) use ($term) {
                $like = '%' . $term . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('order_number', 'like', $like)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like))
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like));
                });
            })
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [OrderSetor::STATUS_MENUNGGU])
            ->latest()
            ->get();

        return view('livewire.dashboard-pengepul', [
            'orders'    => $orders,
            'ringkasan' => $ringkasan,
        ]);
    }
}
