<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrderCreateRequest;
use App\Models\Listing;
use App\Models\Order;
use App\Services\MidtransService;
use App\Services\OrderCheckoutService;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * 7.1.3 — Controller checkout dan pembayaran Midtrans Snap pesanan marketplace.
 */
class OrderController extends Controller
{
    public function __construct(
        private readonly OrderCheckoutService $checkoutService,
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

        return view('pesanan.checkout', $this->checkoutService->loadCheckoutContext($listing, $request->user()));
    }

    /** Buat order baru dengan status menunggu_bayar dan kunci status barang menjadi dipesan. */
    public function store(OrderCreateRequest $request, Listing $listing): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        if ((int) $user->id === (int) $listing->user_id) {
            abort(403, 'Anda tidak dapat membeli barang milik sendiri.');
        }

        try {
            $order = $this->checkoutService->createOrder($listing, $user, $request->validated());
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->withErrors(['order' => $e->getMessage()]);
        }

        return $request->expectsJson()
            ? response()->json(['message' => 'Pesanan berhasil dibuat, barang telah dikunci.', 'order' => $order], 201)
            : redirect()->route('order.show', $order->order_number)->with('success', 'Pesanan berhasil dibuat. Silakan selesaikan pembayaran.');
    }

    /** Tampilkan detail status pesanan. */
    public function show(Request $request, string $orderNumber): JsonResponse|View
    {
        $order = $this->orderService->findAuthorizedOrder(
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
        $order = $this->orderService->findAuthorizedOrder(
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
        $order = $this->orderService->findAuthorizedOrder(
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
}
