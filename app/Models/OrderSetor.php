<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * 9.1.2 · Model Order Setor ke Mitra Pengepul (PPLTIMB-170).
 */
class OrderSetor extends Model
{
    public const STATUS_MENUNGGU = 'menunggu';
    public const STATUS_DITERIMA = 'diterima';
    public const STATUS_DITIMBANG = 'ditimbang';
    public const STATUS_SELESAI = 'selesai';
    public const STATUS_DIBATALKAN = 'dibatalkan';
    public const STATUS_DITOLAK = 'ditolak';

    public const METODE_JEMPUT = 'jemput';
    public const METODE_ANTAR = 'antar';

    public const STATUS = [
        self::STATUS_MENUNGGU    => 'Menunggu konfirmasi',
        self::STATUS_DITERIMA    => 'Diterima pengepul',
        self::STATUS_DITIMBANG   => 'Ditimbang & dibayar',
        self::STATUS_SELESAI     => 'Selesai',
        self::STATUS_DIBATALKAN  => 'Dibatalkan',
        self::STATUS_DITOLAK     => 'Ditolak',
    ];

    public const METODE = [
        self::METODE_JEMPUT => 'Jemput ke Rumah',
        self::METODE_ANTAR  => 'Antar Sendiri ke Lapak',
    ];

    public const METODE_BAYAR_TUNAI = 'tunai';
    public const METODE_BAYAR_TRANSFER = 'transfer';

    public const METODE_BAYAR = [
        self::METODE_BAYAR_TUNAI    => 'Tunai di tempat',
        self::METODE_BAYAR_TRANSFER => 'Transfer',
    ];

    protected $table = 'order_setor';

