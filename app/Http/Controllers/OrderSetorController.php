<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrderSetorRequest;
use App\Models\MitraPengepul;
use App\Models\OrderSetor;
use App\Services\MidtransService;
use App\Services\OrderSetorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 9.1.2 · Controller Order Setor Sampah Daur Ulang (PPLTIMB-170).
 */
class OrderSetorController extends Controller
{
    public function __construct(
        private readonly OrderSetorService $setorService,
    ) {}

    /** Tampilkan form pembuatan order setor ke mitra pengepul tertentu. */
    public function create(Request $request, MitraPengepul $mitra): View
    {
        $this->ensureMitraTerverifikasi($mitra);
        $mitra->load(['kelurahan.kecamatan.kabupaten', 'area', 'harga.category', 'jam']);

        $daftarHarga = $mitra->harga->filter(fn ($h) => $h->harga_per_kg > 0);
        if ($daftarHarga->isEmpty()) {
            abort(404, 'Mitra belum mengatur harga untuk kategori daur ulang');
        }

        $user = $request->user();
        $kelurahan = $user->profile?->kelurahan;
        $kecamatanId = $kelurahan?->kecamatan_id;
        $bisaJemput = $mitra->layanan_jemput && $kecamatanId && $mitra->area->contains('id', $kecamatanId);

        $kategoriPilihan = $request->query('kategori')
            ? $daftarHarga->firstWhere('category_id', (int) $request->query('kategori'))
            : $daftarHarga->first();

        return view('setor.create', [
            'mitra'           => $mitra,
            'daftarHarga'     => $daftarHarga,
            'kategoriPilihan' => $kategoriPilihan ?? $daftarHarga->first(),
            'bisaJemput'      => $bisaJemput,
            'kelurahan'       => $kelurahan,
            'patokan'         => $user->profile?->patokan,
        ]);
    }

    /** Simpan order setoran ke database dengan status awal 'menunggu' dan harga per kg terkunci. */
    public function store(OrderSetorRequest $request, MitraPengepul $mitra): RedirectResponse
    {
        $this->ensureMitraTerverifikasi($mitra);
        $order = $this->setorService->createOrder($request->user(), $mitra, $request->validated());

        return redirect()
            ->route('setor.show', $order->order_number)
            ->with('status', 'Order setoran berhasil dibuat! Pengepul akan segera meninjau pesananmu.');
    }

    /** Halaman detail dan pelacakan status order setoran. */
    public function show(Request $request, string $orderNumber): View
    {
        $order = OrderSetor::with([
            'mitra.kelurahan.kecamatan.kabupaten',
            'mitra.user',
            'category',
            'pembayaran',
            'user.profile.kelurahan.kecamatan.kabupaten',
        ])->where('order_number', $orderNumber)->firstOrFail();

        $user = $request->user();
        if (! $order->isCustomer($user) && ! $order->isMitra($user) && ! $user->isAdmin()) {
            abort(403, 'Anda tidak memiliki akses ke pesanan setoran ini.');
        }

        if ($order->pembayaran?->snap_token && ! app()->environment('testing')) {
            app(MidtransService::class)->syncSetorWithMidtrans($order);
            $order->load('pembayaran');
        }

        return view('setor.show', ['order' => $order]);
    }

    /** Batalkan order setor (hanya jika masih berstatus menunggu). */
    public function cancel(Request $request, string $orderNumber): RedirectResponse
    {
        $order = OrderSetor::where('order_number', $orderNumber)->firstOrFail();
        if (! $order->isCustomer($request->user())) {
            abort(403, 'Hanya pembuat order yang dapat membatalkan pesanan ini.');
        }

        $validated = $request->validate(['alasan' => ['nullable', 'string', 'max:255']]);

        if (! $this->setorService->cancelOrder($order, $validated['alasan'] ?? null)) {
            return back()->with('error', 'Pesanan setoran sudah diproses dan tidak dapat dibatalkan.');
        }

        return redirect()
            ->route('setor.show', $order->order_number)
            ->with('status', 'Order setoran telah dibatalkan.');
    }

    /** 9.3.2 · Penyetor mengonfirmasi uang setoran sudah diterima; order setor menjadi selesai. */
    public function konfirmasi(Request $request, string $orderNumber): RedirectResponse
    {
        [$ok, $order] = $this->setorService->konfirmasiSelesai($request->user(), $orderNumber);

        if (! $ok) {
            return back()->with('error', 'Pembayaran setoran belum tercatat, jadi belum bisa dikonfirmasi.');
        }

        return redirect()
            ->route('setor.show', $order->order_number)
            ->with('status', 'Terima kasih! Setoran selesai.');
    }

    private function ensureMitraTerverifikasi(MitraPengepul $mitra): void
    {
        if ($mitra->status !== MitraPengepul::TERVERIFIKASI) {
            abort(404, 'Mitra belum terverifikasi');
        }
    }
}
