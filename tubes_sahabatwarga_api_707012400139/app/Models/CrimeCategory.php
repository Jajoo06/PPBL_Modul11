<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CrimeCategory extends Model
{
    protected $fillable = [
        'nama_kategori',
        'deskripsi',
    ];

    public function crimeReports(): HasMany
    {
        return $this->hasMany(CrimeReport::class, 'category_id');
    }
}
