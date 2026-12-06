<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 9.3.2 · Pembayaran setoran dari mitra pengepul ke penyetor (PPLTIMB-201).
 */
class SetorPayment extends Model
{
    public const METHOD_TUNAI = 'tunai';

    public const METODE = [
        self::METHOD_TUNAI     => 'Tunai di tempat',
        Payment::METHOD_QRIS    => 'QRIS · Midtrans',
        Payment::METHOD_VA      => 'Virtual account · Midtrans',
        Payment::METHOD_EWALLET => 'E-wallet · Midtrans',
    ];

    protected $fillable = [
        'order_setor_id',
        'midtrans_order_id',
        'midtrans_id',
        'method',
        'amount',
        'snap_token',
        'snap_redirect_url',
        'status',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount'  => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function orderSetor(): BelongsTo
    {
        return $this->belongsTo(OrderSetor::class);
    }

    public function isBerhasil(): bool
    {
        return $this->status === Payment::STATUS_BERHASIL;
    }

    public function metodeLabel(): string
    {
        return self::METODE[$this->method] ?? 'Midtrans';
    }
}
