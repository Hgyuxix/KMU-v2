<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrasiSurat extends Model
{
    protected $fillable = [
        'permohonan_id',
        'kelurahan_id',
        'tahun',
        'nomor_urut',
        'nomor_registrasi',
        'tanggal_registrasi',
        'diregistrasi_oleh',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'nomor_urut' => 'integer',
        'tanggal_registrasi' => 'date',
    ];

    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(Permohonan::class, 'permohonan_id', 'id');
    }

    public function kelurahan(): BelongsTo
    {
        return $this->belongsTo(Kelurahan::class, 'kelurahan_id', 'id');
    }

    public function diregistrasiOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diregistrasi_oleh');
    }
}
