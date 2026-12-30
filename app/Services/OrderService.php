<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Layanan siklus hidup pesanan marketplace (serah terima, penyelesaian, dan pembatalan).
 */
class OrderService
{
    public function __construct(
        private readonly OrderCheckoutService $checkoutService,
    ) {}

    /** Delegasi kompatibilitas ke OrderCheckoutService. */
    public function loadCheckoutContext(Listing $listing, User $user): array
    {
        return $this->checkoutService->loadCheckoutContext($listing, $user);
    }

    public function createOrder(Listing $listing, User $buyer, array $data): Order
    {
        return $this->checkoutService->createOrder($listing, $buyer, $data);
    }

    /** Ambil pesanan berdasarkan order_number dan pastikan user memiliki peran yang diizinkan. */
    public function findAuthorizedOrder(string $orderNumber, int $userId, string $role, array $with, string $forbiddenMessage): Order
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

    /** Tandai pesanan sudah diserahkan oleh penjual secara atomik. */
    public function markDiserahkan(Order $order): bool
    {
        $berubah = DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($lockedOrder->status !== Order::STATUS_DIBAYAR) {
                return false;
            }

            $lockedOrder->update([
                'status'              => Order::STATUS_DISERAHKAN,
                'seller_confirmed_at' => now(),
                'auto_complete_at'    => now()->addDays(3),
            ]);

            return true;
        });

        if ($berubah) {
            $order->refresh();
            app(MarketplaceNotificationService::class)->pesananDiserahkan($order);
        }

        return $berubah;
    }

    /** Konfirmasi penerimaan barang oleh pembeli, selesaikan order, dan berikan poin. */
    public function markDiterima(Order $order): bool
    {
        $berubah = DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($lockedOrder->status !== Order::STATUS_DISERAHKAN) {
                return false;
            }

            $lockedOrder->update([
                'status'             => Order::STATUS_SELESAI,
                'buyer_confirmed_at' => now(),
            ]);

            $lockedOrder->listing?->update(['status' => Listing::TERJUAL]);

            if ($lockedOrder->seller?->profile) {
                $lockedOrder->seller->profile->increment('total_sold');
                $lockedOrder->seller->profile->increment('total_points', 50);
            }

            $lockedOrder->buyer?->profile?->increment('total_points', 30);

            return true;
        });

        if ($berubah) {
            $order->refresh();
            app(MarketplaceNotificationService::class)->pesananSelesai($order, false);
        }

        return $berubah;
    }

    /** Batalkan pesanan sebelum serah terima, aktifkan kembali listing, dan gagalkan payment menunggu. */
    public function cancelOrder(Order $order, User $actor, ?string $reasonInput): bool
    {
        $berubah = DB::transaction(function () use ($order, $actor, $reasonInput) {
            $lockedOrder = Order::with(['listing', 'payment'])->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $lockedOrder->canBeCancelled()) {
                return false;
            }

            $defaultReason = (int) $actor->id === (int) $lockedOrder->buyer_id
                ? 'Dibatalkan oleh pembeli'
                : 'Dibatalkan oleh penjual';
            $trimmed = trim((string) ($reasonInput ?? ''));

            $lockedOrder->update([
                'status'        => Order::STATUS_DIBATALKAN,
                'cancelled_at'  => now(),
                'cancel_reason' => $trimmed !== '' ? $trimmed : $defaultReason,
            ]);

            $lockedOrder->listing?->update(['status' => Listing::AKTIF]);

            if ($lockedOrder->payment && $lockedOrder->payment->status === Payment::STATUS_MENUNGGU) {
                $lockedOrder->payment->update(['status' => Payment::STATUS_GAGAL]);
            }

            return true;
        });

        if ($berubah) {
            $order->refresh();
            app(MarketplaceNotificationService::class)->pesananDibatalkan($order, $actor);
        }

        return $berubah;
    }
}
