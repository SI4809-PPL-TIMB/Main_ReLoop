<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AppNotification;

/**
 * 11.2.2 · Service inti pengirim notifikasi dalam aplikasi berbasis database notification Laravel.
 *
 * Logika penyusunan notifikasi per domain dipecah ke:
 * - MarketplaceNotificationService (tawaran, pesanan, pembayaran barang bekas)
 * - OrderSetorNotificationService (order setor, pembayaran, konfirmasi & rating setoran)
 * - ModerationNotificationService (verifikasi mitra & moderasi laporan/sengketa)
 */
class NotificationService
{
    /**
     * Kirim notifikasi dalam aplikasi ke satu penerima.
     *
     * @param  array<string, mixed>  $meta
     */
    public function send(
        ?User $recipient,
        string $category,
        string $event,
        string $title,
        string $body,
        string $url,
        ?string $targetType = null,
        string|int|null $targetId = null,
        array $meta = [],
    ): void {
        if (! $recipient) {
            return;
        }

        $recipient->notify(new AppNotification(
            category: $category,
            event: $event,
            title: $title,
            body: $body,
            url: $url,
            targetType: $targetType,
            targetId: $targetId,
            meta: $meta,
        ));
    }

    public function formatRupiah(int|float|string|null $angka): string
    {
        return 'Rp '.number_format((int) round((float) $angka), 0, ',', '.');
    }

    public function formatKg(int|float|string|null $berat): string
    {
        return rtrim(rtrim(number_format((float) $berat, 2, ',', '.'), '0'), ',').' kg';
    }
}
