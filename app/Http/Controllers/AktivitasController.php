<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\MitraPengepul;
use App\Models\Order;
use App\Models\OrderSetor;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Aktivitas: daftar pesanan belanja/jualan, setor sampah, dan draft (ui/aktivitas.html). */
class AktivitasController extends Controller
{
    private const TAB_VALID = ['berjalan', 'riwayat', 'draft'];
    private const FILTER_PENGGUNA = ['belanja', 'jual', 'setor'];

    private const PESANAN_BERJALAN = [
        Order::STATUS_MENUNGGU_BAYAR,
        Order::STATUS_DIBAYAR,
        Order::STATUS_DISERAHKAN,
    ];

    private const PESANAN_RIWAYAT = [
        Order::STATUS_SELESAI,
        Order::STATUS_DIBATALKAN,
    ];

    private const SETOR_BERJALAN = [
        OrderSetor::STATUS_MENUNGGU,
        OrderSetor::STATUS_DITERIMA,
        OrderSetor::STATUS_DITIMBANG,
    ];

    private const SETOR_RIWAYAT = [
        OrderSetor::STATUS_SELESAI,
        OrderSetor::STATUS_DITOLAK,
        OrderSetor::STATUS_DIBATALKAN,
    ];

    private const FILTER_PENGEPUL_PER_TAB = [
        'berjalan' => [
            OrderSetor::STATUS_MENUNGGU  => 'Menunggu',
            OrderSetor::STATUS_DITERIMA  => 'Diterima',
            OrderSetor::STATUS_DITIMBANG => 'Ditimbang',
        ],
        'riwayat' => [
            OrderSetor::STATUS_SELESAI    => 'Selesai',
            OrderSetor::STATUS_DITOLAK    => 'Ditolak',
            OrderSetor::STATUS_DIBATALKAN => 'Dibatalkan',
        ],
    ];

    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = $this->tentukanTab($request);

        if ($user->isPengepul() && $user->mitra) {
            return $this->halamanAktivitasPengepul($request, $user->mitra, $tab);
        }

