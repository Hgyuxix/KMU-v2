<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PejabatKecamatan extends Model
{
    protected $table = 'pejabat_kecamatan';

    protected $fillable = [
        'nama_camat',
        'nip_camat',
        'nik_camat',
    ];

    public static function singleton(): self
    {
        return static::query()->firstOrFail();
    }
}
