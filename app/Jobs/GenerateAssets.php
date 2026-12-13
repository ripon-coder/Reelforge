<?php

namespace App\Jobs;

use App\Models\Job;
use App\Models\Scene;
use App\Services\ImageService;
use App\Services\OutputValidator;
use App\Services\TtsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class GenerateAssets implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $jobId)
    {
    }

    public function handle(TtsService $tts, ImageService $images, OutputValidator $validator): void
    {
        /** @var Job|null $job */
        $job = Job::query()->find($this->jobId);
        if (! $job || $job->stage !== Job::STAGE_ASSETS) {
            return;
        }

        if (! $job->claim('worker:GenerateAssets')) {
            return;
        }

        try {
            $preset = $job->formatPreset();
            $ttsExt = config('reelforge.tts.driver', 'edge') === 'edge' ? 'mp3' : 'wav';
            $imgDriver = config('reelforge.image.driver', 'agent');
            $imgExt = match ($imgDriver) {
                'agent' => 'png',
                'cloudflare' => 'jpg',
                default => 'svg',
            };

            foreach ($job->scenes()->get() as $scene) {
                $expectedHash = Scene::computeHash($scene->narration, $scene->prompt);

                $audioExists = $scene->audio_path
                    && is_file($job->storageDir($scene->audio_path))
                    && filesize($job->storageDir($scene->audio_path)) > 0;
                $imageExists = $scene->image_path
                    && is_file($job->storageDir($scene->image_path))
                    && filesize($job->storageDir($scene->image_path)) > 0;

                $hashChanged = $scene->hash !== $expectedHash;
                $needAudio = ! $job->voiceover_path && ($hashChanged || ! $audioExists);
                $needImage = $hashChanged || ! $imageExists;

                // Content hashing: skip regeneration of whatever is already intact for this narration + prompt.
                if (! $needAudio && ! $needImage) {
                    continue;
                }

                $audioRel = "audio/{$scene->scene_key}.{$ttsExt}";
                $imageRel = "assets/{$scene->scene_key}.{$imgExt}";

                if ($job->voiceover_path) {
                    $scene->update([
                        'hash' => $expectedHash,
                        'audio_path' => null,
                        'duration_seconds' => $scene->duration_seconds ?: 3.0,
                    ]);
                } elseif ($needAudio) {
                    $duration = $tts->synthesize($scene->narration, $job->storageDir($audioRel));
                    $scene->update([
                        'hash' => $expectedHash,
                        'audio_path' => $audioRel,
                        'duration_seconds' => $duration,
                    ]);
                }

                if ($needImage) {
                    $images->generate(
                        trim(implode(' ', array_filter([
                            config('reelforge.prompts.image_prefix'),
                            $scene->prompt,
                            config('reelforge.prompts.image_suffix'),
                        ]))),
                        $job->storageDir($imageRel),
                        (int) $preset['width'],
                        (int) $preset['height']
                    );
                    $scene->update([
                        'hash' => $expectedHash,
                        'image_path' => $imageRel,
                    ]);
                }
            }
            $errors = $validator->validateAssets($job);
            if (! empty($errors)) {
                throw new RuntimeException(implode('; ', $errors));
            }

            $job->markAwaitingReview('worker:GenerateAssets', 'Assets generated and validated.');
            $job->maybeAutoApprove();
        } catch (Throwable $e) {
            $job->markFailed('worker:GenerateAssets', $e->getMessage());
        }
    }
}
