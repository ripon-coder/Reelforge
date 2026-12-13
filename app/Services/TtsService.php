<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

class TtsService
{
    /**
     * Synthesize narration text to an audio file and return duration in seconds.
     */
    public function synthesize(string $text, string $outputPath): float
    {
        File::ensureDirectoryExists(dirname($outputPath));

        $driver = config('reelforge.tts.driver', 'edge');
        $estimatedDuration = max(1.5, round(str_word_count($text) / 2.5, 2));

        if ($driver === 'edge') {
            $binary = (string) config('reelforge.tts.binary', 'edge-tts');
            $voice = (string) config('reelforge.tts.voice', 'en-US-AndrewNeural');

            $process = new Process([
                $binary,
                '--voice', $voice,
                '--text', $text,
                '--write-media', $outputPath,
            ]);
            $process->setTimeout(120);
            $process->run();

            if (! $process->isSuccessful() || ! is_file($outputPath) || filesize($outputPath) === 0) {
                throw new RuntimeException('edge-tts failed: ' . ($process->getErrorOutput() ?: $process->getOutput()));
            }

            return $estimatedDuration;
        }

        // Dummy/local fallback: write a valid minimal silent WAV file.
        $this->writeSilentWav($outputPath, min($estimatedDuration, 5.0));

        return $estimatedDuration;
    }

    private function writeSilentWav(string $path, float $seconds): void
    {
        $sampleRate = 8000;
        $numSamples = max(800, (int) ($sampleRate * $seconds));
        $dataSize = $numSamples * 2; // 16-bit mono
        $header = pack(
            'A4VA4A4VvvVVvvA4V',
            'RIFF',
            36 + $dataSize,
            'WAVE',
            'fmt ',
            16,
            1, // PCM
            1, // Mono
            $sampleRate,
            $sampleRate * 2,
            2,
            16,
            'data',
            $dataSize
        );

        file_put_contents($path, $header . str_repeat("\0", $dataSize));
    }
}
