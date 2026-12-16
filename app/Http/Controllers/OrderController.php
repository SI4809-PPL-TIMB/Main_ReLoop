<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrderCreateRequest;
use App\Models\Listing;
use App\Models\Order;
use App\Services\MidtransService;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * 7.1.3 & 7.2.2 — Controller checkout, pembayaran Snap, dan kelola pesanan marketplace.
 */
class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
    ) {}

    /** Tampilkan halaman checkout untuk barang (7.1.7). */
    public function checkout(Request $request, Listing $listing): View|RedirectResponse
    {
        if ((int) $request->user()->id === (int) $listing->user_id) {
            return redirect()->route('barang.detail', $listing)
                ->with('error', 'Anda tidak dapat membeli barang milik sendiri.');
        }

        if ($listing->status !== Listing::AKTIF) {
            return redirect()->route('barang.detail', $listing)
                ->with('error', 'Barang ini tidak tersedia untuk dibeli.');
        }

        return view('pesanan.checkout', $this->orderService->loadCheckoutContext($listing, $request->user()));
    }

    /** Buat order baru dengan status menunggu_bayar dan kunci status barang menjadi dipesan. */
    public function store(OrderCreateRequest $request, Listing $listing): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        if ((int) $user->id === (int) $listing->user_id) {
            abort(403, 'Anda tidak dapat membeli barang milik sendiri.');
        }

        try {
            $order = $this->orderService->createOrder($listing, $user, $request->validated());
        } catch (\DomainException $e) {
            return $this->tolak($request, $e->getMessage());
        }

        return $this->berhasil(
            $request,
            $order,
            'Pesanan berhasil dibuat, barang telah dikunci.',
            'Pesanan berhasil dibuat. Silakan selesaikan pembayaran.',
            201
        );
    }

    /** Tampilkan detail status pesanan. */
    public function show(Request $request, string $orderNumber): JsonResponse|View
    {
        $order = $this->findAuthorizedOrder(
            $orderNumber,
            (int) $request->user()->id,
            'participant',
            ['listing.primaryPhoto', 'payment', 'seller.profile', 'buyer.profile'],
            'Anda tidak memiliki akses ke pesanan ini.'
        );

        return $request->expectsJson()
            ? response()->json(['order' => $order])
            : view('pesanan.detail', compact('order'));
    }

    /** Halaman status pembayaran pesanan (sukses, menunggu, gagal/kedaluwarsa). */
    public function paymentStatus(Request $request, string $orderNumber, MidtransService $midtransService): JsonResponse|View
    {
        $relations = ['listing.primaryPhoto', 'payment', 'seller.profile', 'buyer.profile'];
        $order = $this->findAuthorizedOrder(
            $orderNumber,
            (int) $request->user()->id,
            'participant',
            $relations,
            'Anda tidak memiliki akses ke pesanan ini.'
        );

        if ($order->status === Order::STATUS_MENUNGGU_BAYAR && ($order->payment?->snap_token || ! app()->environment('testing'))) {
            $midtransService->syncOrderWithMidtrans($order);
            $order->refresh()->load($relations);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'order_number' => $order->order_number,
                'status'       => $order->status,
                'is_paid'      => $order->status === Order::STATUS_DIBAYAR,
                'order'        => $order,
            ]);
        }

        return view('pesanan.status', compact('order'));
    }

    /** Dapatkan Snap Token Midtrans untuk pembayaran pesanan. */
    public function getSnapToken(Request $request, string $orderNumber, MidtransService $midtransService): JsonResponse
    {
        $order = $this->findAuthorizedOrder(
            $orderNumber,
            (int) $request->user()->id,
            'buyer',
            ['listing', 'buyer.profile', 'payment'],
            'Hanya pembeli yang dapat melakukan pembayaran.'
        );

        if ($order->status !== Order::STATUS_MENUNGGU_BAYAR) {
            return response()->json(['message' => 'Pesanan ini tidak dalam status menunggu pembayaran.'], 422);
        }

        try {
            $snapData = $midtransService->createSnapToken($order);

            return response()->json([
                'token'        => $snapData['token'],
                'redirect_url' => $snapData['redirect_url'],
                'client_key'   => config('services.midtrans.client_key'),
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        } catch (\Throwable $e) {
            Log::error('Gagal meminta Snap token', ['order_number' => $order->order_number, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'Terjadi kesalahan saat memproses pembayaran.'], 502);
        }
    }

    /** 7.2.2 — Penjual menandai barang pesanan telah diserahkan (PPLTIMB-99). */
    public function markDiserahkan(Request $request, string $orderNumber): JsonResponse|RedirectResponse
    {
        $order = $this->findAuthorizedOrder(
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

    /** 7.2.2 — Pembeli mengonfirmasi penerimaan barang dan menyelesaikan pesanan (PPLTIMB-99). */
    public function markDiterima(Request $request, string $orderNumber): JsonResponse|RedirectResponse
    {
        $order = $this->findAuthorizedOrder(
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

    /** 7.2.2 — Batalkan pesanan sebelum serah terima barang (PPLTIMB-99). */
    public function cancel(Request $request, string $orderNumber): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $order = $this->findAuthorizedOrder(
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

    private function berhasil(Request $request, Order $order, string $pesanJson, string $pesanFlash, int $status = 200): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $pesanJson, 'order' => $order], $status)
            : redirect()->route('order.show', $order->order_number)->with('success', $pesanFlash);
    }

    private function findAuthorizedOrder(string $orderNumber, int $userId, string $role, array $with, string $forbiddenMessage): Order
    {
        $order = Order::with($with)->where('order_number', $orderNumber)->firstOrFail();

        $allowed = match ($role) {
            'buyer'  => (int) $order->buyer_id === $userId,
            'seller' => (int) $order->seller_id === $userId,
            default  => (int) $order->buyer_id === $userId || (int) $order->seller_id === $userId,
        };

        if (! $allowed) {
            abort(403, $forbiddenMessage);
        }

        return $order;
    }
}
