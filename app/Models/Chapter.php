<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Chapter extends Model
{
    protected $fillable = [
        'job_id',
        'chapter_key',
        'position',
        'title',
        'summary',
        'approved',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'approved' => 'boolean',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class, 'job_id');
    }

    public function scenes(): HasMany
    {
        return $this->hasMany(Scene::class, 'chapter_id')->orderBy('position');
    }
}
