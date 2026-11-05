<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PenerbitanSurat extends Model
{
    protected $fillable = [
        'permohonan_id',
        'nomor_surat',
        'verification_token',
        'tanggal_terbit',
        'status',
        'digantikan_oleh_id',
        'pengganti_dari_id',
        'is_tte',
        'diterbitkan_oleh',
    ];

    protected $casts = [
        'is_tte' => 'boolean',
        'tanggal_terbit' => 'date',
    ];

    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(Permohonan::class);
    }

    public function diterbitkanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diterbitkan_oleh');
    }

    public function digantikanOleh(): BelongsTo
    {
        return $this->belongsTo(PenerbitanSurat::class, 'digantikan_oleh_id');
    }

    public function penggantiDari(): BelongsTo
    {
        return $this->belongsTo(PenerbitanSurat::class, 'pengganti_dari_id');
    }

    public function revocations(): HasMany
    {
        return $this->hasMany(PencabutanSurat::class, 'penerbitan_surat_id');
    }
    public function isAktif(): bool
    {
        return $this->status === 'aktif';
    }

    public function isSuspend(): bool
    {
        return $this->status === 'suspend';
    }

    public function isDicabut(): bool
    {
        return $this->status === 'dicabut';
    }

    public function isDigantikan(): bool
    {
        return $this->status === 'digantikan';
    }
}