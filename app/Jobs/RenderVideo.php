<?php

namespace App\Jobs;

use App\Models\Job;
use App\Services\OutputValidator;
use App\Services\VideoRendererService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class RenderVideo implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $jobId)
    {
    }

    public function handle(VideoRendererService $renderer, OutputValidator $validator): void
    {
        /** @var Job|null $job */
        $job = Job::query()->find($this->jobId);
        if (! $job || $job->stage !== Job::STAGE_RENDER) {
            return;
        }

        if (! $job->claim('worker:RenderVideo')) {
            return;
        }

        try {
            $renderer->render($job);

            $errors = $validator->validateRender($job);
            if (! empty($errors)) {
                throw new RuntimeException(implode('; ', $errors));
            }

            $job->markAwaitingReview('worker:RenderVideo', 'Video rendered and exported for all targets.');
        } catch (Throwable $e) {
            $job->markFailed('worker:RenderVideo', $e->getMessage());
        }
    }
}
