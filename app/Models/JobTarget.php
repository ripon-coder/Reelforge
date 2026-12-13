<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobTarget extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_EXPORTED = 'exported';
    public const STATUS_UPLOADED = 'uploaded';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'job_id',
        'platform',
        'status',
        'external_id',
        'caption',
        'hashtags',
        'exported_path',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'hashtags' => 'array',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class, 'job_id');
    }
}
