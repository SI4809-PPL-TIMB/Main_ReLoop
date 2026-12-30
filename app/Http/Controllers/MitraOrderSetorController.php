<?php

namespace App\Http\Controllers;

use App\Http\Requests\JadwalPenjemputanRequest;
use App\Http\Requests\TimbangOrderSetorRequest;
use App\Http\Requests\TolakOrderSetorRequest;
use App\Models\MitraPengepul;
use App\Models\OrderSetor;
use App\Services\MidtransService;
use App\Services\OrderSetorNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 9.2.2 · Backend proses order setor sisi pengepul (PPLTIMB-189 / PPLTIMB-178).
 * Dilindungi middleware peran:pengepul dari 8.1 + pengecekan kepemilikan mitra.
 */
class MitraOrderSetorController extends Controller
{
    /**
     * Daftar order setor masuk milik pengepul yang sedang login.
     */
    public function index(Request $request): View|JsonResponse
    {
        $mitra = $this->mitra($request);

        $status = $request->query('status');
        $metode = $request->query('metode');
        $cari = trim((string) $request->query('q', ''));

        $orders = OrderSetor::query()
            ->milikMitra($mitra)
            ->with(['user.profile.kelurahan.kecamatan', 'category'])
            ->when(
                $status && array_key_exists($status, OrderSetor::STATUS),
                fn ($q) => $q->where('status', $status)
            )
            ->when(
                $metode && array_key_exists($metode, OrderSetor::METODE),
                fn ($q) => $q->where('metode', $metode)
            )
            ->when($cari !== '', function ($q) use ($cari) {
                $like = '%' . $cari . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('order_number', 'like', $like)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like))
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like));
                });
            })
            ->orderByRaw("CASE WHEN status = ? THEN 0 ELSE 1 END", [OrderSetor::STATUS_MENUNGGU])
            ->latest()
            ->get();

        $ringkasan = [
            'semua'    => OrderSetor::milikMitra($mitra)->count(),
            'menunggu' => OrderSetor::milikMitra($mitra)->where('status', OrderSetor::STATUS_MENUNGGU)->count(),
            'diterima' => OrderSetor::milikMitra($mitra)->where('status', OrderSetor::STATUS_DITERIMA)->count(),
            'ditimbang' => OrderSetor::milikMitra($mitra)->where('status', OrderSetor::STATUS_DITIMBANG)->count(),
            'diproses' => OrderSetor::milikMitra($mitra)->whereIn('status', [OrderSetor::STATUS_DITERIMA, OrderSetor::STATUS_DITIMBANG])->count(),
            'selesai'  => OrderSetor::milikMitra($mitra)->where('status', OrderSetor::STATUS_SELESAI)->count(),
            'ditolak'  => OrderSetor::milikMitra($mitra)->where('status', OrderSetor::STATUS_DITOLAK)->count(),
        ];

        $data = [
            'mitra'     => $mitra,
            'orders'    => $orders,
            'ringkasan' => $ringkasan,
            'filter'    => [
                'status' => $status,
                'metode' => $metode,
                'q'      => $cari,
            ],
        ];

        if ($request->wantsJson() || ! view()->exists('mitra.order-setor.index')) {
            return response()->json($data);
        }

        return view('mitra.order-setor.index', $data);
    }

    /**
     * Detail satu order setor milik pengepul.
     */
    public function show(Request $request, string $orderNumber): View|JsonResponse
    {
        $order = $this->orderMilikMitra($request, $orderNumber);
        $order->load(['user.profile.kelurahan.kecamatan.kabupaten', 'category', 'mitra.kelurahan.kecamatan.kabupaten']);

        if ($request->wantsJson() || ! view()->exists('mitra.order-setor.show')) {
            return response()->json(['order' => $order]);
        }

        return view('mitra.order-setor.show', ['order' => $order]);
    }

    /**
     * Terima order setor (menunggu -> diterima).
     */
    public function terima(Request $request, string $orderNumber): RedirectResponse|JsonResponse
    {
        $mitra = $this->mitra($request);

        $hasil = DB::transaction(function () use ($mitra, $orderNumber) {
            $order = $this->findAndAuthorizeForUpdate($mitra, $orderNumber);

            if (! $order->canBeAccepted()) {
                return ['ok' => false, 'order' => $order, 'pesan' => 'Order hanya dapat diterima saat berstatus menunggu konfirmasi.'];
            }

            $order->update([
                'status'       => OrderSetor::STATUS_DITERIMA,
                'confirmed_at' => now(),
            ]);

            return ['ok' => true, 'order' => $order->fresh(), 'pesan' => 'Order setor berhasil diterima.'];
        });

        if ($hasil['ok']) {
            app(OrderSetorNotificationService::class)->orderSetorDiterima($hasil['order']);
        }

        return $this->respondAction($request, $hasil);
    }

    /**
     * Tolak order setor dengan alasan wajib (menunggu -> ditolak).
     */
    public function tolak(TolakOrderSetorRequest $request, string $orderNumber): RedirectResponse|JsonResponse
    {
        $mitra = $this->mitra($request);
        $alasan = trim($request->validated('alasan'));

        $hasil = DB::transaction(function () use ($mitra, $orderNumber, $alasan) {
            $order = $this->findAndAuthorizeForUpdate($mitra, $orderNumber);

            if (! $order->canBeRejected()) {
                return ['ok' => false, 'order' => $order, 'pesan' => 'Order hanya dapat ditolak saat berstatus menunggu konfirmasi.'];
            }

            $order->update([
                'status'        => OrderSetor::STATUS_DITOLAK,
                'cancel_reason' => $alasan,
                'cancelled_at'  => now(),
            ]);

            return ['ok' => true, 'order' => $order->fresh(), 'pesan' => 'Order setor ditolak dan alasan telah dikirim ke penyetor.'];
        });

        if ($hasil['ok']) {
            app(OrderSetorNotificationService::class)->orderSetorDitolak($hasil['order']);
        }

        return $this->respondAction($request, $hasil);
    }

    /**
     * Atur atau perbarui jadwal penjemputan (hanya untuk metode Jemput pada status diterima).
     */
    public function jadwal(JadwalPenjemputanRequest $request, string $orderNumber): RedirectResponse|JsonResponse
    {
        $mitra = $this->mitra($request);
        $data = $request->validated();

        $hasil = DB::transaction(function () use ($mitra, $orderNumber, $data) {
            $order = $this->findAndAuthorizeForUpdate($mitra, $orderNumber);

            if (! $order->isJemput()) {
                return ['ok' => false, 'order' => $order, 'pesan' => 'Jadwal penjemputan hanya berlaku untuk order dengan metode Jemput.'];
            }

            if (! $order->canSetPickupSchedule()) {
                return ['ok' => false, 'order' => $order, 'pesan' => 'Jadwal penjemputan hanya dapat diatur saat order berstatus diterima.'];
            }

            $order->update([
                'jadwal_jemput_tanggal' => $data['tanggal'],
                'jadwal_jemput_mulai'   => $data['jam_mulai'],
                'jadwal_jemput_selesai' => $data['jam_selesai'],
                'catatan_jemput'        => $data['catatan_jemput'] ?? null,
            ]);

            return ['ok' => true, 'order' => $order->fresh(), 'pesan' => 'Jadwal penjemputan berhasil disimpan.'];
        });

        if ($hasil['ok']) {
            app(OrderSetorNotificationService::class)->orderSetorJadwalDiatur($hasil['order']);
        }

        return $this->respondAction($request, $hasil);
    }

    /**
     * Input berat aktual & hitung nilai bayar menggunakan harga_per_kg terkunci dari 9.1 (diterima/ditimbang -> ditimbang).
     */
    public function timbang(TimbangOrderSetorRequest $request, string $orderNumber): RedirectResponse|JsonResponse
    {
        $mitra = $this->mitra($request);
        $data = $request->validated();

        $hasil = DB::transaction(function () use ($mitra, $orderNumber, $data) {
            $order = $this->findAndAuthorizeForUpdate($mitra, $orderNumber);

            if (! $order->canBeWeighed()) {
                return ['ok' => false, 'order' => $order, 'pesan' => 'Berat aktual hanya dapat diinput setelah order diterima pengepul.'];
            }

            $beratAktual = round((float) $data['berat_aktual'], 2);
            // Nilai bayar selalu memakai harga_per_kg yang dikunci saat order dibuat di 9.1.
            $nilaiBayar = $order->hitungNilaiBayar($beratAktual);

            $order->update([
                'status'          => OrderSetor::STATUS_DITIMBANG,
                'berat_aktual'    => $beratAktual,
                'total_aktual'    => $nilaiBayar,
                'metode_bayar'    => $data['metode_bayar'] ?? ($order->metode_bayar ?: OrderSetor::METODE_BAYAR_TUNAI),
                'catatan_timbang' => $data['catatan_timbang'] ?? null,
                'weighed_at'      => now(),
            ]);

            return ['ok' => true, 'order' => $order->fresh(), 'pesan' => 'Berat aktual dan nilai bayar berhasil disimpan.'];
        });

        if ($hasil['ok']) {
            app(OrderSetorNotificationService::class)->orderSetorDitimbang($hasil['order']);
        }

        return $this->respondAction($request, $hasil);
    }

    /**
     * 9.3.2 · Bayar setoran ke penyetor (PPLTIMB-201).
     * Tunai: langsung tercatat. Transfer: kembalikan Snap token Midtrans; status berubah lewat webhook.
     * Order baru selesai setelah penyetor mengonfirmasi penerimaan.
     */
    public function bayar(Request $request, string $orderNumber, MidtransService $midtrans): RedirectResponse|JsonResponse
    {
        $mitra = $this->mitra($request);

        $hasil = DB::transaction(function () use ($mitra, $orderNumber) {
            $order = $this->findAndAuthorizeForUpdate($mitra, $orderNumber);

            if (! $order->canBePaid()) {
                return ['ok' => false, 'order' => $order, 'pesan' => 'Pembayaran hanya bisa dilakukan setelah ditimbang dan belum dibayar.'];
            }

            if ($order->metode_bayar !== OrderSetor::METODE_BAYAR_TRANSFER) {
                $order->catatPembayaranTunai();

                return ['ok' => true, 'tunai' => true, 'order' => $order->fresh(), 'pesan' => 'Pembayaran tunai tercatat. Menunggu konfirmasi penyetor.'];
            }

            return ['ok' => true, 'tunai' => false, 'order' => $order];
        });

        if (! $hasil['ok'] || $hasil['tunai']) {
            if ($hasil['ok']) {
                app(OrderSetorNotificationService::class)->pembayaranSetoranTercatat($hasil['order']);
            }

            return $this->respondAction($request, $hasil);
        }

        try {
            $snap = $midtrans->createSetorSnapToken($hasil['order']);
        } catch (LockTimeoutException) {
            $pesan = 'Pembayaran sedang diproses. Tunggu sebentar lalu coba lagi.';

            return $request->wantsJson()
                ? response()->json(['message' => $pesan], 409)
                : back()->with('error', $pesan);
        } catch (\RuntimeException $e) {
            return $request->wantsJson()
                ? response()->json(['message' => $e->getMessage()], 502)
                : back()->with('error', $e->getMessage());
        }

        return $request->wantsJson() ? response()->json($snap) : redirect()->away($snap['redirect_url']);
    }

    private function mitra(Request $request): MitraPengepul
    {
        return MitraPengepul::where('user_id', $request->user()->id)->first()
            ?? abort(404, 'Data mitra untuk akun ini belum dibuat admin.');
    }

    private function orderMilikMitra(Request $request, string $orderNumber): OrderSetor
    {
        $mitra = $this->mitra($request);
        $order = OrderSetor::where('order_number', $orderNumber)->firstOrFail();

        abort_unless((int) $order->mitra_id === (int) $mitra->id, 403, 'Anda tidak berhak memproses order setor milik pengepul lain.');

        return $order;
    }

    private function findAndAuthorizeForUpdate(MitraPengepul $mitra, string $orderNumber): OrderSetor
    {
        $order = OrderSetor::where('order_number', $orderNumber)->lockForUpdate()->firstOrFail();

        abort_unless((int) $order->mitra_id === (int) $mitra->id, 403, 'Anda tidak berhak memproses order setor milik pengepul lain.');

        return $order;
    }

    private function respondAction(Request $request, array $hasil): RedirectResponse|JsonResponse
    {
        /** @var OrderSetor $order */
        $order = $hasil['order'];

        if ($request->wantsJson()) {
            return response()->json([
                'message' => $hasil['pesan'],
                'order'   => $order,
            ], $hasil['ok'] ? 200 : 422);
        }

        if (! $hasil['ok']) {
            return back()->with('error', $hasil['pesan']);
        }

        return redirect()
            ->route('mitra.order-setor.show', $order->order_number)
            ->with('status', $hasil['pesan']);
    }
}
