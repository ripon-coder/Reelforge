<?php

namespace App\Services;

use App\Models\Job;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

class VideoRendererService
{
    /**
     * Render main video, thumbnail, metadata.json, and per-platform exports.
     */
    public function render(Job $job): void
    {
        $jobDir = $job->storageDir();
        $exportsDir = $job->storageDir('exports');
        File::ensureDirectoryExists($jobDir);
        File::ensureDirectoryExists($exportsDir);

        $preset = $job->formatPreset();
        $scenes = $job->scenes()->with('chapter')->get();

        // Write Remotion input props for reproducibility / external rendering
        $props = [
            'jobId' => $job->id,
            'title' => $job->title,
            'videoType' => $job->video_type,
            'width' => $preset['width'],
            'height' => $preset['height'],
            'voiceoverPath' => $job->voiceover_path,
            'captionsPath' => $job->captions_path,
            'scenes' => $scenes->map(fn ($s) => [
                'id' => $s->scene_key,
                'chapter' => $s->chapter?->title,
                'narration' => $s->narration,
                'audioPath' => $s->audio_path,
                'imagePath' => $s->image_path,
                'durationSeconds' => $s->duration_seconds ?? 3.0,
            ])->values()->all(),
        ];

        file_put_contents(
            $job->storageDir('render_props.json'),
            json_encode($props, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );

        $outMp4 = $job->storageDir('out.mp4');
        $thumbnailPng = $job->storageDir('thumbnail.png');

        $driver = config('reelforge.render.driver', 'remotion');
        $remotionDir = (string) config('reelforge.render.remotion_dir', base_path('remotion'));

        if ($driver === 'remotion' && is_dir($remotionDir . DIRECTORY_SEPARATOR . 'node_modules')) {
            $composition = $job->video_type === 'long' ? 'LongVideo' : 'ShortVideo';
            $concurrency = (int) config('reelforge.render.concurrency', 1);

            $process = new Process([
                'npx',
                'remotion',
                'render',
                'src/index.ts',
                $composition,
                $outMp4,
                '--props=' . $job->storageDir('render_props.json'),
                '--concurrency=' . $concurrency,
            ], $remotionDir);
            $process->setTimeout(600);
            $process->run();

            if (! $process->isSuccessful() || ! is_file($outMp4) || filesize($outMp4) === 0) {
                throw new RuntimeException('Remotion render failed: ' . ($process->getErrorOutput() ?: $process->getOutput()));
            }
        } else {
            // Stub/local fallback when Remotion/FFmpeg isn't installed locally
            file_put_contents($outMp4, "REELFORGE_MP4_STUB:job={$job->id};type={$job->video_type}\n");
        }

        // Generate thumbnail from first scene image or minimal PNG
        $firstImage = $scenes->first()?->image_path;
        if ($firstImage && is_file($job->storageDir($firstImage))) {
            copy($job->storageDir($firstImage), $thumbnailPng);
        } else {
            $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
            file_put_contents($thumbnailPng, $png);
        }

        // Create per-platform exports and metadata.json
        $metadata = $job->metadata ?? [];
        $platformMetadata = [];

        foreach ($job->targets()->get() as $target) {
            $relativeExport = "exports/{$target->platform}.mp4";
            $fullExport = $job->storageDir($relativeExport);
            copy($outMp4, $fullExport);

            $target->update([
                'exported_path' => $relativeExport,
                'caption' => $target->caption ?: ($metadata['caption'] ?? $job->title),
                'hashtags' => $target->hashtags ?: ($metadata['hashtags'] ?? []),
            ]);

            $platformMetadata[$target->platform] = [
                'title' => $metadata['title'] ?? $job->title,
                'caption' => $target->caption,
                'hashtags' => $target->hashtags,
                'file' => $relativeExport,
            ];
        }

        file_put_contents(
            $job->storageDir('metadata.json'),
            json_encode([
                'job_id' => $job->id,
                'title' => $metadata['title'] ?? $job->title,
                'video_type' => $job->video_type,
                'platforms' => $platformMetadata,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }
}
