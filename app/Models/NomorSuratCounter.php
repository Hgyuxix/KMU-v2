<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NomorSuratCounter extends Model
{
    use HasFactory;

    protected $fillable = [
        'tahun',
        'nilai_terakhir',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'nilai_terakhir' => 'integer',
    ];
}
