<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\WilayahKabupaten;
use App\Models\WilayahKecamatan;
use App\Models\WilayahKelurahan;
use Illuminate\Support\Facades\DB;

/**
 * Layanan transaksi dan siklus hidup pesanan marketplace (checkout, serah terima, pembatalan).
 */
class OrderService
{
    /** Siapkan data konteks halaman checkout untuk listing dan pembeli. */
    public function loadCheckoutContext(Listing $listing, User $user): array
    {
        $listing->load(['primaryPhoto', 'user.profile.kelurahan']);

        $acceptedOffer = Offer::whereHas('conversation', function ($q) use ($listing, $user) {
            $q->where('listing_id', $listing->id)->where('buyer_id', $user->id);
        })->whereIn('status', ['diterima', 'accepted'])->latest()->first();

        $isOffer = (bool) $acceptedOffer;
        $agreedPrice = $acceptedOffer ? (int) $acceptedOffer->amount : (int) $listing->price;
        $platformFee = (int) round($agreedPrice * Payment::KOMISI_RATE);

        $user->load(['profile.kelurahan.kecamatan.kabupaten']);
        $kecamatan = $user->profile?->kelurahan?->kecamatan;

        return [
            'listing'       => $listing,
            'agreedPrice'   => $agreedPrice,
            'isOffer'       => $isOffer,
            'platformFee'   => $platformFee,
            'user'          => $user,
            'acceptedOffer' => $acceptedOffer,
            'kecamatans'    => $kecamatan?->kabupaten_id
                ? WilayahKecamatan::where('kabupaten_id', $kecamatan->kabupaten_id)->orderBy('nama')->get(['id', 'nama'])
                : collect(),
            'kelurahans'    => $kecamatan?->id
                ? WilayahKelurahan::where('kecamatan_id', $kecamatan->id)->orderBy('nama')->get(['id', 'nama'])
                : collect(),
            'kabupatens'    => WilayahKabupaten::orderBy('nama')->get(['id', 'nama']),
        ];
    }

    /** Buat pesanan menunggu bayar secara atomik dan kunci listing menjadi dipesan. */
    public function createOrder(Listing $listing, User $buyer, array $data): Order
    {
        $agreedPrice = $this->resolveAgreedPrice($listing, (int) $buyer->id, $data['offer_id'] ?? null);

        $order = DB::transaction(function () use ($listing, $buyer, $data, $agreedPrice) {
            $lockedListing = Listing::where('id', $listing->id)->lockForUpdate()->firstOrFail();

            if ($lockedListing->status !== Listing::AKTIF) {
                throw new \DomainException('Barang ini sudah tidak tersedia atau sedang dipesan.');
            }

            $lockedListing->update(['status' => Listing::DIPESAN]);

            $order = Order::create([
                'order_number'     => Order::generateOrderNumber(),
                'listing_id'       => $lockedListing->id,
                'buyer_id'         => $buyer->id,
                'seller_id'        => $lockedListing->user_id,
                'agreed_price'     => $agreedPrice,
                'delivery_method'  => $data['delivery_method'] ?? null,
                'delivery_address' => $data['delivery_address'] ?? null,
                'status'           => Order::STATUS_MENUNGGU_BAYAR,
            ]);

            Payment::create([
                'order_id'     => $order->id,
                'amount'       => $agreedPrice,
                'platform_fee' => round($agreedPrice * Payment::KOMISI_RATE),
                'status'       => Payment::STATUS_MENUNGGU,
            ]);

            return $order;
        });

        $order->load(['listing.primaryPhoto', 'payment', 'seller.profile', 'buyer.profile']);
        app(NotificationService::class)->pesananDibuat($order);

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
            app(NotificationService::class)->pesananDiserahkan($order);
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
            app(NotificationService::class)->pesananSelesai($order, false);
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
            app(NotificationService::class)->pesananDibatalkan($order, $actor);
        }

        return $berubah;
    }

    /** Tentukan harga disepakati dari listing atau tawaran yang diterima untuk pembeli terkait. */
    public function resolveAgreedPrice(Listing $listing, int $userId, mixed $offerId): float
    {
        if (! $offerId) {
            return (float) $listing->price;
        }

        $offer = Offer::with('conversation')
            ->where('id', (int) $offerId)
            ->where('status', 'diterima')
            ->first();

        if (
            $offer?->conversation
            && (int) $offer->conversation->listing_id === (int) $listing->id
            && (int) $offer->conversation->buyer_id === $userId
        ) {
            return (float) $offer->amount;
        }

        return (float) $listing->price;
    }
}
