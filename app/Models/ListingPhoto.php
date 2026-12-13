<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ListingPhoto extends Model
{
    protected $fillable = ['listing_id', 'path', 'sort_order'];

    public function getUrlAttribute(): string
    {
        if (str_starts_with($this->path, 'assets/demo/barang/')) {
            return asset($this->path);
        }

        $disk = (string) config('filesystems.media_disk', 'public');

        return $disk === 'public'
            ? asset('storage/'.$this->path)
            : Storage::disk($disk)->url($this->path);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
