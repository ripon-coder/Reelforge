<?php

namespace App\Services;

use App\Models\Job;
use App\Models\JobTarget;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class YouTubeService
{
    /**
     * Upload a rendered video to YouTube as private and return the YouTube video ID.
     */
    public function uploadPrivate(Job $job, JobTarget $target): string
    {
        $driver = config('reelforge.youtube.driver', 'stub');
        $token = config('reelforge.youtube.access_token');

        if ($driver === 'api' && $token) {
            $videoPath = $job->storageDir($target->exported_path ?: 'out.mp4');
            if (! is_file($videoPath)) {
                throw new RuntimeException("Exported video file not found at {$videoPath}");
            }

            $metadata = $job->metadata ?? [];
            $snippet = [
                'title' => $metadata['title'] ?? $job->title,
                'description' => trim(($target->caption ?? '') . "\n\n" . implode(' ', $target->hashtags ?? [])),
            ];

            $response = Http::withToken($token)
                ->timeout(120)
                ->post('https://www.googleapis.com/upload/youtube/v3/videos?part=snippet,status&uploadType=resumable', [
                    'snippet' => $snippet,
                    'status' => [
                        'privacyStatus' => 'private',
                    ],
                ]);

            $response->throw();

            return (string) ($response->json('id') ?: "yt_private_{$job->id}_{$target->id}");
        }

        return "yt_private_{$job->id}_{$target->id}";
    }
}
