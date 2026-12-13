<?php

namespace App\Jobs;

use App\Models\Job;
use App\Models\JobTarget;
use App\Services\YouTubeService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class UploadVideo implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $jobId)
    {
    }

    public function handle(YouTubeService $youtube): void
    {
        /** @var Job|null $job */
        $job = Job::query()->find($this->jobId);
        if (! $job || $job->stage !== Job::STAGE_UPLOAD) {
            return;
        }

        if (! $job->claim('worker:UploadVideo')) {
            return;
        }

        try {
            foreach ($job->targets()->get() as $target) {
                if (in_array($target->platform, ['short', 'long'], true)) {
                    $youtubeId = $youtube->uploadPrivate($job, $target);
                    $target->update([
                        'status' => JobTarget::STATUS_UPLOADED,
                        'external_id' => $youtubeId,
                        'error' => null,
                    ]);
                } else {
                    // Reels & TikTok: prepared for manual upload with Copy caption & Download video.
                    $target->update([
                        'status' => JobTarget::STATUS_EXPORTED,
                        'error' => null,
                    ]);
                }
            }

            $job->markDone('worker:UploadVideo', 'Upload stage completed (YouTube private / manual exports ready).');
        } catch (Throwable $e) {
            $job->markFailed('worker:UploadVideo', $e->getMessage());
        }
    }
}
