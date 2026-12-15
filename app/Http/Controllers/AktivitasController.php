<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderSetor;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Aktivitas: daftar pesanan belanja/jualan, setor sampah, dan draft (ui/aktivitas.html). */
class AktivitasController extends Controller
{
    private const BERJALAN = [Order::STATUS_MENUNGGU_BAYAR, Order::STATUS_DIBAYAR, Order::STATUS_DISERAHKAN];
    private const SETOR_BERJALAN = [OrderSetor::STATUS_MENUNGGU, OrderSetor::STATUS_DITERIMA, OrderSetor::STATUS_DITIMBANG];

    private const SETOR_RIWAYAT = [OrderSetor::STATUS_SELESAI, OrderSetor::STATUS_DITOLAK, OrderSetor::STATUS_DIBATALKAN];

    private const SETOR_VALID = [
        OrderSetor::STATUS_MENUNGGU,
        OrderSetor::STATUS_DITERIMA,
        OrderSetor::STATUS_DITIMBANG,
        OrderSetor::STATUS_SELESAI,
        OrderSetor::STATUS_DITOLAK,
        OrderSetor::STATUS_DIBATALKAN,
    ];

    public function index(Request $request): View
    {
        $user = $request->user();
        $mitra = $user->isPengepul() ? $user->mitra : null;

        $tab = in_array($request->query('tab'), ['berjalan', 'riwayat', 'draft']) ? $request->query('tab') : 'berjalan';

        if ($mitra) {
            return $this->aktivitasPengepul($request, $mitra, $tab);
        }

        return $this->aktivitasPengguna($request, $user, $tab);
    }

    /** 9.2 · Pengepul hanya memiliki aktivitas order setor masuk (tanpa belanja/jualan). */
    private function aktivitasPengepul(Request $request, $mitra, string $tab): View
    {
        $filterPengepul = $this->filterPengepul($tab);
        $f = array_key_exists((string) $request->query('f'), $filterPengepul) ? $request->query('f') : null;

        $item = collect();
        if ($tab !== 'draft') {
            $statusFilter = $f ? [$f] : array_keys($filterPengepul);
            $item = OrderSetor::milikMitra($mitra)
                ->whereIn('status', $statusFilter)
                ->with('user', 'category')
                ->latest()
                ->get()
                ->map(fn ($s) => [
                    'jenis'       => 'setor_masuk',
                    'waktu'       => $s->created_at,
                    'order_setor' => $s,
                ]);
        }

        return view('aktivitas', [
            'tab'            => $tab,
            'f'              => $f,
            'grup'           => $item->groupBy(fn ($i) => $i['waktu']->toDateString()),
            'mitra'          => $mitra,
            'filterPengepul' => $filterPengepul,
        ]);
    }

    private function filterPengepul(string $tab): array
    {
        return match ($tab) {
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
            default => [],
        };
    }

    private function aktivitasPengguna(Request $request, $user, string $tab): View
    {
        $f = in_array($request->query('f'), ['belanja', 'jual', 'setor']) ? $request->query('f') : null;

        if ($tab === 'draft') {
            $item = $this->itemDraft($user, $f);
            $statusSetor = null;
        } else {
            $statusSetor = $request->query('status_setor');
            $item = $this->itemOrderDanSetor($user, $tab, $f, $statusSetor);
        }

        return view('aktivitas', [
            'tab'         => $tab,
            'f'           => $f,
            'statusSetor' => $statusSetor,
            'grup'        => $item->groupBy(fn ($i) => $i['waktu']->toDateString()),
        ]);
    }

    private function itemDraft($user, ?string $f): Collection
    {
        if (! in_array($f, [null, 'jual'])) {
            return collect();
        }

        return Listing::milik($user)->where('status', Listing::DRAFT)->with('category', 'primaryPhoto')->latest()->get()
            ->map(fn ($l) => ['jenis' => 'draft', 'waktu' => $l->updated_at, 'listing' => $l]);
    }

    private function itemOrderDanSetor($user, string $tab, ?string $f, mixed $statusSetor): Collection
    {
        $setorItems = in_array($f, [null, 'setor'])
            ? $this->itemSetor($user, $tab, $f, $statusSetor)
            : collect();

        return $this->itemOrder($user, $tab, $f)->concat($setorItems)->sortByDesc('waktu');
    }

    private function itemOrder($user, string $tab, ?string $f): Collection
    {
        $status = $tab === 'berjalan' ? self::BERJALAN : [Order::STATUS_SELESAI, Order::STATUS_DIBATALKAN];

        return Order::with('listing.category', 'listing.primaryPhoto', 'buyer', 'seller')
            ->whereIn('status', $status)
            ->where(fn ($q) => $q->when($f !== 'jual', fn ($q) => $q->orWhere('buyer_id', $user->id))
                                 ->when($f !== 'belanja', fn ($q) => $q->orWhere('seller_id', $user->id)))
            ->when($f === 'setor', fn ($q) => $q->whereRaw('1 = 0'))
            ->latest()->get()
            ->map(fn ($o) => [
                'jenis' => (int) $o->buyer_id === (int) $user->id ? 'belanja' : 'jual',
                'waktu' => $o->created_at, 'order' => $o,
            ]);
    }

    private function itemSetor($user, string $tab, ?string $f, mixed $statusSetor): Collection
    {
        return OrderSetor::where('user_id', $user->id)
            ->whereIn('status', $this->statusSetorDipakai($tab, $f, $statusSetor))
            ->with('mitra', 'category', 'review')
            ->latest()
            ->get()
            ->map(fn ($s) => [
                'jenis' => 'setor',
                'waktu' => $s->created_at,
                'order_setor' => $s,
            ]);
    }

    /** Filter status setor dari query (hanya saat f=setor dan valid), selain itu bawaan per tab. */
    private function statusSetorDipakai(string $tab, ?string $f, mixed $statusSetor): array
    {
        if ($f === 'setor' && in_array($statusSetor, self::SETOR_VALID, true)) {
            return [$statusSetor];
        }

        return $tab === 'berjalan' ? self::SETOR_BERJALAN : self::SETOR_RIWAYAT;
    }
}
