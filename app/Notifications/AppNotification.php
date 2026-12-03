<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * 11.2.2 · Notifikasi database bawaan Laravel untuk aktivitas dalam aplikasi ReLoop.
 */
class AppNotification extends Notification
{
    public const CATEGORY_TAWARAN = 'tawaran';
    public const CATEGORY_PESANAN = 'pesanan';
    public const CATEGORY_PEMBAYARAN = 'pembayaran';
    public const CATEGORY_ORDER_SETOR = 'order_setor';
    public const CATEGORY_VERIFIKASI_MITRA = 'verifikasi_mitra';
    public const CATEGORY_LAPORAN = 'laporan';

    public const CATEGORIES = [
        self::CATEGORY_TAWARAN          => 'Tawaran',
        self::CATEGORY_PESANAN          => 'Pesanan',
        self::CATEGORY_PEMBAYARAN       => 'Pembayaran',
        self::CATEGORY_ORDER_SETOR      => 'Order Setor',
        self::CATEGORY_VERIFIKASI_MITRA => 'Verifikasi Mitra',
        self::CATEGORY_LAPORAN          => 'Laporan',
    ];

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly string $category,
        public readonly string $event,
        public readonly string $title,
        public readonly string $body,
        public readonly string $url,
        public readonly ?string $targetType = null,
        public readonly string|int|null $targetId = null,
        public readonly array $meta = [],
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'category'    => $this->category,
            'event'       => $this->event,
            'title'       => $this->title,
            'body'        => $this->body,
            'url'         => $this->url,
            'target_type' => $this->targetType,
            'target_id'   => $this->targetId,
            'meta'        => $this->meta,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}

