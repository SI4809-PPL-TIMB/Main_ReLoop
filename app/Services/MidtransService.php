<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderSetor;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Klien HTTP Midtrans Snap & Core API serta fasad kompatibilitas untuk order dan setoran.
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

    /** Delegasi sinkronisasi order marketplace ke MidtransOrderSyncService. */
    public function syncOrderWithMidtrans(Order $order): Order
    {
        return app(MidtransOrderSyncService::class)->syncOrder($order);
    }

    public function applyTransactionPayload(Order $order, array $payload): Order
    {
        return app(MidtransOrderSyncService::class)->applyPayload($order, $payload);
    }

    /** order_id Midtrans untuk setoran selalu berawalan "ST-". */
    public static function isSetorOrderId(string $orderId): bool
    {
        return str_starts_with($orderId, 'ST-');
    }

    /** Delegasi pembayaran setoran ke MidtransSetorService. */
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
}
