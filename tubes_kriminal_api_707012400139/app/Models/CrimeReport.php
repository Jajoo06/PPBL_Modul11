<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrimeReport extends Model
{
    protected $fillable = [
        'category_id',
        'user_id',
        'judul',
        'deskripsi',
        'lokasi',
        'tanggal_kejadian',
        'status',
        'bukti',
    ];

    protected $hidden = ['bukti'];

    protected $appends = ['bukti_url'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(CrimeCategory::class, 'category_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function buktiUrl(): Attribute
    {
        return Attribute::get(
            fn (): ?string => $this->bukti
                ? url("/api/reports/{$this->id}/bukti")
                : null
        );
    }
}