    protected $fillable = [
        'order_number',
        'user_id',
        'mitra_id',
        'category_id',
        'perkiraan_berat',
        'harga_per_kg',
        'total_estimasi',
        'metode',
        'alamat_jemput',
        'patokan',
        'catatan',
        'jadwal_jemput_tanggal',
        'jadwal_jemput_mulai',
        'jadwal_jemput_selesai',
        'catatan_jemput',
        'status',
        'berat_aktual',
        'total_aktual',
        'metode_bayar',
        'catatan_timbang',
        'confirmed_at',
        'weighed_at',
        'completed_at',
        'cancelled_at',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'perkiraan_berat'       => 'float',
            'berat_aktual'          => 'float',
            'harga_per_kg'          => 'integer',
            'total_estimasi'        => 'integer',
            'total_aktual'          => 'integer',
            'jadwal_jemput_tanggal' => 'date',
            'confirmed_at'          => 'datetime',
            'weighed_at'            => 'datetime',
            'completed_at'          => 'datetime',
            'cancelled_at'          => 'datetime',
        ];
    }

    public static function generateOrderNumber(): string
    {
        $prefix = 'ST-' . now()->format('Ymd') . '-';
        do {
            $number = $prefix . strtoupper(Str::random(4));
        } while (static::where('order_number', $number)->exists());

        return $number;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mitra(): BelongsTo
    {
        return $this->belongsTo(MitraPengepul::class, 'mitra_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** 9.3.2 · Pembayaran setoran dari mitra ke penyetor. */
    public function pembayaran(): HasOne
    {
        return $this->hasOne(SetorPayment::class);
    }

    /** 9.4.2 · Rating & ulasan dari customer untuk pengepul. */
    public function review(): HasOne
    {
        return $this->hasOne(MitraReview::class, 'order_setor_id');
    }

    public function scopeMenunggu(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_MENUNGGU);
    }

    public function scopeBerjalan(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_MENUNGGU, self::STATUS_DITERIMA, self::STATUS_DITIMBANG]);
    }

    public function scopeSelesai(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_SELESAI, self::STATUS_DIBATALKAN, self::STATUS_DITOLAK]);
    }

    /** 9.2.2 · Filter order setor milik mitra pengepul tertentu. */
    public function scopeMilikMitra(Builder $query, MitraPengepul|int $mitra): Builder
    {
        $mitraId = $mitra instanceof MitraPengepul ? $mitra->id : $mitra;

        return $query->where('mitra_id', $mitraId);
    }

    public function isCustomer(User|int $user): bool
    {
        $id = $user instanceof User ? $user->id : $user;

        return (int) $this->user_id === (int) $id;
    }

    public function isMitra(User|int $user): bool
    {
        $id = $user instanceof User ? $user->id : $user;

        return (int) $this->mitra?->user_id === (int) $id;
    }

    public function canBeCancelled(): bool
    {
        return $this->status === self::STATUS_MENUNGGU;
    }

    /** 9.2.2 · Order hanya bisa diterima pengepul saat masih menunggu konfirmasi. */
    public function canBeAccepted(): bool
    {
        return $this->status === self::STATUS_MENUNGGU;
    }

    /** 9.2.2 · Order hanya bisa ditolak pengepul saat masih menunggu konfirmasi. */
    public function canBeRejected(): bool
    {
        return $this->status === self::STATUS_MENUNGGU;
    }

    /** 9.2.2 · Jadwal penjemputan hanya untuk metode Jemput dan order sudah diterima. */
    public function canSetPickupSchedule(): bool
    {
        return $this->metode === self::METODE_JEMPUT && $this->status === self::STATUS_DITERIMA;
    }

    /** 9.2.2 · Berat aktual dapat diinput saat status diterima (atau diperbarui saat ditimbang). */
    public function canBeWeighed(): bool
    {
        return in_array($this->status, [self::STATUS_DITERIMA, self::STATUS_DITIMBANG], true)
            && ! $this->sudahDibayar(); // nilai bayar terkunci setelah dibayar (9.3)
    }

    /** 9.3.2 · Mitra bisa membayar setelah ditimbang dan selama pembayaran belum berhasil. */
    public function canBePaid(): bool
    {
        return $this->status === self::STATUS_DITIMBANG
            && $this->total_aktual !== null
            && ! $this->sudahDibayar();
    }

    /** 9.3.2 · Catat pembayaran tunai yang sudah diserahkan mitra (panggil di dalam transaksi). */
    public function catatPembayaranTunai(): SetorPayment
    {
        return SetorPayment::updateOrCreate(['order_setor_id' => $this->id], [
            'midtrans_order_id' => null,
            'snap_token'        => null,
            'method'            => SetorPayment::METHOD_TUNAI,
            'amount'            => $this->total_aktual,
            'status'            => Payment::STATUS_BERHASIL,
            'paid_at'           => now(),
        ]);
    }

    public function sudahDibayar(): bool
    {
        return (bool) $this->pembayaran?->isBerhasil();
    }

    /** 9.3.2 · Penyetor menyelesaikan order setelah pembayaran tercatat berhasil. */
    public function canBeCompleted(): bool
    {
        return $this->status === self::STATUS_DITIMBANG
            && $this->berat_aktual !== null
            && $this->total_aktual !== null
            && $this->sudahDibayar();
    }

    public function isJemput(): bool
    {
        return $this->metode === self::METODE_JEMPUT;
    }

    /** 9.2.2 · Hitung nilai bayar memakai harga_per_kg terkunci dari 9.1 (tanpa potongan komisi). */
    public function hitungNilaiBayar(float $beratAktual): int
    {
        return (int) round($beratAktual * $this->harga_per_kg);
    }

    public function jadwalJemputLabel(): ?string
    {
        if (! $this->jadwal_jemput_tanggal) {
            return null;
        }

        $tanggal = $this->jadwal_jemput_tanggal->translatedFormat('d M Y');

        if ($this->jadwal_jemput_mulai && $this->jadwal_jemput_selesai) {
            $mulai = str_replace(':', '.', $this->jadwal_jemput_mulai);
            $selesai = str_replace(':', '.', $this->jadwal_jemput_selesai);

            return "{$tanggal}, {$mulai}–{$selesai}";
        }

        return $tanggal;
    }

    public function metodeBayarLabel(): ?string
    {
        return $this->metode_bayar ? (self::METODE_BAYAR[$this->metode_bayar] ?? $this->metode_bayar) : null;
    }

    public function isMenunggu(): bool
    {
        return $this->status === self::STATUS_MENUNGGU;
    }

    public function isSelesai(): bool
    {
        return $this->status === self::STATUS_SELESAI;
    }

    public function isDibatalkan(): bool
    {
        return in_array($this->status, [self::STATUS_DIBATALKAN, self::STATUS_DITOLAK]);
    }

    public function getBeratAsliAttribute(): ?float
    {
        return $this->berat_aktual;
    }

    public function getTotalFinalAttribute(): ?int
    {
        return $this->total_aktual;
    }

    public function metodeLabel(): string
    {
        return self::METODE[$this->metode] ?? $this->metode;
    }

    public function statusLabel(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }
}
