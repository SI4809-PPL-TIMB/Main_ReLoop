<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Order;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sinkronisasi dan pembaruan status transaksi Midtrans untuk pesanan marketplace.
 */
class MidtransOrderSyncService
{
    public function __construct(
        private readonly MidtransService $midtrans,
    ) {}

    /** Sinkronkan status pesanan langsung dengan data terbaru dari Midtrans API. */
    public function syncOrder(Order $order): Order
    {
        if ($order->status !== Order::STATUS_MENUNGGU_BAYAR) {
            return $order;
        }

        $payload = $this->midtrans->getTransactionStatus($order->order_number);

        return ($payload && isset($payload['transaction_status']))
            ? $this->applyPayload($order, $payload)
            : $order;
    }

    /** Terapkan update status transaksi Midtrans ke pesanan dan pembayaran secara atomik. */
    public function applyPayload(Order $order, array $payload): Order
    {
        $notify = null;

        $result = DB::transaction(function () use ($order, $payload, &$notify) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->first();
            if (! $lockedOrder || $lockedOrder->status === Order::STATUS_DIBAYAR) {
                return $lockedOrder ?? $order;
            }

            $transactionStatus = (string) ($payload['transaction_status'] ?? '');
            $fraudStatus = (string) ($payload['fraud_status'] ?? '');
            $details = $this->extractPaymentDetails($payload);

            if ($this->midtrans->isMidtransPaid($transactionStatus, $fraudStatus)) {
                if (isset($payload['gross_amount']) && (int) round((float) $payload['gross_amount']) !== (int) $lockedOrder->agreed_price) {
                    Log::warning('Midtrans: nominal pembayaran tidak cocok.', [
                        'order_id'     => $lockedOrder->order_number,
                        'gross_amount' => $payload['gross_amount'],
                    ]);

                    return $lockedOrder;
                }

                $this->markOrderPaid($lockedOrder, $details, $payload['settlement_time'] ?? null);
                $notify = 'paid';

                return $lockedOrder;
            }

            if ($transactionStatus === 'expire' || in_array($transactionStatus, ['cancel', 'deny'], true)) {
                $notify = $this->markOrderFailedOrExpired($lockedOrder, $transactionStatus);

                return $lockedOrder;
            }

            if ($transactionStatus === 'pending' && $lockedOrder->payment && array_filter($details)) {
                $lockedOrder->payment->update([
                    'midtrans_id' => $details['transaction_id'] ?: $lockedOrder->payment->midtrans_id,
                    'method'      => $details['method'] ?: $lockedOrder->payment->method,
                    'va_number'   => $details['va_number'] ?: $lockedOrder->payment->va_number,
                    'bank'        => $details['bank'] ?: $lockedOrder->payment->bank,
                ]);
            }

            return $lockedOrder;
        });

        if ($notify) {
            $notifier = app(MarketplaceNotificationService::class);
            $notify === 'paid'
                ? $notifier->pembayaranBerhasil($result)
                : $notifier->pembayaranGagalAtauKedaluwarsa($result, $notify);
        }

        return $result;
    }

    private function extractPaymentDetails(array $payload): array
    {
        $vaNumber = null;
        $bank = null;

        if (! empty($payload['va_numbers']) && is_array($payload['va_numbers'])) {
            $vaNumber = $payload['va_numbers'][0]['va_number'] ?? null;
            $bank = $payload['va_numbers'][0]['bank'] ?? null;
        } elseif (! empty($payload['permata_va_number'])) {
            $vaNumber = $payload['permata_va_number'];
            $bank = 'permata';
        } elseif (! empty($payload['bill_key'])) {
            $vaNumber = $payload['bill_key'];
            $bank = 'mandiri';
        }

        return [
            'transaction_id' => (string) ($payload['transaction_id'] ?? ''),
            'method'         => $this->midtrans->mapPaymentMethod((string) ($payload['payment_type'] ?? '')),
            'va_number'      => $vaNumber,
            'bank'           => $bank,
        ];
    }

    private function markOrderPaid(Order $lockedOrder, array $details, ?string $settlementTime): void
    {
        $lockedOrder->update(['status' => Order::STATUS_DIBAYAR]);

        if ($lockedOrder->payment) {
            $lockedOrder->payment->update([
                'status'      => Payment::STATUS_BERHASIL,
                'midtrans_id' => $details['transaction_id'] ?: $lockedOrder->payment->midtrans_id,
                'method'      => $details['method'] ?: $lockedOrder->payment->method,
                'va_number'   => $details['va_number'] ?: $lockedOrder->payment->va_number,
                'bank'        => $details['bank'] ?: $lockedOrder->payment->bank,
                'paid_at'     => $settlementTime ? Carbon::parse($settlementTime) : now(),
            ]);
        }

        Log::info('Midtrans: Pesanan berhasil dibayar.', [
            'order_id'       => $lockedOrder->order_number,
            'transaction_id' => $details['transaction_id'],
        ]);
    }

    private function markOrderFailedOrExpired(Order $lockedOrder, string $transactionStatus): ?string
    {
        if ($lockedOrder->status !== Order::STATUS_MENUNGGU_BAYAR) {
            return null;
        }

        $isExpire = $transactionStatus === 'expire';
        $lockedOrder->update([
            'status'        => Order::STATUS_DIBATALKAN,
            'cancelled_at'  => now(),
            'cancel_reason' => $isExpire ? 'Batas waktu pembayaran kedaluwarsa.' : 'Pembayaran ditolak atau dibatalkan.',
        ]);

        if ($lockedOrder->payment) {
            $lockedOrder->payment->update([
                'status' => $isExpire ? Payment::STATUS_KEDALUWARSA : Payment::STATUS_GAGAL,
            ]);
        }

        $lockedOrder->listing()->update(['status' => Listing::AKTIF]);

        Log::info('Midtrans: Pesanan dibatalkan/kedaluwarsa, barang dibuka kembali.', [
            'order_id'   => $lockedOrder->order_number,
            'listing_id' => $lockedOrder->listing_id,
            'status'     => $transactionStatus,
        ]);

        return $isExpire ? 'kedaluwarsa' : 'gagal';
    }
}
