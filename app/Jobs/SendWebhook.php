<?php

namespace App\Jobs;

use App\Models\Job;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Throwable;

class SendWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $jobId, public string $status)
    {
    }

    public function handle(): void
    {
        $url = config('reelforge.webhook.url');
        if (! $url) {
            return;
        }

        $job = Job::query()->find($this->jobId);
        if (! $job) {
            return;
        }

        $body = json_encode([
            'event' => 'job.' . $this->status,
            'job' => [
                'id' => $job->id,
                'title' => $job->title,
                'video_type' => $job->video_type,
                'stage' => $job->stage,
                'status' => $job->status,
                'error' => $job->error,
                'url' => url("/jobs/{$job->id}"),
            ],
            'sent_at' => now()->toIso8601String(),
        ], JSON_UNESCAPED_SLASHES);

        $headers = ['Content-Type' => 'application/json'];
        if ($secret = config('reelforge.webhook.secret')) {
            $headers['X-Reelforge-Signature'] = 'sha256=' . hash_hmac('sha256', $body, (string) $secret);
        }

        try {
            Http::withHeaders($headers)->timeout(10)->withBody($body, 'application/json')->post($url)->throw();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
