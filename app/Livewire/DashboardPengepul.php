<?php

namespace App\Livewire;

use App\Models\MitraPengepul;
use App\Models\OrderSetor;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * 9.2.3 · Livewire Dashboard Pengepul: daftar order setor masuk, ringkasan antrean, pencarian & filter.
 */
class DashboardPengepul extends Component
{
    private const RELASI_ORDER = ['user.profile.kelurahan.kecamatan', 'category'];
    private const STATUS_DIPROSES = [OrderSetor::STATUS_DITERIMA, OrderSetor::STATUS_DITIMBANG];

    public MitraPengepul $mitra;

    public string $status = 'semua';

    public string $metode = 'semua';

    public string $cari = '';

    public function mount(MitraPengepul $mitra): void
    {
        abort_unless((int) $mitra->user_id === (int) Auth::id(), 403, 'Anda tidak memiliki akses ke dashboard mitra ini.');

        $this->mitra = $mitra->loadMissing('kelurahan.kecamatan');
        $this->pilihStatus($this->status);
        $this->pilihMetode($this->metode);
        $this->cari = trim($this->cari);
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
        return view('livewire.dashboard-pengepul', [
            'orders'    => $this->ambilDaftarOrder(),
            'ringkasan' => $this->hitungRingkasan(),
        ]);
    }

    private function hitungRingkasan(): array
    {
        $jumlahPerStatus = OrderSetor::query()
            ->milikMitra($this->mitra)
            ->selectRaw('status, COUNT(*) as total, COALESCE(SUM(berat_aktual), 0) as total_berat')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $jumlah = fn (string $kunci): int => (int) ($jumlahPerStatus->get($kunci)?->total ?? 0);
        $diterima = $jumlah(OrderSetor::STATUS_DITERIMA);
        $ditimbang = $jumlah(OrderSetor::STATUS_DITIMBANG);

        return [
            'semua'      => (int) $jumlahPerStatus->sum('total'),
            'menunggu'   => $jumlah(OrderSetor::STATUS_MENUNGGU),
            'diterima'   => $diterima,
            'ditimbang'  => $ditimbang,
            'diproses'   => $diterima + $ditimbang,
            'selesai'    => $jumlah(OrderSetor::STATUS_SELESAI),
            'ditolak'    => $jumlah(OrderSetor::STATUS_DITOLAK),
            'kg_selesai' => (float) ($jumlahPerStatus->get(OrderSetor::STATUS_SELESAI)?->total_berat ?? 0),
        ];
    }

    private function ambilDaftarOrder(): Collection
    {
        $query = OrderSetor::query()
            ->milikMitra($this->mitra)
            ->with(self::RELASI_ORDER);

        $this->terapkanFilterStatus($query);
        $this->terapkanFilterMetode($query);
        $this->terapkanPencarian($query);

        return $query
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [OrderSetor::STATUS_MENUNGGU])
            ->latest()
            ->get();
    }

    private function terapkanFilterStatus(Builder $query): void
    {
        if ($this->status === 'diproses') {
            $query->whereIn('status', self::STATUS_DIPROSES);
            return;
        }

        if ($this->status !== 'semua' && array_key_exists($this->status, OrderSetor::STATUS)) {
            $query->where('status', $this->status);
        }
    }

    private function terapkanFilterMetode(Builder $query): void
    {
        if ($this->metode !== 'semua' && array_key_exists($this->metode, OrderSetor::METODE)) {
            $query->where('metode', $this->metode);
        }
    }

    private function terapkanPencarian(Builder $query): void
    {
        $kata = trim($this->cari);
        if ($kata === '') {
            return;
        }

        $pola = '%' . $kata . '%';
        $query->where(function (Builder $sub) use ($pola): void {
            $sub->where('order_number', 'like', $pola)
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $pola))
                ->orWhereHas('category', fn (Builder $c) => $c->where('name', 'like', $pola));
        });
    }
}
