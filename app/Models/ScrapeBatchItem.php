<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScrapeBatchItem extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_RUNNING = 'running';

    public const STATUS_DEFERRED = 'deferred';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'scrape_batch_id',
        'university_id',
        'status',
        'error',
        'pages_json',
        'events_created',
        'artifact_path',
        'started_at',
        'finished_at',
        'deferred_until',
    ];

    protected function casts(): array
    {
        return [
            'pages_json' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'deferred_until' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ScrapeBatch::class, 'scrape_batch_id');
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }
}
