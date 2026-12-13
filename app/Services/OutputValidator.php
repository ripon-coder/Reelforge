<?php

namespace App\Services;

use App\Models\Job;

class OutputValidator
{
    /**
     * Validate that all scenes in a job have non-empty audio and image files on disk.
     *
     * @return list<string>
     */
    public function validateAssets(Job $job): array
    {
        $errors = [];
        $scenes = $job->scenes()->get();

        if ($job->voiceover_path) {
            $vo = $job->storageDir($job->voiceover_path);
            if (! is_file($vo) || filesize($vo) === 0) {
                $errors[] = 'Uploaded voiceover file is missing or empty.';
            }
        }

        if ($scenes->isEmpty()) {
            return ['Job has no scenes to validate assets for.'];
        }

        foreach ($scenes as $scene) {
            if (! $scene->audio_path) {
                if (! $job->voiceover_path) {
                    $errors[] = "Scene {$scene->scene_key} is missing audio_path.";
                }
            } else {
                $fullAudio = $job->storageDir($scene->audio_path);
                if (! is_file($fullAudio) || filesize($fullAudio) === 0) {
                    $errors[] = "Scene {$scene->scene_key} audio file is missing or empty ({$scene->audio_path}).";
                }
            }

            if (! $scene->image_path) {
                $errors[] = "Scene {$scene->scene_key} is missing image_path.";
            } else {
                $fullImage = $job->storageDir($scene->image_path);
                if (! is_file($fullImage) || filesize($fullImage) === 0) {
                    $errors[] = "Scene {$scene->scene_key} image file is missing or empty ({$scene->image_path}).";
                }
            }
        }

        return $errors;
    }

    /**
     * Validate that render outputs exist and are non-empty.
     *
     * @return list<string>
     */
    public function validateRender(Job $job): array
    {
        $errors = [];

        foreach (['out.mp4', 'thumbnail.png', 'metadata.json'] as $file) {
            $path = $job->storageDir($file);
            if (! is_file($path) || filesize($path) === 0) {
                $errors[] = "Render output '{$file}' is missing or empty.";
            }
        }

        foreach ($job->targets()->get() as $target) {
            if (! $target->exported_path) {
                $errors[] = "Target '{$target->platform}' is missing exported_path.";
                continue;
            }
            $path = $job->storageDir($target->exported_path);
            if (! is_file($path) || filesize($path) === 0) {
                $errors[] = "Target '{$target->platform}' export file is missing or empty ({$target->exported_path}).";
            }
        }

        return $errors;
    }
}
