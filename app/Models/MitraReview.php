<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MitraReview extends Model
{
    protected $fillable = [
        'order_setor_id',
        'mitra_id',
        'reviewer_id',
        'rating',
        'body',
    ];

    public function orderSetor(): BelongsTo
    {
        return $this->belongsTo(OrderSetor::class);
    }

    public function mitra(): BelongsTo
    {
        return $this->belongsTo(MitraPengepul::class, 'mitra_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
