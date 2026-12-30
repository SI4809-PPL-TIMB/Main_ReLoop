<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\Order;
use App\Models\Payment;
use App\Services\MidtransService;
use App\Services\MarketplaceNotificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MidtransWebhookController extends Controller
{
    /** Alasan, status pembayaran, dan pesan untuk transaksi yang dibatalkan (expire / cancel / deny). */
    private const PEMBATALAN = [
        'expire' => [
            'alasan'     => 'Batas waktu pembayaran kedaluwarsa.',
            'pembayaran' => Payment::STATUS_KEDALUWARSA,
            'notifikasi' => 'kedaluwarsa',
            'log'        => 'Midtrans Webhook: Pesanan kedaluwarsa, barang dibuka kembali.',
            'pesan'      => 'Pesanan kedaluwarsa dan telah dibatalkan.',
        ],
        'cancel' => [
            'alasan'     => 'Pembayaran ditolak atau dibatalkan.',
            'pembayaran' => Payment::STATUS_GAGAL,
            'notifikasi' => 'gagal',
            'log'        => 'Midtrans Webhook: Pesanan dibatalkan/ditolak, barang dibuka kembali.',
            'pesan'      => 'Pesanan dibatalkan atau ditolak.',
        ],
    ];

    /**
     * Handle incoming Midtrans HTTP Webhook Notification.
     */
    public function handle(Request $request, MidtransService $midtransService): JsonResponse
    {
        $payload = $request->all();

        $tolak = $this->tolakJikaTidakSah($payload, $midtransService);
        if ($tolak !== null) {
            return $tolak;
        }

        $orderId = (string) $payload['order_id'];

        // 9.3.2 · Pembayaran setoran memakai endpoint yang sama; order_id-nya berawalan "ST-".
        if (MidtransService::isSetorOrderId($orderId)) {
            return $this->prosesSetor($midtransService, $orderId, $payload);
        }

        return $this->processTransaction($orderId, $payload);
    }

    /** Tolak payload yang tidak lengkap (400) atau bertanda tangan palsu (403). */
    private function tolakJikaTidakSah(array $payload, MidtransService $midtransService): ?JsonResponse
    {
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signatureKey = (string) ($payload['signature_key'] ?? '');

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signatureKey === '') {
            return response()->json([
                'message' => 'Payload tidak lengkap. order_id, status_code, gross_amount, dan signature_key wajib ada.',
            ], 400);
        }

        if ($midtransService->verifySignature($orderId, $statusCode, $grossAmount, $signatureKey)) {
            return null;
        }

        Log::warning('Midtrans Webhook: Signature tidak valid.', [
            'order_id'      => $orderId,
            'status_code'   => $statusCode,
            'gross_amount'  => $grossAmount,
            'signature_key' => $signatureKey,
        ]);

        return response()->json([
            'message' => 'Invalid signature.',
        ], 403);
    }

    private function prosesSetor(MidtransService $midtransService, string $orderId, array $payload): JsonResponse
    {
        $status = $midtransService->applySetorPayload($orderId, $payload);

        return $status === null
            ? response()->json(['message' => 'Pembayaran setoran tidak ditemukan.'], 404)
            : response()->json(['message' => 'Notifikasi pembayaran setoran diproses.', 'order_id' => $orderId, 'status' => $status]);
    }

    /**
     * Proses transisi status pesanan dan pembayaran secara idempoten dan atomik.
     */
    protected function processTransaction(string $orderId, array $payload): JsonResponse
    {
        $notify = null;

        $response = DB::transaction(function () use ($orderId, $payload, &$notify) {
            return $this->ubahStatusPesanan($orderId, $payload, $notify);
        });

        $this->kirimNotifikasi($notify);

        return $response;
    }

    private function ubahStatusPesanan(string $orderId, array $payload, ?array &$notify): JsonResponse
    {
        $order = Order::where('order_number', $orderId)
            ->lockForUpdate()
            ->first();

        if (! $order) {
            Log::warning('Midtrans Webhook: Pesanan tidak ditemukan.', ['order_id' => $orderId]);

            return response()->json(['message' => 'Pesanan tidak ditemukan.'], 404);
        }

        $transactionStatus = (string) ($payload['transaction_status'] ?? '');

        // 1. Idempotensi: Jika pesanan sudah lunas (dibayar), jangan ubah status lagi
        if ($order->status === Order::STATUS_DIBAYAR) {
            Log::info('Midtrans Webhook: Pesanan sudah dibayar sebelumnya (idempoten).', [
                'order_id'           => $orderId,
                'transaction_status' => $transactionStatus,
            ]);

            return response()->json([
                'message'  => 'Pesanan sudah berstatus dibayar (idempoten).',
                'order_id' => $orderId,
            ], 200);
        }

        return $this->tanganiStatusTransaksi($order, $orderId, $payload, $notify);
    }

    private function tanganiStatusTransaksi(Order $order, string $orderId, array $payload, ?array &$notify): JsonResponse
    {
        $transactionStatus = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? '');

        $isPaid = $transactionStatus === 'settlement'
            || ($transactionStatus === 'capture' && ($fraudStatus === 'accept' || $fraudStatus === ''));

        return match (true) {
            // 3. Pembayaran Sukses (settlement / capture accept)
            $isPaid => $this->tandaiDibayar($order, $orderId, $payload, $notify),
            // 4. Pembayaran Kedaluwarsa (expire) -> batalkan pesanan & buka kunci barang
            $transactionStatus === 'expire' => $this->batalkanPesanan($order, $orderId, self::PEMBATALAN['expire'], $notify),
            // 5. Pembayaran Dibatalkan atau Ditolak (cancel / deny)
            in_array($transactionStatus, ['cancel', 'deny'], true) => $this->batalkanPesanan($order, $orderId, self::PEMBATALAN['cancel'], $notify),
            // 6. Pembayaran Masih Pending (misal VA baru di-generate oleh customer di simulator)
            $transactionStatus === 'pending' => $this->catatPending($order, $orderId, $payload),
            default => response()->json([
                'message'  => 'Notifikasi webhook diproses.',
                'order_id' => $orderId,
            ], 200),
        };
    }

    /** 2. Ekstrak data pembayaran (id transaksi, metode, nomor VA, bank) dari payload. */
    private function dataPembayaran(array $payload): array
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
            'midtrans_id' => (string) ($payload['transaction_id'] ?? ''),
            'method'      => $this->mapPaymentMethod((string) ($payload['payment_type'] ?? '')),
            'va_number'   => $vaNumber,
            'bank'        => $bank,
        ];
    }

    /** Nilai kolom pembayaran dari payload, atau nilai lama bila payload kosong. */
    private function kolomPembayaran(Payment $payment, array $data): array
    {
        return [
            'midtrans_id' => $data['midtrans_id'] ?: $payment->midtrans_id,
            'method'      => $data['method'] ?: $payment->method,
            'va_number'   => $data['va_number'] ?: $payment->va_number,
            'bank'        => $data['bank'] ?: $payment->bank,
        ];
    }

    private function tandaiDibayar(Order $order, string $orderId, array $payload, ?array &$notify): JsonResponse
    {
        $data = $this->dataPembayaran($payload);

        $order->update(['status' => Order::STATUS_DIBAYAR]);

        if ($order->payment) {
            $order->payment->update($this->kolomPembayaran($order->payment, $data) + [
                'status'  => Payment::STATUS_BERHASIL,
                'paid_at' => isset($payload['settlement_time']) ? Carbon::parse($payload['settlement_time']) : now(),
            ]);
        }

        $notify = ['type' => 'paid', 'order' => $order->fresh()];

        Log::info('Midtrans Webhook: Pesanan berhasil dibayar.', [
            'order_id'       => $orderId,
            'transaction_id' => $data['midtrans_id'],
        ]);

        return response()->json([
            'message'  => 'Pembayaran pesanan berhasil dikonfirmasi.',
            'order_id' => $orderId,
            'status'   => Order::STATUS_DIBAYAR,
        ], 200);
    }

    /** Batalkan pesanan yang masih menunggu bayar dan buka kembali barangnya agar aktif. */
    private function batalkanPesanan(Order $order, string $orderId, array $info, ?array &$notify): JsonResponse
    {
        if ($order->status === Order::STATUS_MENUNGGU_BAYAR) {
            $order->update([
                'status'        => Order::STATUS_DIBATALKAN,
                'cancelled_at'  => now(),
                'cancel_reason' => $info['alasan'],
            ]);

            $order->payment?->update(['status' => $info['pembayaran']]);

            // Buka kembali barang menjadi aktif agar bisa dibeli pengguna lain
            $order->listing()->update(['status' => Listing::AKTIF]);

            $notify = ['type' => $info['notifikasi'], 'order' => $order->fresh()];

            Log::info($info['log'], [
                'order_id'   => $orderId,
                'listing_id' => $order->listing_id,
            ]);
        }

        return response()->json([
            'message'  => $info['pesan'],
            'order_id' => $orderId,
            'status'   => Order::STATUS_DIBATALKAN,
        ], 200);
    }

    private function catatPending(Order $order, string $orderId, array $payload): JsonResponse
    {
        $data = $this->dataPembayaran($payload);

        if ($order->payment && ($data['midtrans_id'] || $data['method'] || $data['va_number'] || $data['bank'])) {
            $order->payment->update($this->kolomPembayaran($order->payment, $data));
        }

        return response()->json([
            'message'  => 'Pesanan menunggu pembayaran.',
            'order_id' => $orderId,
            'status'   => Order::STATUS_MENUNGGU_BAYAR,
        ], 200);
    }

    private function kirimNotifikasi(?array $notify): void
    {
        if (! $notify || ! $notify['order']) {
            return;
        }

        $notifier = app(MarketplaceNotificationService::class);
        if ($notify['type'] === 'paid') {
            $notifier->pembayaranBerhasil($notify['order']);
        } else {
            $notifier->pembayaranGagalAtauKedaluwarsa($notify['order'], $notify['type']);
        }
    }

    /**
     * Map Midtrans payment_type ke enum method payments table: qris, va, ewallet.
     */
    protected function mapPaymentMethod(?string $paymentType): ?string
    {
        if (! $paymentType) {
            return null;
        }

        return match ($paymentType) {
            'qris'                      => Payment::METHOD_QRIS,
            'bank_transfer', 'echannel' => Payment::METHOD_VA,
            'gopay', 'shopeepay'        => Payment::METHOD_EWALLET,
            default                     => in_array($paymentType, ['qris', 'va', 'ewallet'], true) ? $paymentType : null,
        };
    }
}
