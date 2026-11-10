<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;


class Layanan extends Model
{
    protected $fillable = [
        'nama',
        'deskripsi',
        'tte',
        'aktif',
        'alur_tte',
    ];

    protected $casts = [
        'tte' => 'boolean',
        'aktif' => 'boolean',
        'alur_tte' => 'string',
    ];

    public function persyaratans(): HasMany
    {
        return $this->hasMany(Persyaratan::class);
    }

    public function ttdWargaPersyaratans(): Collection
    {
        return $this->persyaratans
            ->where('aktif', true)
            ->where('butuh_ttd_warga', true)
            ->values();
    }

    public function requiresTtdWarga(): bool
    {
        return $this->ttdWargaPersyaratans()->isNotEmpty();
    }

    public function permohonans(): HasMany
    {
        return $this->hasMany(Permohonan::class);
    }

    public function templateSurat(): HasOne
    {
        return $this->hasOne(TemplateSurat::class);
    }

    public function kelurahan(): BelongsTo
    {
        return $this->belongsTo(Kelurahan::class);
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function pemroses(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diproses_oleh');
    }
}
