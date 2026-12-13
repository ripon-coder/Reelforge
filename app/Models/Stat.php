<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Stat extends Model
{
    protected $fillable = [
        'job_id',
        'youtube_id',
        'views',
        'avg_view_duration',
        'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'views' => 'integer',
            'avg_view_duration' => 'float',
            'fetched_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class, 'job_id');
    }
}
