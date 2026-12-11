<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAlertRead extends Model
{
    protected $fillable = [
        'user_id',
        'admission_event_id',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admissionEvent(): BelongsTo
    {
        return $this->belongsTo(AdmissionEvent::class);
    }
}
