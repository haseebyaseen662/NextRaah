<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScrapeBatch extends Model
{
    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const TRIGGER_SCHEDULED = 'scheduled';

    public const TRIGGER_MANUAL = 'manual';

    protected $fillable = [
        'status',
        'trigger',
        'total_items',
        'succeeded_items',
        'failed_items',
        'started_at',
        'deadline_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'deadline_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ScrapeBatchItem::class);
    }

    public function isPastDeadline(): bool
    {
        return $this->deadline_at !== null && $this->deadline_at->isPast();
    }
}
