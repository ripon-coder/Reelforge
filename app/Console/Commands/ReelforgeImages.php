<?php

namespace App\Console\Commands;

use App\Models\Job;
use App\Models\Scene;
use Illuminate\Console\Command;

class ReelforgeImages extends Command
{
    protected $signature = 'reelforge:images {job : Job ID} {--adopt : Attach image files the agent saved to the listed paths} {--all : Include scenes that already have an image}';

    protected $description = 'List scene images the agent must generate (agent image driver), or adopt them once saved';

    public function handle(): int
    {
        $job = Job::query()->find((int) $this->argument('job'));
        if (! $job) {
            $this->error('Job not found.');

            return self::FAILURE;
        }

        $preset = $job->formatPreset();
        $prefix = config('reelforge.prompts.image_prefix');
        $suffix = config('reelforge.prompts.image_suffix');
        $exts = ['png', 'jpg', 'jpeg', 'webp'];

        if (! $this->option('adopt')) {
            $todo = [];
            foreach ($job->scenes()->get() as $scene) {
                $hasImage = $scene->image_path
                    && is_file($job->storageDir($scene->image_path))
                    && filesize($job->storageDir($scene->image_path)) > 0;

                if ($hasImage && ! $this->option('all')) {
                    continue;
                }

                $todo[] = [
                    'scene_key' => $scene->scene_key,
                    'prompt' => trim(implode(' ', array_filter([$prefix, $scene->prompt, $suffix]))),
                    'save_to' => $job->storageDir("assets/{$scene->scene_key}.png"),
                    'size' => "{$preset['width']}x{$preset['height']}",
                    'aspect_ratio' => $preset['ratio'],
                ];
            }
            $this->line(json_encode(['job_id' => $job->id, 'images' => $todo], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $missing = [];
        foreach ($job->scenes()->get() as $scene) {
            $found = null;
            if ($scene->image_path && is_file($job->storageDir($scene->image_path)) && filesize($job->storageDir($scene->image_path)) > 0) {
                $found = $scene->image_path;
            }
            foreach ($exts as $ext) {
                $rel = "assets/{$scene->scene_key}.{$ext}";
                $p = $job->storageDir($rel);
                if (is_file($p) && filesize($p) > 0) {
                    $found = $rel;
                    break;
                }
            }
            if (! $found) {
                $missing[] = $scene->scene_key;
                continue;
            }
            $scene->update([
                'image_path' => $found,
                'hash' => Scene::computeHash($scene->narration, $scene->prompt),
            ]);
        }

        if ($missing) {
            $this->error('Missing images for: ' . implode(', ', $missing));

            return self::FAILURE;
        }

        $this->info("Adopted images for job #{$job->id}.");

        $job->refresh();
        if ($job->stage === Job::STAGE_SCRIPT) {
            $job->maybeAutoApprove();
        } elseif ($job->stage === Job::STAGE_ASSETS) {
            if ($job->status === Job::STATUS_FAILED) {
                $job->retry('agent');
            }
            if ($job->fresh()->status === Job::STATUS_QUEUED) {
                \App\Jobs\GenerateAssets::dispatch($job->id);
            }
        }

        return self::SUCCESS;
    }
}
