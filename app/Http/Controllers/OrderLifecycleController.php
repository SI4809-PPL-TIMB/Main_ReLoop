<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * 7.2.2 — Controller siklus hidup pesanan: serah terima, konfirmasi terima, dan pembatalan (PPLTIMB-99).
 */
class OrderLifecycleController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
    ) {}

    /** Penjual menandai barang pesanan telah diserahkan. */
    public function markDiserahkan(Request $request, string $orderNumber): JsonResponse|RedirectResponse
    {
        $order = $this->orderService->findAuthorizedOrder(
            $orderNumber,
            (int) $request->user()->id,
            'seller',
            ['listing', 'seller.profile', 'buyer.profile', 'payment'],
            'Hanya penjual yang dapat menandai barang telah diserahkan.'
        );

        if (! $this->orderService->markDiserahkan($order)) {
            return $this->tolak($request, 'Hanya pesanan yang sudah dibayar yang dapat diserahkan.');
        }

        return $this->berhasil(
            $request,
            $order,
            'Barang berhasil ditandai diserahkan. Menunggu konfirmasi pembeli.',
            'Barang berhasil ditandai diserahkan. Pembeli diberi waktu 3 hari untuk konfirmasi.'
        );
    }

    /** Pembeli mengonfirmasi penerimaan barang dan menyelesaikan pesanan. */
    public function markDiterima(Request $request, string $orderNumber): JsonResponse|RedirectResponse
    {
        $order = $this->orderService->findAuthorizedOrder(
            $orderNumber,
            (int) $request->user()->id,
            'buyer',
            ['listing', 'seller.profile', 'buyer.profile', 'payment'],
            'Hanya pembeli yang dapat mengonfirmasi penerimaan barang.'
        );

        if (! $this->orderService->markDiterima($order)) {
            return $this->tolak($request, 'Pesanan belum diserahkan oleh penjual.');
        }

        return $this->berhasil(
            $request,
            $order,
            'Pesanan selesai! Dana telah dicairkan ke penjual.',
            'Pesanan selesai! Dana telah diteruskan ke penjual. Terima kasih telah bertransaksi di ReLoop.'
        );
    }

    /** Batalkan pesanan sebelum serah terima barang. */
    public function cancel(Request $request, string $orderNumber): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $order = $this->orderService->findAuthorizedOrder(
            $orderNumber,
            (int) $user->id,
            'participant',
            ['listing', 'payment'],
            'Anda tidak memiliki akses untuk membatalkan pesanan ini.'
        );

        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        if (! $this->orderService->cancelOrder($order, $user, $validated['reason'] ?? null)) {
            return $this->tolak($request, 'Pesanan yang sudah diserahkan atau selesai tidak dapat dibatalkan.');
        }

        return $this->berhasil($request, $order, 'Pesanan berhasil dibatalkan.', 'Pesanan berhasil dibatalkan.');
    }

    private function tolak(Request $request, string $pesan): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $pesan], 422)
            : back()->withErrors(['order' => $pesan]);
    }

    private function berhasil(Request $request, Order $order, string $pesanJson, string $pesanFlash): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $pesanJson, 'order' => $order], 200)
            : redirect()->route('order.show', $order->order_number)->with('success', $pesanFlash);
    }
}
