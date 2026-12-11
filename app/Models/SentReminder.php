<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SentReminder extends Model
{
    protected $fillable = [
        'subscriber_id',
        'admission_event_id',
        'lead_days',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'lead_days' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    public function admissionEvent(): BelongsTo
    {
        return $this->belongsTo(AdmissionEvent::class);
    }
}
