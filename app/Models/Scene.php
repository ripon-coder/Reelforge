<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Scene extends Model
{
    protected $fillable = [
        'job_id',
        'chapter_id',
        'scene_key',
        'position',
        'narration',
        'prompt',
        'hash',
        'approved',
        'revision',
        'audio_path',
        'image_path',
        'duration_seconds',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'approved' => 'boolean',
            'revision' => 'integer',
            'duration_seconds' => 'float',
        ];
    }

    public static function computeHash(string $narration, string $prompt): string
    {
        return sha1(trim($narration) . "\n" . trim($prompt));
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class, 'job_id');
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class, 'chapter_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'scene_id')->orderBy('id');
    }
}
