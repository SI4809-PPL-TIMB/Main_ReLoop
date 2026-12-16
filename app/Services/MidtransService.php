<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderSetor;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Layanan integrasi Midtrans Snap & Core API untuk pesanan marketplace (serta delegasi setoran).
 */
class MidtransService
{
    protected string $serverKey;
    protected bool $isProduction;
    protected string $snapBaseUrl;

    public function __construct()
    {
        $this->serverKey = (string) config('services.midtrans.server_key');
        $this->isProduction = (bool) config('services.midtrans.is_production', false);

        $this->snapBaseUrl = $this->isProduction
            ? 'https://app.midtrans.com/snap/v1'
            : 'https://app.sandbox.midtrans.com/snap/v1';
    }

    /** Dapatkan atau buat Snap Token baru untuk order marketplace. */
    public function createSnapToken(Order $order): array
    {
        if ($order->payment && $order->payment->snap_token) {
            return [
                'token'        => $order->payment->snap_token,
                'redirect_url' => $order->payment->snap_redirect_url,
            ];
        }

        $buyer = $order->buyer;
        $listing = $order->listing;

        $data = $this->requestSnapTransaction([
            'transaction_details' => [
                'order_id'     => $order->order_number,
                'gross_amount' => (int) $order->agreed_price,
            ],
            'item_details' => [[
                'id'       => (string) $listing->id,
                'price'    => (int) $order->agreed_price,
                'quantity' => 1,
                'name'     => mb_strimwidth($listing->title, 0, 50, '...'),
            ]],
            'customer_details' => [
                'first_name' => $buyer->name,
                'email'      => $buyer->email ?? 'buyer@reloop.test',
                'phone'      => $buyer->phone ?? $buyer->profile?->phone ?? '081234567890',
            ],
        ], 'order', $order->order_number);

        $token = $data['token'] ?? null;
        $redirectUrl = $data['redirect_url'] ?? null;

        if ($order->payment) {
            $order->payment->update([
                'snap_token'        => $token,
                'snap_redirect_url' => $redirectUrl,
            ]);
        }

        return ['token' => $token, 'redirect_url' => $redirectUrl];
    }

    /** Verifikasi keaslian signature webhook dari Midtrans. */
    public function verifySignature(string $orderId, string $statusCode, string $grossAmount, string $signature): bool
    {
        $expectedSignature = hash('sha512', $orderId . $statusCode . $grossAmount . $this->serverKey);

        return hash_equals($expectedSignature, $signature);
    }

    /** Cek status transaksi langsung ke Midtrans API (Core API v2). */
    public function getTransactionStatus(string $orderNumber): ?array
    {
        $baseUrl = $this->isProduction
            ? 'https://api.midtrans.com/v2'
            : 'https://api.sandbox.midtrans.com/v2';

        try {
            $response = Http::withBasicAuth($this->serverKey, '')
                ->acceptJson()
                ->timeout(5)
                ->get($baseUrl . '/' . rawurlencode($orderNumber) . '/status');

            if ($response->successful()) {
                return $response->json();
            }
        } catch (\Throwable $e) {
            Log::warning('Midtrans Status Check Error: ' . $e->getMessage(), ['order_number' => $orderNumber]);
        }

        return null;
    }

    /** Sinkronkan status pesanan langsung dengan data terbaru dari Midtrans API. */
    public function syncOrderWithMidtrans(Order $order): Order
    {
        if ($order->status !== Order::STATUS_MENUNGGU_BAYAR) {
            return $order;
        }

        $payload = $this->getTransactionStatus($order->order_number);

        return ($payload && isset($payload['transaction_status']))
            ? $this->applyTransactionPayload($order, $payload)
            : $order;
    }

    /** Terapkan update status transaksi Midtrans ke pesanan dan pembayaran secara atomik. */
    public function applyTransactionPayload(Order $order, array $payload): Order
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

            if ($this->isMidtransPaid($transactionStatus, $fraudStatus)) {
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
            $notifier = app(NotificationService::class);
            $notify === 'paid'
                ? $notifier->pembayaranBerhasil($result)
                : $notifier->pembayaranGagalAtauKedaluwarsa($result, $notify);
        }

        return $result;
    }

    /** order_id Midtrans untuk setoran selalu berawalan "ST-". */
    public static function isSetorOrderId(string $orderId): bool
    {
        return str_starts_with($orderId, 'ST-');
    }

    /** Delegasi pembayaran setoran ke MidtransSetorService agar kompatibel dengan pemanggil lama. */
    public function createSetorSnapToken(OrderSetor $order): array
    {
        return app(MidtransSetorService::class)->createSnapToken($order);
    }

    public function syncSetorWithMidtrans(OrderSetor $order): void
    {
        app(MidtransSetorService::class)->syncWithMidtrans($order);
    }

    public function applySetorPayload(string $midtransOrderId, array $payload): ?string
    {
        return app(MidtransSetorService::class)->applyPayload($midtransOrderId, $payload);
    }

    /** Map Midtrans payment_type ke enum method payments table: qris, va, ewallet. */
    public function mapPaymentMethod(?string $paymentType): ?string
    {
        return match ($paymentType) {
            'qris'                      => Payment::METHOD_QRIS,
            'bank_transfer', 'echannel' => Payment::METHOD_VA,
            'gopay', 'shopeepay'        => Payment::METHOD_EWALLET,
            default                     => in_array($paymentType, ['qris', 'va', 'ewallet'], true) ? $paymentType : null,
        };
    }

    /** Cek apakah status transaksi Midtrans menandakan pembayaran berhasil. */
    public function isMidtransPaid(string $transactionStatus, string $fraudStatus): bool
    {
        return $transactionStatus === 'settlement'
            || ($transactionStatus === 'capture' && in_array($fraudStatus, ['accept', ''], true));
    }

    /** Kirim permintaan pembuatan transaksi Snap ke Midtrans API dengan timeout dan logging terpusat. */
    public function requestSnapTransaction(array $payload, string $context, string $orderNumber): array
    {
        $response = Http::withBasicAuth($this->serverKey, '')
            ->acceptJson()
            ->asJson()
            ->timeout(10)
            ->post($this->snapBaseUrl . '/transactions', $payload);

        if (! $response->successful()) {
            Log::error("Midtrans Snap Error ({$context})", [
                'order_number' => $orderNumber,
                'status'       => $response->status(),
                'response'     => $response->body(),
            ]);

            throw new RuntimeException('Gagal membuat token pembayaran Midtrans: ' . ($response->json('error_messages.0') ?? 'Terjadi kesalahan sistem.'));
        }

        return (array) $response->json();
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
            'method'         => $this->mapPaymentMethod((string) ($payload['payment_type'] ?? '')),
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
