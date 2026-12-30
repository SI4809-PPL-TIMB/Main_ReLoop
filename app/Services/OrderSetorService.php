<?php

namespace App\Services;

use App\Models\MitraPengepul;
use App\Models\OrderSetor;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Layanan pembuatan, pembatalan, dan konfirmasi penyelesaian order setoran sampah.
 */
class OrderSetorService
{
    /** Simpan order setoran baru dengan harga per kg terkunci dan kirim notifikasi ke mitra. */
    public function createOrder(User $user, MitraPengepul $mitra, array $data): OrderSetor
    {
        $mitraHarga = $mitra->harga()->where('category_id', (int) $data['category_id'])->firstOrFail();
        $hargaTerkunci = $mitraHarga->harga_per_kg;
        $perkiraanBerat = (float) $data['perkiraan_berat'];
        $kelurahan = $user->profile?->kelurahan;

        $order = OrderSetor::create([
            'order_number'    => OrderSetor::generateOrderNumber(),
            'user_id'         => $user->id,
            'mitra_id'        => $mitra->id,
            'category_id'     => (int) $data['category_id'],
            'perkiraan_berat' => $perkiraanBerat,
            'harga_per_kg'    => $hargaTerkunci,
            'total_estimasi'  => (int) round($perkiraanBerat * $hargaTerkunci),
            'metode'          => $data['metode'],
            'alamat_jemput'   => $data['metode'] === OrderSetor::METODE_JEMPUT ? $kelurahan?->breadcrumb() : null,
            'patokan'         => ($data['patokan'] ?? null) ?: $user->profile?->patokan,
            'catatan'         => $data['catatan'] ?? null,
            'status'          => OrderSetor::STATUS_MENUNGGU,
        ]);

        app(OrderSetorNotificationService::class)->orderSetorMasuk($order);

        return $order;
    }

    /** Batalkan order setoran jika masih berstatus menunggu. */
    public function cancelOrder(OrderSetor $order, ?string $alasan): bool
    {
        if (! $order->canBeCancelled()) {
            return false;
        }

        $order->update([
            'status'        => OrderSetor::STATUS_DIBATALKAN,
            'cancelled_at'  => now(),
            'cancel_reason' => $alasan ?: 'Dibatalkan oleh customer.',
        ]);

        app(OrderSetorNotificationService::class)->orderSetorDibatalkan($order);

        return true;
    }

    /** Penyetor mengonfirmasi uang setoran sudah diterima secara atomik. */
    public function konfirmasiSelesai(User $user, string $orderNumber): array
    {
        $hasil = DB::transaction(function () use ($user, $orderNumber) {
            $order = OrderSetor::with('pembayaran')->where('order_number', $orderNumber)->lockForUpdate()->firstOrFail();

            abort_unless($order->isCustomer($user), 403, 'Hanya penyetor yang dapat mengonfirmasi pembayaran.');

            if (! $order->canBeCompleted()) {
                return [false, $order];
            }

            $order->update(['status' => OrderSetor::STATUS_SELESAI, 'completed_at' => now()]);

            return [true, $order];
        });

        if ($hasil[0]) {
            $notifier = app(OrderSetorNotificationService::class);
            $notifier->orderSetorSelesai($hasil[1]);
            $notifier->setoranDikonfirmasiPenyetor($hasil[1]);
        }

        return $hasil;
    }
}
