<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderSetor;
use App\Models\Payment;
use App\Models\SetorPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class MidtransService
{
    protected string $serverKey;
    protected string $clientKey;
    protected bool $isProduction;
    protected string $snapBaseUrl;

    public function __construct()
    {
        $this->serverKey = (string) config('services.midtrans.server_key');
        $this->clientKey = (string) config('services.midtrans.client_key');
        $this->isProduction = (bool) config('services.midtrans.is_production', false);

        $this->snapBaseUrl = $this->isProduction
            ? 'https://app.midtrans.com/snap/v1'
            : 'https://app.sandbox.midtrans.com/snap/v1';
    }

    /**
     * Dapatkan atau buat Snap Token baru untuk order.
     */
    public function createSnapToken(Order $order): array
    {
        // 1. Jika token sudah tersimpan di database, gunakan token yang ada (idempoten / cached)
        if ($order->payment && $order->payment->snap_token) {
            return [
                'token'        => $order->payment->snap_token,
                'redirect_url' => $order->payment->snap_redirect_url,
            ];
        }

        // 2. Siapkan data transaksi
        $buyer = $order->buyer;
        $listing = $order->listing;

        $payload = [
            'transaction_details' => [
                'order_id'     => $order->order_number,
                'gross_amount' => (int) $order->agreed_price,
            ],
            'item_details' => [
                [
                    'id'       => (string) $listing->id,
                    'price'    => (int) $order->agreed_price,
                    'quantity' => 1,
                    'name'     => mb_strimwidth($listing->title, 0, 50, '...'),
                ],
            ],
            'customer_details' => [
                'first_name' => $buyer->name,
                'email'      => $buyer->email ?? 'buyer@reloop.test',
                'phone'      => $buyer->phone ?? $buyer->profile?->phone ?? '081234567890',
            ],
        ];

        // 3. Request ke API Snap Midtrans
        $response = Http::withHeaders([
            'Accept'        => 'application/json',
            'Content-Type'  => 'application/json',
            'Authorization' => 'Basic ' . base64_encode($this->serverKey . ':'),
        ])->post($this->snapBaseUrl . '/transactions', $payload);

        if (! $response->successful()) {
            Log::error('Midtrans Snap Error', [
                'order_number' => $order->order_number,
                'status'       => $response->status(),
                'response'     => $response->body(),
            ]);

            throw new RuntimeException('Gagal membuat token pembayaran Midtrans: ' . ($response->json('error_messages.0') ?? 'Terjadi kesalahan sistem.'));
        }

        $data = $response->json();
        $token = $data['token'] ?? null;
        $redirectUrl = $data['redirect_url'] ?? null;

        // 4. Simpan ke database payments
        if ($order->payment) {
            $order->payment->update([
                'snap_token'        => $token,
                'snap_redirect_url' => $redirectUrl,
            ]);
        }

        return [
            'token'        => $token,
            'redirect_url' => $redirectUrl,
        ];
    }

    /**
     * Verifikasi keaslian signature webhook dari Midtrans.
     */
    public function verifySignature(string $orderId, string $statusCode, string $grossAmount, string $signature): bool
    {
        $expectedSignature = hash('sha512', $orderId . $statusCode . $grossAmount . $this->serverKey);

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Cek status transaksi langsung ke Midtrans API (Core API v2).
     */
    public function getTransactionStatus(string $orderNumber): ?array
    {
        $baseUrl = $this->isProduction
            ? 'https://api.midtrans.com/v2'
            : 'https://api.sandbox.midtrans.com/v2';

        try {
            $response = Http::withHeaders([
                'Accept'        => 'application/json',
                'Authorization' => 'Basic ' . base64_encode($this->serverKey . ':'),
            ])->timeout(5)->get($baseUrl . '/' . $orderNumber . '/status');

            if ($response->successful()) {
                return $response->json();
            }
        } catch (\Throwable $e) {
            Log::warning('Midtrans Status Check Error: ' . $e->getMessage(), ['order_number' => $orderNumber]);
        }

        return null;
    }

    /**
     * Sinkronkan status pesanan langsung dengan data terbaru dari Midtrans API.
     */
    public function syncOrderWithMidtrans(Order $order): Order
    {
        if ($order->status !== Order::STATUS_MENUNGGU_BAYAR) {
            return $order;
        }

        $payload = $this->getTransactionStatus($order->order_number);
        if ($payload && isset($payload['transaction_status'])) {
            return $this->applyTransactionPayload($order, $payload);
        }

        return $order;
    }

    /**
     * Terapkan update status transaksi Midtrans ke pesanan dan pembayaran secara atomik.
     */
    public function applyTransactionPayload(Order $order, array $payload): Order
    {
        $notify = null;

        $result = DB::transaction(function () use ($order, $payload, &$notify) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->first();
            if (! $lockedOrder) {
                return $order;
            }

            $transactionStatus = (string) ($payload['transaction_status'] ?? '');
            $fraudStatus = (string) ($payload['fraud_status'] ?? '');
            $paymentType = (string) ($payload['payment_type'] ?? '');
            $transactionId = (string) ($payload['transaction_id'] ?? '');

            // 1. Idempotensi: Jika pesanan sudah lunas (dibayar), jangan ubah status lagi
            if ($lockedOrder->status === Order::STATUS_DIBAYAR) {
                return $lockedOrder;
            }

            // 2. Ekstrak data pembayaran
            $mappedMethod = $this->mapPaymentMethod($paymentType);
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

            $isPaid = $transactionStatus === 'settlement'
                || ($transactionStatus === 'capture' && ($fraudStatus === 'accept' || $fraudStatus === ''));

            // 3. Pembayaran Sukses (settlement / capture accept)
            if ($isPaid) {
                $lockedOrder->update(['status' => Order::STATUS_DIBAYAR]);

                if ($lockedOrder->payment) {
                    $lockedOrder->payment->update([
                        'status'      => Payment::STATUS_BERHASIL,
                        'midtrans_id' => $transactionId ?: $lockedOrder->payment->midtrans_id,
                        'method'      => $mappedMethod ?: $lockedOrder->payment->method,
                        'va_number'   => $vaNumber ?: $lockedOrder->payment->va_number,
                        'bank'        => $bank ?: $lockedOrder->payment->bank,
                        'paid_at'     => isset($payload['settlement_time']) ? Carbon::parse($payload['settlement_time']) : now(),
                    ]);
                }

                $notify = 'paid';

                Log::info('Midtrans: Pesanan berhasil dibayar.', [
                    'order_id'       => $lockedOrder->order_number,
                    'transaction_id' => $transactionId,
                ]);

                return $lockedOrder;
            }

            // 4. Pembayaran Kedaluwarsa (expire) -> batalkan pesanan & buka kunci barang
            if ($transactionStatus === 'expire') {
                if ($lockedOrder->status === Order::STATUS_MENUNGGU_BAYAR) {
                    $lockedOrder->update([
                        'status'        => Order::STATUS_DIBATALKAN,
                        'cancelled_at'  => now(),
                        'cancel_reason' => 'Batas waktu pembayaran kedaluwarsa.',
                    ]);

                    if ($lockedOrder->payment) {
                        $lockedOrder->payment->update([
                            'status' => Payment::STATUS_KEDALUWARSA,
                        ]);
                    }

                    // Buka kembali barang menjadi aktif agar bisa dibeli pengguna lain
                    $lockedOrder->listing()->update(['status' => Listing::AKTIF]);
                    $notify = 'kedaluwarsa';

                    Log::info('Midtrans: Pesanan kedaluwarsa, barang dibuka kembali.', [
                        'order_id'   => $lockedOrder->order_number,
                        'listing_id' => $lockedOrder->listing_id,
                    ]);
                }

                return $lockedOrder;
            }

            // 5. Pembayaran Dibatalkan atau Ditolak (cancel / deny)
            if (in_array($transactionStatus, ['cancel', 'deny'], true)) {
                if ($lockedOrder->status === Order::STATUS_MENUNGGU_BAYAR) {
                    $lockedOrder->update([
                        'status'        => Order::STATUS_DIBATALKAN,
                        'cancelled_at'  => now(),
                        'cancel_reason' => 'Pembayaran ditolak atau dibatalkan.',
                    ]);

                    if ($lockedOrder->payment) {
                        $lockedOrder->payment->update([
                            'status' => Payment::STATUS_GAGAL,
                        ]);
                    }

                    // Buka kembali barang menjadi aktif
                    $lockedOrder->listing()->update(['status' => Listing::AKTIF]);
                    $notify = 'gagal';

                    Log::info('Midtrans: Pesanan dibatalkan/ditolak, barang dibuka kembali.', [
                        'order_id'   => $lockedOrder->order_number,
                        'listing_id' => $lockedOrder->listing_id,
                    ]);
                }

                return $lockedOrder;
            }

            // 6. Pembayaran Masih Pending (misal VA baru di-generate oleh customer)
            if ($transactionStatus === 'pending') {
                if ($lockedOrder->payment && ($transactionId || $mappedMethod || $vaNumber || $bank)) {
                    $lockedOrder->payment->update([
                        'midtrans_id' => $transactionId ?: $lockedOrder->payment->midtrans_id,
                        'method'      => $mappedMethod ?: $lockedOrder->payment->method,
                        'va_number'   => $vaNumber ?: $lockedOrder->payment->va_number,
                        'bank'        => $bank ?: $lockedOrder->payment->bank,
                    ]);
                }
            }

            return $lockedOrder;
        });

        if ($notify) {
            $notifier = app(NotificationService::class);
            if ($notify === 'paid') {
                $notifier->pembayaranBerhasil($result);
            } else {
                $notifier->pembayaranGagalAtauKedaluwarsa($result, $notify);
            }
        }

        return $result;
    }

    // =========================================================================
    // 9.3.2 · Pembayaran setoran (mitra → penyetor) lewat endpoint webhook yang sama
    // =========================================================================

    /** order_id Midtrans untuk setoran selalu berawalan "ST-" (nomor order setor). */
    public static function isSetorOrderId(string $orderId): bool
    {
        return str_starts_with($orderId, 'ST-');
    }

    /**
     * Snap token agar mitra membayar setoran. Token lama dipakai ulang selama transaksinya masih menunggu.
     */
    public function createSetorSnapToken(OrderSetor $order): array
    {
        $order->loadMissing(['user', 'mitra.user', 'category', 'pembayaran']);
        $bayar = $order->pembayaran;

        if ($bayar && $bayar->status === Payment::STATUS_MENUNGGU && $bayar->snap_token && $bayar->amount === $order->total_aktual) {
            return ['token' => $bayar->snap_token, 'redirect_url' => $bayar->snap_redirect_url];
        }

        // Midtrans menolak order_id yang sama dipakai dua kali, jadi tiap percobaan baru dapat akhiran acak.
        $midtransOrderId = $order->order_number.'-'.strtoupper(Str::random(3));
        $mitraUser = $order->mitra?->user;

        $response = Http::withHeaders([
            'Accept'        => 'application/json',
            'Content-Type'  => 'application/json',
            'Authorization' => 'Basic '.base64_encode($this->serverKey.':'),
        ])->post($this->snapBaseUrl.'/transactions', [
            'transaction_details' => ['order_id' => $midtransOrderId, 'gross_amount' => $order->total_aktual],
            'item_details' => [[
                'id'       => $order->order_number,
                'price'    => $order->total_aktual,
                'quantity' => 1,
                'name'     => mb_strimwidth('Setoran '.($order->category?->name ?? 'sampah').' '.$order->berat_aktual.' kg', 0, 50, '...'),
            ]],
            'customer_details' => [
                'first_name' => $order->mitra?->nama_usaha ?? $mitraUser?->name,
                'email'      => $mitraUser?->email ?? 'mitra@reloop.test',
            ],
        ]);

        if (! $response->successful()) {
            Log::error('Midtrans Snap Error (setoran)', ['order_number' => $order->order_number, 'status' => $response->status(), 'response' => $response->body()]);

            throw new RuntimeException('Gagal membuat token pembayaran Midtrans: '.($response->json('error_messages.0') ?? 'Terjadi kesalahan sistem.'));
        }

        SetorPayment::updateOrCreate(['order_setor_id' => $order->id], [
            'midtrans_order_id' => $midtransOrderId,
            'midtrans_id'       => null,
            'method'            => null,
            'amount'            => $order->total_aktual,
            'snap_token'        => $response->json('token'),
            'snap_redirect_url' => $response->json('redirect_url'),
            'status'            => Payment::STATUS_MENUNGGU,
            'paid_at'           => null,
        ]);

        return ['token' => $response->json('token'), 'redirect_url' => $response->json('redirect_url')];
    }

    /** Cek status transaksi setoran langsung ke Midtrans (webhook tidak sampai ke localhost). */
    public function syncSetorWithMidtrans(OrderSetor $order): void
    {
        $bayar = $order->pembayaran;
        if (! $bayar || $bayar->status !== Payment::STATUS_MENUNGGU || ! $bayar->midtrans_order_id) {
            return;
        }

        $payload = $this->getTransactionStatus($bayar->midtrans_order_id);
        if ($payload && isset($payload['transaction_status'])) {
            $this->applySetorPayload($bayar->midtrans_order_id, $payload);
        }
    }

    /**
     * Terapkan notifikasi Midtrans ke pembayaran setoran secara atomik dan idempoten.
     * Mengembalikan status pembayaran setelah diproses, atau null bila transaksi tidak dikenal.
     */
    public function applySetorPayload(string $midtransOrderId, array $payload): ?string
    {
        $baruBerhasil = false;

        $status = DB::transaction(function () use ($midtransOrderId, $payload, &$baruBerhasil) {
            $bayar = SetorPayment::where('midtrans_order_id', $midtransOrderId)->lockForUpdate()->first();
            if (! $bayar) {
                return null;
            }

            // Idempoten: notifikasi yang sama (atau susulan) tidak mengubah pembayaran yang sudah berhasil.
            if ($bayar->status === Payment::STATUS_BERHASIL) {
                return $bayar->status;
            }

            $transactionStatus = (string) ($payload['transaction_status'] ?? '');
            $fraudStatus = (string) ($payload['fraud_status'] ?? '');
            $isPaid = $transactionStatus === 'settlement'
                || ($transactionStatus === 'capture' && in_array($fraudStatus, ['accept', ''], true));

            $data = [
                'midtrans_id' => ($payload['transaction_id'] ?? null) ?: $bayar->midtrans_id,
                'method'      => $this->mapPaymentMethod($payload['payment_type'] ?? null) ?: $bayar->method,
            ];

            if ($isPaid) {
                // Nominal dari Midtrans harus sama dengan nilai bayar yang dikunci saat ditimbang.
                if ((int) round((float) ($payload['gross_amount'] ?? 0)) !== $bayar->amount) {
                    Log::warning('Midtrans: nominal setoran tidak cocok.', ['order_id' => $midtransOrderId, 'gross_amount' => $payload['gross_amount'] ?? null]);

                    return $bayar->status;
                }
                $data += [
                    'status'  => Payment::STATUS_BERHASIL,
                    'paid_at' => isset($payload['settlement_time']) ? Carbon::parse($payload['settlement_time']) : now(),
                ];
                $baruBerhasil = true;
            } elseif ($transactionStatus === 'expire') {
                $data += ['status' => Payment::STATUS_KEDALUWARSA, 'snap_token' => null];
            } elseif (in_array($transactionStatus, ['cancel', 'deny'], true)) {
                $data += ['status' => Payment::STATUS_GAGAL, 'snap_token' => null];
            }

            $bayar->update($data);

            return $bayar->status;
        });

        if ($baruBerhasil) {
            $order = SetorPayment::where('midtrans_order_id', $midtransOrderId)->first()->orderSetor;
            app(NotificationService::class)->pembayaranSetoranTercatat($order);
        }

        return $status;
    }

    /**
     * Map Midtrans payment_type ke enum method payments table: qris, va, ewallet.
     */
    public function mapPaymentMethod(?string $paymentType): ?string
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
