<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Campus extends Model
{
    protected $table = 'university_campuses';

    protected $fillable = [
        'university_id',
        'name',
        'city',
    ];

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }
}