        return $this->halamanAktivitasPengguna($request, $user, $tab);
    }

    private function tentukanTab(Request $request): string
    {
        $tabInput = (string) $request->query('tab', 'berjalan');

        return in_array($tabInput, self::TAB_VALID, true) ? $tabInput : 'berjalan';
    }

    private function halamanAktivitasPengepul(Request $request, MitraPengepul $mitra, string $tab): View
    {
        $filterPengepul = self::FILTER_PENGEPUL_PER_TAB[$tab] ?? [];
        $filterInput = (string) $request->query('f', '');
        $filterAktif = array_key_exists($filterInput, $filterPengepul) ? $filterInput : null;

        $daftarItem = $tab === 'draft'
            ? collect()
            : $this->ambilSetoranMasuk($mitra, $filterAktif ? [$filterAktif] : array_keys($filterPengepul));

        return view('aktivitas', [
            'tab'            => $tab,
            'f'              => $filterAktif,
            'grup'           => $this->kelompokkanPerTanggal($daftarItem),
            'mitra'          => $mitra,
            'filterPengepul' => $filterPengepul,
        ]);
    }

    private function ambilSetoranMasuk(MitraPengepul $mitra, array $daftarStatus): Collection
    {
        return OrderSetor::milikMitra($mitra)
            ->whereIn('status', $daftarStatus)
            ->with('user', 'category')
            ->latest()
            ->get()
            ->map(fn (OrderSetor $setoran) => [
                'jenis'       => 'setor_masuk',
                'waktu'       => $setoran->created_at,
                'order_setor' => $setoran,
            ]);
    }

    private function halamanAktivitasPengguna(Request $request, User $user, string $tab): View
    {
        $filterInput = $request->query('f');
        $filterAktif = in_array($filterInput, self::FILTER_PENGGUNA, true) ? $filterInput : null;
        $statusSetor = $tab === 'draft' ? null : $request->query('status_setor');

        $kriteria = ['tab' => $tab, 'filter' => $filterAktif, 'status_setor' => $statusSetor];
        $daftarItem = $tab === 'draft'
            ? $this->ambilDraftPenjual($user, $filterAktif)
            : $this->gabungkanAktivitasPengguna($user, $kriteria);

        return view('aktivitas', [
            'tab'         => $tab,
            'f'           => $filterAktif,
            'statusSetor' => $statusSetor,
            'grup'        => $this->kelompokkanPerTanggal($daftarItem),
        ]);
    }

    private function ambilDraftPenjual(User $user, ?string $filterAktif): Collection
    {
        if (! in_array($filterAktif, [null, 'jual'], true)) {
            return collect();
        }

        return Listing::milik($user)
            ->where('status', Listing::DRAFT)
            ->with('category', 'primaryPhoto')
            ->latest()
            ->get()
            ->map(fn (Listing $barangDraft) => [
                'jenis'   => 'draft',
                'waktu'   => $barangDraft->updated_at,
                'listing' => $barangDraft,
            ]);
    }

    private function gabungkanAktivitasPengguna(User $user, array $kriteria): Collection
    {
        $itemPesanan = $this->ambilPesananPengguna($user, $kriteria['tab'], $kriteria['filter']);
        $itemSetoran = $this->ambilSetoranPengguna($user, $kriteria);

        return $itemPesanan->concat($itemSetoran)->sortByDesc('waktu');
    }

    private function ambilPesananPengguna(User $user, string $tab, ?string $filterAktif): Collection
    {
        if ($filterAktif === 'setor') {
            return collect();
        }

        $daftarStatus = $tab === 'berjalan' ? self::PESANAN_BERJALAN : self::PESANAN_RIWAYAT;

        return Order::with('listing.category', 'listing.primaryPhoto', 'buyer', 'seller')
            ->whereIn('status', $daftarStatus)
            ->where(fn (Builder $query) => $this->filterPemilikPesanan($query, $user->id, $filterAktif))
            ->latest()
            ->get()
            ->map(fn (Order $pesanan) => [
                'jenis' => (int) $pesanan->buyer_id === (int) $user->id ? 'belanja' : 'jual',
                'waktu' => $pesanan->created_at,
                'order' => $pesanan,
            ]);
    }

    private function filterPemilikPesanan(Builder $query, int $userId, ?string $filterAktif): void
    {
        if ($filterAktif !== 'jual') {
            $query->orWhere('buyer_id', $userId);
        }

        if ($filterAktif !== 'belanja') {
            $query->orWhere('seller_id', $userId);
        }
    }

    private function ambilSetoranPengguna(User $user, array $kriteria): Collection
    {
        if (! in_array($kriteria['filter'], [null, 'setor'], true)) {
            return collect();
        }

        $daftarStatus = $this->tentukanStatusSetoran($kriteria);

        return OrderSetor::where('user_id', $user->id)
            ->whereIn('status', $daftarStatus)
            ->with('mitra', 'category', 'review')
            ->latest()
            ->get()
            ->map(fn (OrderSetor $setoran) => [
                'jenis'       => 'setor',
                'waktu'       => $setoran->created_at,
                'order_setor' => $setoran,
            ]);
    }

    private function tentukanStatusSetoran(array $kriteria): array
    {
        $statusDipilih = $kriteria['status_setor'];
        if ($kriteria['filter'] === 'setor' && $statusDipilih !== null && array_key_exists($statusDipilih, OrderSetor::STATUS)) {
            return [$statusDipilih];
        }

        return $kriteria['tab'] === 'berjalan' ? self::SETOR_BERJALAN : self::SETOR_RIWAYAT;
    }

    private function kelompokkanPerTanggal(Collection $daftarItem): Collection
    {
        return $daftarItem->groupBy(fn (array $entri) => $entri['waktu']->toDateString());
    }
}
