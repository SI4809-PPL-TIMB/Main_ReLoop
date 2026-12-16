<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrderSetorRequest;
use App\Models\MitraPengepul;
use App\Models\OrderSetor;
use App\Services\MidtransService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 9.1.2 · Controller Order Setor Sampah Daur Ulang (PPLTIMB-170).
 */
class OrderSetorController extends Controller
{
    /**
     * Tampilkan form pembuatan order setor ke mitra pengepul tertentu.
     */
    public function create(Request $request, MitraPengepul $mitra): View
    {
        $this->ensureMitraTerverifikasi($mitra);

        $mitra->load(['kelurahan.kecamatan.kabupaten', 'area', 'harga.category', 'jam']);

        $user = $request->user();
        $kelurahan = $user->profile?->kelurahan;
        $kecamatanId = $kelurahan?->kecamatan_id;

        // Opsi jemput hanya jika mitra punya layanan jemput DAN alamat user masuk area layanan mitra
        $bisaJemput = $mitra->layanan_jemput && $kecamatanId && $mitra->area->contains('id', $kecamatanId);

        // Kategori sampah yang diterima mitra (beserta harga per kg)
        $daftarHarga = $mitra->harga->filter(fn ($h) => $h->harga_per_kg > 0);

        if ($daftarHarga->isEmpty()) {
            abort(404, 'Mitra belum mengatur harga untuk kategori daur ulang');
        }

        // Pilihan awal jenis sampah (bisa lewat query ?kategori=id atau bawaan pertama)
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

    /**
     * Simpan order setoran ke database dengan status awal 'menunggu' dan harga per kg terkunci.
     */
    public function store(OrderSetorRequest $request, MitraPengepul $mitra): RedirectResponse
    {
        $this->ensureMitraTerverifikasi($mitra);

        // Kunci harga per kg dari mitra_harga saat ini
        $mitraHarga = $mitra->harga()->where('category_id', $request->category_id)->firstOrFail();
        $hargaTerkunci = $mitraHarga->harga_per_kg;

        $perkiraanBerat = (float) $request->perkiraan_berat;
        $totalEstimasi = (int) round($perkiraanBerat * $hargaTerkunci);

        $user = $request->user();
        $kelurahan = $user->profile?->kelurahan;
        $alamatJemput = $request->metode === OrderSetor::METODE_JEMPUT
            ? $kelurahan?->breadcrumb()
            : null;

        $order = OrderSetor::create([
            'order_number'    => OrderSetor::generateOrderNumber(),
            'user_id'         => $user->id,
            'mitra_id'        => $mitra->id,
            'category_id'     => (int) $request->category_id,
            'perkiraan_berat' => $perkiraanBerat,
            'harga_per_kg'    => $hargaTerkunci,
            'total_estimasi'  => $totalEstimasi,
            'metode'          => $request->metode,
            'alamat_jemput'   => $alamatJemput,
            'patokan'         => $request->patokan ?: $user->profile?->patokan,
            'catatan'         => $request->catatan,
            'status'          => OrderSetor::STATUS_MENUNGGU,
        ]);

        app(NotificationService::class)->orderSetorMasuk($order);

        return redirect()
            ->route('setor.show', $order->order_number)
            ->with('status', 'Order setoran berhasil dibuat! Pengepul akan segera meninjau pesananmu.');
    }

    /**
     * Halaman detail dan pelacakan status order setoran.
     */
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

        // Otorisasi: hanya customer pemilik, mitra yang bersangkutan, atau admin
        if (! $order->isCustomer($user) && ! $order->isMitra($user) && ! $user->isAdmin()) {
            abort(403, 'Anda tidak memiliki akses ke pesanan setoran ini.');
        }

        // 9.3 · Webhook Midtrans tidak sampai ke localhost, jadi cek status transaksi yang masih menunggu.
        if ($order->pembayaran?->snap_token && ! app()->environment('testing')) {
            app(MidtransService::class)->syncSetorWithMidtrans($order);
            $order->load('pembayaran');
        }

        return view('setor.show', [
            'order' => $order,
        ]);
    }

    /**
     * Batalkan order setor (hanya jika masih berstatus menunggu).
     */
    public function cancel(Request $request, string $orderNumber): RedirectResponse
    {
        $order = OrderSetor::where('order_number', $orderNumber)->firstOrFail();
        $user = $request->user();

        if (! $order->isCustomer($user)) {
            abort(403, 'Hanya pembuat order yang dapat membatalkan pesanan ini.');
        }

        if (! $order->canBeCancelled()) {
            return back()->with('error', 'Pesanan setoran sudah diproses dan tidak dapat dibatalkan.');
        }

        $validated = $request->validate([
            'alasan' => ['nullable', 'string', 'max:255'],
        ]);

        $order->update([
            'status'        => OrderSetor::STATUS_DIBATALKAN,
            'cancelled_at'  => now(),
            'cancel_reason' => $validated['alasan'] ?? 'Dibatalkan oleh customer.',
        ]);

        app(NotificationService::class)->orderSetorDibatalkan($order);

        return redirect()
            ->route('setor.show', $order->order_number)
            ->with('status', 'Order setoran telah dibatalkan.');
    }

    /**
     * 9.3.2 · Penyetor mengonfirmasi uang setoran sudah diterima; order setor menjadi selesai.
     */
    public function konfirmasi(Request $request, string $orderNumber): RedirectResponse
    {
        $hasil = DB::transaction(function () use ($request, $orderNumber) {
            $order = OrderSetor::with('pembayaran')->where('order_number', $orderNumber)->lockForUpdate()->firstOrFail();

            abort_unless($order->isCustomer($request->user()), 403, 'Hanya penyetor yang dapat mengonfirmasi pembayaran.');

            if (! $order->canBeCompleted()) {
                return [false, $order];
            }

            $order->update(['status' => OrderSetor::STATUS_SELESAI, 'completed_at' => now()]);

            return [true, $order];
        });

        [$ok, $order] = $hasil;
        if (! $ok) {
            return back()->with('error', 'Pembayaran setoran belum tercatat, jadi belum bisa dikonfirmasi.');
        }

        app(NotificationService::class)->orderSetorSelesai($order);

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
