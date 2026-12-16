<?php

namespace App\Models;

use App\Support\ListingFilter;
use App\Support\NominalRupiah;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Listing extends Model
{
    public const AKTIF = 'aktif';
    public const DIPESAN = 'dipesan';
    public const TERJUAL = 'terjual';
    public const DRAFT = 'draft';
    public const DIHAPUS = 'dihapus';

    public const KONDISI = [
        'seperti_baru' => ['Seperti baru', 'Hampir tanpa bekas'],
        'baik'         => ['Baik', 'Wajar dipakai'],
        'ada_minus'    => ['Ada minus', 'Ada cacat kecil'],
    ];

    /** Label + kelas badge kondisi di kartu barang (beranda, cari). */
    public const BADGE_KONDISI = [
        'seperti_baru' => ['Seperti baru', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'baik'         => ['Baik', 'bg-sky-50 text-sky-700 ring-sky-200'],
        'ada_minus'    => ['Ada minus', 'bg-amber-50 text-amber-800 ring-amber-200'],
    ];

    public const MAKS_FOTO = 5;

    protected $fillable = [
        'user_id',
        'category_id',
        'kelurahan_id',
        'title',
        'description',
        'price',
        'is_negotiable',
        'condition',
        'condition_note',
        'status',
        'view_count',
        'material',
        'size',
        'usage_duration',
        'quantity',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'price'         => 'decimal:0',
            'is_negotiable' => 'boolean',
            'published_at'  => 'datetime',
        ];
    }

    public function scopeMilik($query, User $user)
    {
        return $query->where('user_id', $user->id)->where('status', '!=', self::DIHAPUS);
    }

    /** Barang yang tayang untuk pembeli. */
    public function scopeAktif($query)
    {
        return $query->where('listings.status', self::AKTIF);
    }

    /** Cari di judul dan deskripsi barang aktif (5.1.3). */
    public function scopeCari($query, ?string $keyword)
    {
        return ListingFilter::cari($query, $keyword);
    }

    /** Filter kategori barang berdasarkan ID atau slug (5.1.4). */
    public function scopeKategori($query, mixed $kategori)
    {
        return ListingFilter::kategori($query, $kategori);
    }

    /** Filter rentang harga min dan maks (5.1.4). */
    public function scopeHarga($query, mixed $min = null, mixed $max = null)
    {
        return ListingFilter::harga($query, $min, $max);
    }

    /** Filter wilayah dari tingkat provinsi sampai desa/kelurahan (5.1.5). */
    public function scopeWilayah($query, array|int|string|null $wilayah = null, mixed ...$tingkat)
    {
        return ListingFilter::wilayah($query, $wilayah, ...$tingkat);
    }

    /** Normalisasi input angka atau format nominal uang rupiah. */
    public static function bersihkanNominal(mixed $nilai): ?float
    {
        return NominalRupiah::parse($nilai);
    }

    /** Urutkan barang dari yang terdekat dengan lokasi pembeli (titik + desa). */
    public function scopeTerdekat($query, Profile|User|null $lokasi = null)
    {
        return ListingFilter::terdekat($query, $lokasi);
    }

    /** Data kartu barang di beranda. */
    public function kartu(): array
    {
        return [
            'id'      => $this->id,
            'judul'   => $this->title,
            'harga'   => (int) $this->price,
            'kondisi' => self::BADGE_KONDISI[$this->condition],
            'rating'  => $this->user->profile?->avg_rating,
            'lokasi'  => $this->jarak_km !== null ? number_format($this->jarak_km, 1, ',', '.').' km' : $this->kelurahan?->nama,
            'foto'    => $this->primaryPhoto?->url,
        ];
    }

    /** Jarak ke pembeli dalam km; hanya terisi bila diambil lewat scopeTerdekat() dan kedua titik diketahui. */
    protected function jarakKm(): Attribute
    {
        return Attribute::get(fn () => isset($this->attributes['jarak_derajat2'])
            ? sqrt((float) $this->attributes['jarak_derajat2']) * 111.195
            : null);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function kelurahan(): BelongsTo
    {
        return $this->belongsTo(WilayahKelurahan::class, 'kelurahan_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ListingPhoto::class)->orderBy('sort_order');
    }

    public function primaryPhoto(): HasOne
    {
        return $this->hasOne(ListingPhoto::class)->orderBy('sort_order');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
