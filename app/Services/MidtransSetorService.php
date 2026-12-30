<?php

namespace App\Services;

use App\Models\OrderSetor;
use App\Models\Payment;
use App\Models\SetorPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Layanan pembayaran Midtrans khusus transaksi setoran sampah (mitra ke penyetor).
 */
class MidtransSetorService
{
    public function __construct(
        private readonly MidtransService $midtrans,
    ) {}

    /**
     * Buat atau gunakan ulang Snap token agar mitra dapat membayar setoran.
     */
    public function createSnapToken(OrderSetor $order): array
    {
        // Klik ganda: request kedua menunggu lalu memakai token dari request pertama, bukan membuat transaksi Midtrans baru.
        return Cache::lock('setor-snap:'.$order->id, 30)->block(15, fn () => $this->buatAtauPakaiToken($order));
    }

    private function buatAtauPakaiToken(OrderSetor $order): array
    {
        $order->loadMissing(['user', 'mitra.user', 'category']);
        $order->load('pembayaran'); // baca ulang setelah lock, bisa saja baru dibuat request lain
        $bayar = $order->pembayaran;

        if ($bayar && $bayar->status === Payment::STATUS_MENUNGGU && $bayar->snap_token && $bayar->amount === $order->total_aktual) {
            return ['token' => $bayar->snap_token, 'redirect_url' => $bayar->snap_redirect_url];
        }

        // Midtrans menolak order_id yang sama dipakai dua kali, jadi tiap percobaan baru dapat akhiran acak.
        $midtransOrderId = $order->order_number.'-'.strtoupper(Str::random(3));
        $mitraUser = $order->mitra?->user;

        $data = $this->midtrans->requestSnapTransaction([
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
        ], 'setoran', $order->order_number);

        SetorPayment::updateOrCreate(['order_setor_id' => $order->id], [
            'midtrans_order_id' => $midtransOrderId,
            'midtrans_id'       => null,
            'method'            => null,
            'amount'            => $order->total_aktual,
            'snap_token'        => $data['token'] ?? null,
            'snap_redirect_url' => $data['redirect_url'] ?? null,
            'status'            => Payment::STATUS_MENUNGGU,
            'paid_at'           => null,
        ]);

        return ['token' => $data['token'] ?? null, 'redirect_url' => $data['redirect_url'] ?? null];
    }

    /** Cek status transaksi setoran langsung ke Midtrans API. */
    public function syncWithMidtrans(OrderSetor $order): void
    {
        $bayar = $order->pembayaran;
        if (! $bayar || $bayar->status !== Payment::STATUS_MENUNGGU || ! $bayar->midtrans_order_id) {
            return;
        }

        $payload = $this->midtrans->getTransactionStatus($bayar->midtrans_order_id);
        if ($payload && isset($payload['transaction_status'])) {
            $this->applyPayload($bayar->midtrans_order_id, $payload);
        }
    }

    /**
     * Terapkan notifikasi Midtrans ke pembayaran setoran secara atomik dan idempoten.
     */
    public function applyPayload(string $midtransOrderId, array $payload): ?string
    {
        $orderSetorId = null;

        $status = DB::transaction(function () use ($midtransOrderId, $payload, &$orderSetorId) {
            $bayar = SetorPayment::where('midtrans_order_id', $midtransOrderId)->lockForUpdate()->first();
            if (! $bayar) {
                return null;
            }

            if ($bayar->status === Payment::STATUS_BERHASIL) {
                return $bayar->status;
            }

            $transactionStatus = (string) ($payload['transaction_status'] ?? '');
            $fraudStatus = (string) ($payload['fraud_status'] ?? '');

            $data = [
                'midtrans_id' => ($payload['transaction_id'] ?? null) ?: $bayar->midtrans_id,
                'method'      => $this->midtrans->mapPaymentMethod($payload['payment_type'] ?? null) ?: $bayar->method,
            ];

            if ($this->midtrans->isMidtransPaid($transactionStatus, $fraudStatus)) {
                if ((int) round((float) ($payload['gross_amount'] ?? 0)) !== $bayar->amount) {
                    Log::warning('Midtrans: nominal setoran tidak cocok.', ['order_id' => $midtransOrderId, 'gross_amount' => $payload['gross_amount'] ?? null]);

                    return $bayar->status;
                }
                $data += [
                    'status'  => Payment::STATUS_BERHASIL,
                    'paid_at' => isset($payload['settlement_time']) ? Carbon::parse($payload['settlement_time']) : now(),
                ];
                $orderSetorId = $bayar->order_setor_id;
            } elseif ($transactionStatus === 'expire') {
                $data += ['status' => Payment::STATUS_KEDALUWARSA, 'snap_token' => null];
            } elseif (in_array($transactionStatus, ['cancel', 'deny'], true)) {
                $data += ['status' => Payment::STATUS_GAGAL, 'snap_token' => null];
            }

            $bayar->update($data);

            return $bayar->status;
        });

        if ($orderSetorId) {
            $order = OrderSetor::find($orderSetorId);
            if ($order) {
                app(OrderSetorNotificationService::class)->pembayaranSetoranTercatat($order);
            }
        }

        return $status;
    }
}
