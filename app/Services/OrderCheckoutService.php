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
 * Layanan checkout dan pembuatan pesanan marketplace.
 */
class OrderCheckoutService
{
    /** Siapkan data konteks halaman checkout untuk listing dan pembeli. */
    public function loadCheckoutContext(Listing $listing, User $user): array
    {
        $listing->load(['primaryPhoto', 'user.profile.kelurahan']);

        $acceptedOffer = Offer::whereHas('conversation', function ($q) use ($listing, $user) {
            $q->where('listing_id', $listing->id)->where('buyer_id', $user->id);
        })->whereIn('status', ['diterima', 'accepted'])->latest()->first();

        $agreedPrice = $acceptedOffer ? (int) $acceptedOffer->amount : (int) $listing->price;

        $user->load(['profile.kelurahan.kecamatan.kabupaten']);
        $kecamatan = $user->profile?->kelurahan?->kecamatan;

        return [
            'listing'       => $listing,
            'agreedPrice'   => $agreedPrice,
            'isOffer'       => (bool) $acceptedOffer,
            'platformFee'   => (int) round($agreedPrice * Payment::KOMISI_RATE),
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
        app(MarketplaceNotificationService::class)->pesananDibuat($order);

        return $order;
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
