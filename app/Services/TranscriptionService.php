<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class TranscriptionService
{
    /**
     * Transcribe an audio file into timestamped words.
     *
     * @return array{words: list<array{word:string,start:float,end:float}>, duration: ?float, driver: string}
     */
    public function transcribe(string $audioPath, ?string $fallbackScript = null): array
    {
        $driver = (string) config('reelforge.transcribe.driver', 'cloudflare');

        if ($driver === 'cloudflare') {
            if (config('reelforge.image.cloudflare_account_id') && config('reelforge.image.cloudflare_api_token')) {
                return $this->cloudflare($audioPath);
            }
            $driver = 'estimate'; // no credentials: degrade gracefully
        }

        if ($driver === 'whisper') {
            return $this->whisper($audioPath);
        }

        return $this->estimate($audioPath, (string) $fallbackScript);
    }

    private function cloudflare(string $audioPath): array
    {
        $account = config('reelforge.image.cloudflare_account_id');
        $token = config('reelforge.image.cloudflare_api_token');
        $model = config('reelforge.transcribe.cloudflare_model', '@cf/openai/whisper-large-v3-turbo');

        $response = Http::withToken($token)->timeout(300)->post(
            "https://api.cloudflare.com/client/v4/accounts/{$account}/ai/run/{$model}",
            ['audio' => base64_encode((string) file_get_contents($audioPath))]
        );
        $response->throw();

        $words = [];
        foreach ($response->json('result.words') ?? [] as $w) {
            $text = trim((string) ($w['word'] ?? ''));
            if ($text !== '') {
                $words[] = ['word' => $text, 'start' => (float) $w['start'], 'end' => (float) $w['end']];
            }
        }
        if (empty($words)) {
            throw new RuntimeException('Cloudflare Whisper returned no word timestamps.');
        }

        return ['words' => $words, 'duration' => end($words)['end'], 'driver' => 'cloudflare'];
    }

    private function whisper(string $audioPath): array
    {
        $bin = (string) config('reelforge.transcribe.whisper_binary', 'whisper');
        $out = storage_path('framework/whisper_' . uniqid());
        File::ensureDirectoryExists($out);

        $p = new Process([
            $bin, $audioPath, '--model', (string) config('reelforge.transcribe.whisper_model', 'base'),
            '--output_format', 'json', '--word_timestamps', 'True', '--output_dir', $out,
        ]);
        $p->setTimeout(1800);
        $p->run();

        $json = $out . DIRECTORY_SEPARATOR . pathinfo($audioPath, PATHINFO_FILENAME) . '.json';
        if (! $p->isSuccessful() || ! is_file($json)) {
            File::deleteDirectory($out);
            throw new RuntimeException('whisper failed: ' . ($p->getErrorOutput() ?: 'no output'));
        }

        $data = json_decode((string) file_get_contents($json), true);
        File::deleteDirectory($out);

        $words = [];
        foreach ($data['segments'] ?? [] as $seg) {
            foreach ($seg['words'] ?? [] as $w) {
                $text = trim((string) $w['word']);
                if ($text !== '') {
                    $words[] = ['word' => $text, 'start' => (float) $w['start'], 'end' => (float) $w['end']];
                }
            }
        }
        if (empty($words)) {
            throw new RuntimeException('whisper returned no word timestamps.');
        }

        return ['words' => $words, 'duration' => end($words)['end'], 'driver' => 'whisper'];
    }

    /**
     * No speech recognition: spread the script's words evenly across the audio length.
     */
    private function estimate(string $audioPath, string $script): array
    {
        $duration = $this->duration($audioPath);
        if (! $duration) {
            throw new RuntimeException('Cannot read audio length. Install ffmpeg/ffprobe, use a .wav file, or configure a transcription driver (cloudflare/whisper) in Settings.');
        }

        $tokens = preg_split('/\s+/', trim($script), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (empty($tokens)) {
            throw new RuntimeException('No script scenes to time against. Generate/submit the script first, or enable a transcription driver.');
        }

        $step = $duration / count($tokens);
        $words = [];
        foreach ($tokens as $i => $t) {
            $words[] = ['word' => $t, 'start' => round($i * $step, 3), 'end' => round(($i + 1) * $step, 3)];
        }

        return ['words' => $words, 'duration' => $duration, 'driver' => 'estimate'];
    }

    public function duration(string $path): ?float
    {
        $ffprobe = (new ExecutableFinder())->find((string) config('reelforge.render.ffprobe_binary', 'ffprobe'));
        if ($ffprobe) {
            $p = new Process([$ffprobe, '-v', 'error', '-show_entries', 'format=duration', '-of', 'default=nw=1:nk=1', $path]);
            $p->run();
            $v = (float) trim($p->getOutput());
            if ($p->isSuccessful() && $v > 0) {
                return $v;
            }
        }

        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'wav') {
            $h = (string) file_get_contents($path, false, null, 0, 44);
            if (strlen($h) === 44) {
                $byteRate = unpack('V', substr($h, 28, 4))[1] ?? 0;
                $dataSize = unpack('V', substr($h, 40, 4))[1] ?? 0;
                if ($byteRate > 0 && $dataSize > 0) {
                    return $dataSize / $byteRate;
                }
            }
        }

        return null;
    }
}
