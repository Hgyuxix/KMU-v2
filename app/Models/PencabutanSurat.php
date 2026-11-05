<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PencabutanSurat extends Model
{
    protected $fillable = [
        'penerbitan_surat_id',
        'diajukan_oleh',
        'alasan',
        'diajukan_at',
        'status',
        'dikonfirmasi_oleh',
        'dikonfirmasi_at',
        'catatan_konfirmasi',
        'status_sebelumnya',
    ];

    protected $casts = [
        'diajukan_at' => 'datetime',
        'dikonfirmasi_at' => 'datetime',
    ];

    public function penerbitanSurat(): BelongsTo
    {
        return $this->belongsTo(PenerbitanSurat::class, 'penerbitan_surat_id');
    }

    public function diajukanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diajukan_oleh');
    }

    public function dikonfirmasiOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikonfirmasi_oleh');
    }

    public function isMenungguKonfirmasi(): bool
    {
        return $this->status === 'menunggu_konfirmasi';
    }

    public function isSalah(): bool
    {
        return $this->status === 'salah';
    }

    public function isTidakSalah(): bool
    {
        return $this->status === 'tidak_salah';
    }
}