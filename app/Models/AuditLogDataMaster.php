<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLogDataMaster extends Model
{
    protected $table = 'audit_log_data_master';

    protected $fillable = [
        'kelurahan_id',
        'user_id',
        'perubahan',
    ];

    protected $casts = [
        'perubahan' => 'array',
    ];

    public function kelurahan(): BelongsTo
    {
        return $this->belongsTo(Kelurahan::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
