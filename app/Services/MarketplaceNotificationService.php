<?php

namespace App\Services;

use App\Models\Offer;
use App\Models\Order;
use App\Models\User;
use App\Notifications\AppNotification;

/**
 * Service notifikasi domain jual-beli barang bekas (6.2 tawaran, 7.1 & 7.2 pesanan dan pembayaran).
 */
class MarketplaceNotificationService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    // =========================================================================
    // 6.2 · Tawaran harga
    // =========================================================================

    /**
     * Kirim notifikasi saat tawaran baru (atau tawaran balik) diajukan.
     */
    public function tawaranMasuk(Offer $offer): void
    {
        $offer->loadMissing(['conversation.listing', 'conversation.buyer', 'conversation.seller', 'offerer']);
        $conversation = $offer->conversation;
        if (! $conversation) {
            return;
        }

        $isFromBuyer = (int) $offer->offerer_id === (int) $conversation->buyer_id;
        $recipient = $isFromBuyer ? $conversation->seller : $conversation->buyer;
        $offererName = $offer->offerer?->name ?? ($isFromBuyer ? 'Pembeli' : 'Penjual');
        $listingTitle = $conversation->listing?->title ?? 'barang';
        $nominal = $this->notifications->formatRupiah($offer->amount);

        $this->notifications->send(
            recipient: $recipient,
            category: AppNotification::CATEGORY_TAWARAN,
            event: $isFromBuyer ? 'tawaran_baru' : 'tawaran_balik',
            title: $isFromBuyer ? 'Tawaran baru masuk' : 'Penjual mengajukan tawaran balik',
            body: "{$offererName} menawar {$listingTitle} sebesar {$nominal}.",
            url: route('pesan.show', $conversation, false),
            targetType: 'offer',
            targetId: $offer->id,
            meta: [
                'conversation_id' => $conversation->id,
                'amount'          => (int) $offer->amount,
                'status'          => $offer->status,
            ],
        );
    }

    /**
     * Kirim notifikasi ke pengaju tawaran saat tawaran diterima atau ditolak.
     */
    public function tawaranDirespons(Offer $offer): void
    {
        $offer->loadMissing(['conversation.listing', 'offerer']);
        $conversation = $offer->conversation;
        if (! $conversation || ! $offer->offerer) {
            return;
        }

        $listingTitle = $conversation->listing?->title ?? 'barang';
        $nominal = $this->notifications->formatRupiah($offer->amount);
        $diterima = $offer->status === Offer::DITERIMA;

        $this->notifications->send(
            recipient: $offer->offerer,
            category: AppNotification::CATEGORY_TAWARAN,
            event: $diterima ? 'tawaran_diterima' : 'tawaran_ditolak',
            title: $diterima ? 'Tawaran diterima' : 'Tawaran ditolak',
            body: $diterima
                ? "Tawaranmu {$nominal} untuk {$listingTitle} diterima. Lanjutkan ke checkout sekarang."
                : "Tawaranmu {$nominal} untuk {$listingTitle} ditolak.",
            url: route('pesan.show', $conversation, false),
            targetType: 'offer',
            targetId: $offer->id,
            meta: [
                'conversation_id' => $conversation->id,
                'amount'          => (int) $offer->amount,
                'status'          => $offer->status,
            ],
        );
    }

    // =========================================================================
    // 7.1 & 7.2 · Pesanan dan Pembayaran
    // =========================================================================

    /**
     * Kirim notifikasi ke penjual saat pembeli membuat pesanan baru (menunggu bayar).
     */
    public function pesananDibuat(Order $order): void
    {
        $order->loadMissing(['listing', 'buyer', 'seller']);

        $buyerName = $order->buyer?->name ?? 'Pembeli';
        $listingTitle = $order->listing?->title ?? 'barang';
        $nominal = $this->notifications->formatRupiah($order->agreed_price);

        $this->notifications->send(
            recipient: $order->seller,
            category: AppNotification::CATEGORY_PESANAN,
            event: 'pesanan_dibuat',
            title: 'Pesanan baru masuk',
            body: "{$buyerName} membuat pesanan #{$order->order_number} untuk {$listingTitle} ({$nominal}). Menunggu pembayaran.",
            url: route('order.show', $order->order_number, false),
            targetType: 'order',
            targetId: $order->order_number,
            meta: ['status' => $order->status, 'amount' => (int) $order->agreed_price],
        );
    }

    /**
     * Kirim notifikasi pembayaran berhasil ke pembeli dan penjual.
     */
    public function pembayaranBerhasil(Order $order): void
    {
        $order->loadMissing(['listing', 'buyer', 'seller', 'payment']);

        $listingTitle = $order->listing?->title ?? 'barang';
        $nominal = $this->notifications->formatRupiah($order->agreed_price);
        $url = route('order.show', $order->order_number, false);

        $this->notifications->send(
            recipient: $order->buyer,
            category: AppNotification::CATEGORY_PEMBAYARAN,
            event: 'pembayaran_berhasil',
            title: 'Pembayaran berhasil dikonfirmasi',
            body: "Pembayaran pesanan #{$order->order_number} ({$listingTitle}) sebesar {$nominal} berhasil. Dana ditahan aman di ReLoop.",
            url: $url,
            targetType: 'payment',
            targetId: $order->order_number,
            meta: ['order_number' => $order->order_number, 'amount' => (int) $order->agreed_price],
        );

        $this->notifications->send(
            recipient: $order->seller,
            category: AppNotification::CATEGORY_PEMBAYARAN,
            event: 'pembayaran_diterima',
            title: 'Pesanan sudah dibayar pembeli',
            body: "Pesanan #{$order->order_number} ({$listingTitle}, {$nominal}) sudah lunas. Silakan siapkan serah terima barang.",
            url: $url,
            targetType: 'payment',
            targetId: $order->order_number,
            meta: ['order_number' => $order->order_number, 'amount' => (int) $order->agreed_price],
        );
    }

    /**
     * Kirim notifikasi saat pembayaran pesanan kedaluwarsa atau gagal/ditolak.
     */
    public function pembayaranGagalAtauKedaluwarsa(Order $order, string $jenis = 'kedaluwarsa'): void
    {
        $order->loadMissing(['listing', 'buyer', 'seller']);

        $listingTitle = $order->listing?->title ?? 'barang';
        $url = route('order.show', $order->order_number, false);
        $kedaluwarsa = $jenis === 'kedaluwarsa';

        $this->notifications->send(
            recipient: $order->buyer,
            category: AppNotification::CATEGORY_PEMBAYARAN,
            event: $kedaluwarsa ? 'pembayaran_kedaluwarsa' : 'pembayaran_gagal',
            title: $kedaluwarsa ? 'Pembayaran kedaluwarsa' : 'Pembayaran dibatalkan',
            body: $kedaluwarsa
                ? "Pesanan #{$order->order_number} ({$listingTitle}) dibatalkan karena batas waktu pembayaran berakhir."
                : "Pesanan #{$order->order_number} ({$listingTitle}) dibatalkan karena pembayaran ditolak atau dibatalkan.",
            url: $url,
            targetType: 'payment',
            targetId: $order->order_number,
            meta: ['order_number' => $order->order_number, 'status' => $order->status],
        );

        $this->notifications->send(
            recipient: $order->seller,
            category: AppNotification::CATEGORY_PESANAN,
            event: 'pesanan_dibatalkan',
            title: 'Pesanan dibatalkan',
            body: "Pesanan #{$order->order_number} ({$listingTitle}) dibatalkan karena pembayaran tidak selesai. Barang kembali aktif.",
            url: $url,
            targetType: 'order',
            targetId: $order->order_number,
            meta: ['order_number' => $order->order_number, 'status' => $order->status],
        );
    }

    /**
     * Kirim notifikasi ke pembeli saat penjual menandai barang diserahkan.
     */
    public function pesananDiserahkan(Order $order): void
    {
        $order->loadMissing(['listing', 'buyer']);

        $listingTitle = $order->listing?->title ?? 'barang';

        $this->notifications->send(
            recipient: $order->buyer,
            category: AppNotification::CATEGORY_PESANAN,
            event: 'pesanan_diserahkan',
            title: 'Barang telah diserahkan penjual',
            body: "Penjual menandai pesanan #{$order->order_number} ({$listingTitle}) sudah diserahkan. Konfirmasi penerimaan dalam 3 hari.",
            url: route('order.show', $order->order_number, false),
            targetType: 'order',
            targetId: $order->order_number,
            meta: ['status' => $order->status],
        );
    }

    /**
     * Kirim notifikasi saat pesanan selesai (manual oleh pembeli atau otomatis 3 hari).
     */
    public function pesananSelesai(Order $order, bool $otomatis = false): void
    {
        $order->loadMissing(['listing', 'buyer', 'seller', 'payment']);

        $listingTitle = $order->listing?->title ?? 'barang';
        $danaBersih = $this->notifications->formatRupiah($order->netSellerAmount());
        $url = route('order.show', $order->order_number, false);

        $this->notifications->send(
            recipient: $order->seller,
            category: AppNotification::CATEGORY_PESANAN,
            event: 'pesanan_selesai',
            title: 'Pesanan selesai, dana dicairkan',
            body: ($otomatis
                ? "Pesanan #{$order->order_number} ({$listingTitle}) selesai otomatis. "
                : "Pembeli mengonfirmasi penerimaan pesanan #{$order->order_number} ({$listingTitle}). ")
                ."Dana bersih {$danaBersih} diteruskan ke penjual.",
            url: $url,
            targetType: 'order',
            targetId: $order->order_number,
            meta: ['status' => $order->status, 'net_amount' => (int) round($order->netSellerAmount())],
        );

        if ($otomatis) {
            $this->notifications->send(
                recipient: $order->buyer,
                category: AppNotification::CATEGORY_PESANAN,
                event: 'pesanan_selesai_otomatis',
                title: 'Pesanan selesai otomatis',
                body: "Pesanan #{$order->order_number} ({$listingTitle}) diselesaikan otomatis karena melewati batas 3 hari.",
                url: $url,
                targetType: 'order',
                targetId: $order->order_number,
                meta: ['status' => $order->status],
            );
        }
    }

    /**
     * Kirim notifikasi saat pesanan dibatalkan oleh pembeli, penjual, atau sistem.
     */
    public function pesananDibatalkan(Order $order, ?User $aktor = null): void
    {
        $order->loadMissing(['listing', 'buyer', 'seller']);

        $listingTitle = $order->listing?->title ?? 'barang';
        $url = route('order.show', $order->order_number, false);
        $alasan = $order->cancel_reason ? " Alasan: {$order->cancel_reason}" : '';

        if ($aktor) {
            $isBuyer = (int) $aktor->id === (int) $order->buyer_id;
            $recipient = $isBuyer ? $order->seller : $order->buyer;
            $pelaku = $isBuyer ? 'pembeli' : 'penjual';

            $this->notifications->send(
                recipient: $recipient,
                category: AppNotification::CATEGORY_PESANAN,
                event: 'pesanan_dibatalkan',
                title: 'Pesanan dibatalkan',
                body: "Pesanan #{$order->order_number} ({$listingTitle}) dibatalkan oleh {$pelaku}.{$alasan}",
                url: $url,
                targetType: 'order',
                targetId: $order->order_number,
                meta: ['status' => $order->status],
            );

            return;
        }

        foreach ([$order->buyer, $order->seller] as $recipient) {
            $this->notifications->send(
                recipient: $recipient,
                category: AppNotification::CATEGORY_PESANAN,
                event: 'pesanan_dibatalkan',
                title: 'Pesanan dibatalkan sistem',
                body: "Pesanan #{$order->order_number} ({$listingTitle}) dibatalkan otomatis.{$alasan}",
                url: $url,
                targetType: 'order',
                targetId: $order->order_number,
                meta: ['status' => $order->status],
            );
        }
    }
}
