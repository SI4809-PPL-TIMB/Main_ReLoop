<?php

namespace App\Services;

use App\Models\OrderSetor;
use App\Notifications\AppNotification;

/**
 * Service notifikasi domain order setor sampah daur ulang (9.1, 9.2, 9.3, dan 9.4).
 */
class OrderSetorNotificationService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Kirim notifikasi ke mitra pengepul saat ada order setor baru masuk.
     */
    public function orderSetorMasuk(OrderSetor $order): void
    {
        $order->loadMissing(['mitra.user', 'user', 'category']);

        $penyetor = $order->user?->name ?? 'Pengguna';
        $kategori = $order->category?->name ?? 'sampah daur ulang';
        $berat = $this->notifications->formatKg($order->perkiraan_berat);
        $metode = $order->metodeLabel();

        $this->notifications->send(
            recipient: $order->mitra?->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_baru',
            title: 'Order setor baru masuk',
            body: "{$penyetor} membuat order setor #{$order->order_number} ({$kategori}, perkiraan {$berat}, {$metode}).",
            url: route('mitra.order-setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['status' => $order->status, 'metode' => $order->metode],
        );
    }

    /**
     * Kirim notifikasi ke mitra pengepul saat penyetor membatalkan order setor.
     */
    public function orderSetorDibatalkan(OrderSetor $order): void
    {
        $order->loadMissing(['mitra.user', 'user', 'category']);

        $penyetor = $order->user?->name ?? 'Penyetor';
        $kategori = $order->category?->name ?? 'sampah';

        $this->notifications->send(
            recipient: $order->mitra?->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_dibatalkan',
            title: 'Order setor dibatalkan penyetor',
            body: "{$penyetor} membatalkan order setor #{$order->order_number} ({$kategori}).",
            url: route('mitra.order-setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['status' => $order->status],
        );
    }

    /**
     * Kirim notifikasi ke penyetor saat mitra menerima order setor.
     */
    public function orderSetorDiterima(OrderSetor $order): void
    {
        $order->loadMissing(['mitra', 'user', 'category']);

        $mitraNama = $order->mitra?->nama_usaha ?? 'Pengepul';
        $kategori = $order->category?->name ?? 'sampah';

        $this->notifications->send(
            recipient: $order->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_diterima',
            title: 'Order setor diterima pengepul',
            body: "{$mitraNama} menerima order setor #{$order->order_number} ({$kategori}).",
            url: route('setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['status' => $order->status],
        );
    }

    /**
     * Kirim notifikasi ke penyetor saat mitra menolak order setor.
     */
    public function orderSetorDitolak(OrderSetor $order): void
    {
        $order->loadMissing(['mitra', 'user']);

        $mitraNama = $order->mitra?->nama_usaha ?? 'Pengepul';
        $alasan = $order->cancel_reason ? " Alasan: {$order->cancel_reason}" : '';

        $this->notifications->send(
            recipient: $order->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_ditolak',
            title: 'Order setor ditolak pengepul',
            body: "{$mitraNama} menolak order setor #{$order->order_number}.{$alasan}",
            url: route('setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['status' => $order->status],
        );
    }

    /**
     * Kirim notifikasi ke penyetor saat mitra mengatur jadwal penjemputan.
     */
    public function orderSetorJadwalDiatur(OrderSetor $order): void
    {
        $order->loadMissing(['mitra', 'user']);

        $mitraNama = $order->mitra?->nama_usaha ?? 'Pengepul';
        $jadwal = $order->jadwalJemputLabel() ?? 'sesuai kesepakatan';

        $this->notifications->send(
            recipient: $order->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_jadwal',
            title: 'Jadwal penjemputan setoran diatur',
            body: "{$mitraNama} menjadwalkan penjemputan order #{$order->order_number} pada {$jadwal}.",
            url: route('setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['jadwal' => $jadwal],
        );
    }

    /**
     * Kirim notifikasi ke penyetor saat berat aktual dan nilai bayar setoran dicatat.
     */
    public function orderSetorDitimbang(OrderSetor $order): void
    {
        $order->loadMissing(['mitra', 'user']);

        $berat = $this->notifications->formatKg($order->berat_aktual ?? 0);
        $total = $this->notifications->formatRupiah($order->total_aktual ?? 0);

        $this->notifications->send(
            recipient: $order->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_ditimbang',
            title: 'Setoran selesai ditimbang',
            body: "Order setor #{$order->order_number} ditimbang seberat {$berat} dengan nilai bayar {$total}.",
            url: route('setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: [
                'status'       => $order->status,
                'berat_aktual' => $order->berat_aktual,
                'total_aktual' => $order->total_aktual,
            ],
        );
    }

    /**
     * Kirim notifikasi ke penyetor saat order setor selesai.
     */
    public function orderSetorSelesai(OrderSetor $order): void
    {
        $order->loadMissing(['mitra', 'user']);

        $mitraNama = $order->mitra?->nama_usaha ?? 'Pengepul';
        $total = $this->notifications->formatRupiah($order->total_aktual ?? $order->total_estimasi);

        $this->notifications->send(
            recipient: $order->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'order_setor_selesai',
            title: 'Order setor selesai',
            body: "Order setor #{$order->order_number} bersama {$mitraNama} telah selesai dengan nilai bayar {$total}.",
            url: route('setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['status' => $order->status, 'total_aktual' => $order->total_aktual],
        );
    }

    /**
     * 9.3 · Kirim notifikasi ke mitra pengepul saat penyetor mengonfirmasi uang setoran sudah diterima.
     */
    public function setoranDikonfirmasiPenyetor(OrderSetor $order): void
    {
        $order->loadMissing(['mitra.user', 'user']);

        $penyetor = $order->user?->name ?? 'Penyetor';
        $total = $this->notifications->formatRupiah($order->total_aktual ?? $order->total_estimasi);

        $this->notifications->send(
            recipient: $order->mitra?->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'setoran_dikonfirmasi',
            title: 'Pembayaran dikonfirmasi penyetor',
            body: "{$penyetor} mengonfirmasi sudah menerima {$total} untuk order setor #{$order->order_number}. Order selesai.",
            url: route('mitra.order-setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['status' => $order->status, 'total_aktual' => $order->total_aktual],
        );
    }

    /**
     * 9.3 · Kirim notifikasi ke penyetor saat pembayaran setoran tercatat / dikonfirmasi.
     */
    public function pembayaranSetoranTercatat(OrderSetor $order): void
    {
        $order->loadMissing(['mitra', 'user']);

        $total = $this->notifications->formatRupiah($order->total_aktual ?? $order->total_estimasi);
        $metode = $order->metodeBayarLabel() ?? 'pembayaran langsung';

        $this->notifications->send(
            recipient: $order->user,
            category: AppNotification::CATEGORY_PEMBAYARAN,
            event: 'pembayaran_setoran',
            title: 'Pembayaran setoran tercatat',
            body: "Pembayaran order setor #{$order->order_number} sebesar {$total} ({$metode}) telah tercatat.",
            url: route('setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['total_aktual' => $order->total_aktual, 'metode_bayar' => $order->metode_bayar],
        );
    }

    /**
     * 9.4 · Kirim notifikasi ke mitra pengepul saat penyetor memberi rating setoran.
     */
    public function ratingSetoranDiterima(OrderSetor $order, int $rating): void
    {
        $order->loadMissing(['mitra.user', 'user']);

        $penyetor = $order->user?->name ?? 'Penyetor';

        $this->notifications->send(
            recipient: $order->mitra?->user,
            category: AppNotification::CATEGORY_ORDER_SETOR,
            event: 'rating_setoran',
            title: 'Ulasan setoran baru diterima',
            body: "{$penyetor} memberi rating {$rating}/5 untuk order setor #{$order->order_number}.",
            url: route('mitra.order-setor.show', $order->order_number, false),
            targetType: 'order_setor',
            targetId: $order->order_number,
            meta: ['rating' => $rating],
        );
    }
}
