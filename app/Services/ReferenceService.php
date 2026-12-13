<?php

namespace App\Services;

use App\Models\Job;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class ReferenceService
{
    public function __construct(private TranscriptionService $transcriber)
    {
    }

    public function storeVideo(Job $job, UploadedFile $video): void
    {
        $this->removeVideo($job);

        $ext = strtolower($video->getClientOriginalExtension() ?: 'mp4');
        File::ensureDirectoryExists($job->storageDir('reference'));
        $rel = "reference/reference.{$ext}";
        $full = $job->storageDir($rel);
        $video->move(dirname($full), basename($full));

        $job->update(['reference_path' => $rel]);
    }

    public function removeVideo(Job $job): void
    {
        if ($job->reference_path) {
            File::deleteDirectory($job->storageDir('reference'));
            $job->update(['reference_path' => null]);
        }
    }

    /**
     * Transcribe the uploaded reference video's speech so the agent can study its structure.
     */
    public function transcribe(Job $job): string
    {
        if (! $job->reference_path || ! is_file($job->storageDir($job->reference_path))) {
            throw new RuntimeException('Upload a reference video first.');
        }

        $driver = config('reelforge.transcribe.driver');
        $hasCf = config('reelforge.image.cloudflare_account_id') && config('reelforge.image.cloudflare_api_token');
        if ($driver === 'estimate' || ($driver === 'cloudflare' && ! $hasCf)) {
            throw new RuntimeException('Transcribing a reference needs speech recognition: add Cloudflare keys or set the Whisper driver in Settings, or paste the transcript manually.');
        }

        $source = $job->storageDir($job->reference_path);

        $ffmpeg = (new ExecutableFinder())->find((string) config('reelforge.render.ffmpeg_binary', 'ffmpeg'));
        if ($ffmpeg) {
            $audio = $job->storageDir('reference/audio.mp3');
            $p = new Process([$ffmpeg, '-y', '-i', $source, '-vn', '-ac', '1', '-ar', '16000', '-b:a', '48k', $audio]);
            $p->setTimeout(600);
            $p->run();
            if ($p->isSuccessful() && is_file($audio)) {
                $source = $audio;
            }
        }

        $result = $this->transcriber->transcribe($source);
        $text = trim(implode(' ', array_column($result['words'], 'word')));

        if (isset($audio) && $source === $audio) {
            @unlink($audio);
        }

        $job->update(['reference_transcript' => mb_substr($text, 0, 40000)]);

        return $text;
    }
}
