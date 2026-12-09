<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** 10.3 · Badge pencapaian. Hanya penanda, tidak bernilai uang. */
class Badge extends Model
{
    /** Kriteria yang bisa dipilih admin. */
    public const METRICS = [
        'streak'            => 'Hari streak berturut-turut',
        'deposit_completed' => 'Jumlah setoran selesai',
        'items_sold'        => 'Jumlah barang terjual',
        'order_completed'   => 'Jumlah pesanan selesai (beli atau jual)',
        'listing_published' => 'Jumlah barang dipasang',
    ];

    /** Ilustrasi yang tersedia di public/assets/illust/badges. */
    public const IMAGES = [
        'streak-7'        => 'Api · 7',
        'streak-30'       => 'Api · 30',
        'streak-100'      => 'Api · 100',
        'setoran-pertama' => 'Setoran',
        'terjual-10'      => 'Terjual',
    ];

    protected $fillable = ['name', 'description', 'metric', 'target', 'image', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['target' => 'integer', 'is_active' => 'boolean'];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_badges')->withTimestamps();
    }
}
