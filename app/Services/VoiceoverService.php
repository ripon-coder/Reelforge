<?php

namespace App\Services;

use App\Models\Job;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

class VoiceoverService
{
    public function __construct(private TranscriptionService $transcriber)
    {
    }

    /**
     * Attach a manually uploaded voiceover. Produces captions.srt automatically
     * (from an uploaded .srt if given, otherwise by transcribing the audio) and
     * aligns scene timings to the speech.
     *
     * @return array{driver:string, cues:int, duration:float, scenes_timed:int}
     */
    public function attach(Job $job, UploadedFile $audio, ?UploadedFile $srt = null): array
    {
        $this->remove($job, deleteCaptions: false);

        $ext = strtolower($audio->getClientOriginalExtension() ?: 'mp3');
        File::ensureDirectoryExists($job->storageDir('audio'));
        $rel = "audio/voiceover.{$ext}";
        $full = $job->storageDir($rel);
        $audio->move(dirname($full), basename($full));

        $scenes = $job->scenes()->get();
        $script = $scenes->pluck('narration')->implode(' ');

        if ($srt) {
            $words = $this->parseSrt((string) file_get_contents($srt->getRealPath()));
            $audioLen = $this->transcriber->duration($full);
            $duration = max($audioLen ?: 0, empty($words) ? 0 : end($words)['end']);
            $driver = 'uploaded-srt';
        } else {
            $result = $this->transcriber->transcribe($full, $script);
            $words = $result['words'];
            $duration = (float) ($result['duration'] ?? end($words)['end']);
            $driver = $result['driver'];
        }

        if (empty($words)) {
            throw new \RuntimeException('Could not extract any timed words from the audio/SRT.');
        }

        $cues = $this->buildCues($words);
        file_put_contents($job->storageDir('captions.srt'), $this->renderSrt($cues));

        $timed = $this->alignScenes($scenes, $words, $duration);

        $job->update([
            'voiceover_path' => $rel,
            'captions_path' => 'captions.srt',
            'voiceover_seconds' => round($duration, 2),
        ]);

        return ['driver' => $driver, 'cues' => count($cues), 'duration' => round($duration, 2), 'scenes_timed' => $timed];
    }

    public function remove(Job $job, bool $deleteCaptions = true): void
    {
        if ($job->voiceover_path && is_file($job->storageDir($job->voiceover_path))) {
            @unlink($job->storageDir($job->voiceover_path));
        }
        if ($deleteCaptions && $job->captions_path && is_file($job->storageDir($job->captions_path))) {
            @unlink($job->storageDir($job->captions_path));
        }

        $attrs = ['voiceover_path' => null, 'voiceover_seconds' => null];
        if ($deleteCaptions) {
            $attrs['captions_path'] = null;
        }
        if ($job->exists) {
            $job->update($attrs);
        }
    }

    /** @return list<array{word:string,start:float,end:float}> */
    public function parseSrt(string $content): array
    {
        $content = str_replace(["\r\n", "\r"], "\n", trim($content, "\xEF\xBB\xBF \n"));
        $words = [];

        foreach (preg_split('/\n{2,}/', $content) ?: [] as $block) {
            $lines = explode("\n", trim($block));
            $timeIdx = null;
            foreach ($lines as $i => $line) {
                if (str_contains($line, '-->')) {
                    $timeIdx = $i;
                    break;
                }
            }
            if ($timeIdx === null) {
                continue;
            }

            [$a, $b] = array_map('trim', explode('-->', $lines[$timeIdx]));
            $start = $this->toSeconds($a);
            $end = $this->toSeconds(explode(' ', $b)[0]);
            $text = trim(strip_tags(implode(' ', array_slice($lines, $timeIdx + 1))));
            $tokens = preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (empty($tokens) || $end <= $start) {
                continue;
            }

            $step = ($end - $start) / count($tokens);
            foreach ($tokens as $k => $t) {
                $words[] = ['word' => $t, 'start' => $start + $k * $step, 'end' => $start + ($k + 1) * $step];
            }
        }

        return $words;
    }

    private function toSeconds(string $ts): float
    {
        if (! preg_match('/(?:(\d+):)?(\d+):(\d+)[,.](\d+)/', $ts, $m)) {
            return 0.0;
        }

        return ((int) $m[1]) * 3600 + ((int) $m[2]) * 60 + (int) $m[3] + ((float) ('0.' . $m[4]));
    }

    /**
     * Group words into readable caption cues.
     *
     * @return list<array{start:float,end:float,text:string}>
     */
    public function buildCues(array $words, int $maxWords = 7, float $maxGap = 0.8): array
    {
        $cues = [];
        $buf = [];
        $flush = function () use (&$buf, &$cues) {
            if ($buf) {
                $cues[] = [
                    'start' => $buf[0]['start'],
                    'end' => end($buf)['end'],
                    'text' => implode(' ', array_column($buf, 'word')),
                ];
                $buf = [];
            }
        };

        foreach ($words as $w) {
            if ($buf && ($w['start'] - end($buf)['end'] > $maxGap)) {
                $flush();
            }
            $buf[] = $w;
            $endsSentence = (bool) preg_match('/[.!?]["\')]?$/u', $w['word']);
            if (count($buf) >= $maxWords || $endsSentence) {
                $flush();
            }
        }
        $flush();

        return $cues;
    }

    public function renderSrt(array $cues): string
    {
        $out = '';
        foreach ($cues as $i => $c) {
            $out .= ($i + 1) . "\n" . $this->ts($c['start']) . ' --> ' . $this->ts($c['end']) . "\n" . $c['text'] . "\n\n";
        }

        return $out;
    }

    private function ts(float $s): string
    {
        $ms = (int) round($s * 1000);

        return sprintf('%02d:%02d:%02d,%03d', intdiv($ms, 3600000), intdiv($ms % 3600000, 60000), intdiv($ms % 60000, 1000), $ms % 1000);
    }

    /**
     * Give each scene a duration based on where its narration falls in the speech.
     * Scene boundaries are mapped proportionally by word count onto the timed words.
     */
    public function alignScenes($scenes, array $words, float $totalDuration): int
    {
        if ($scenes->isEmpty() || empty($words)) {
            return 0;
        }

        $counts = $scenes->map(fn ($s) => max(1, str_word_count($s->narration)))->all();
        $totalScript = array_sum($counts);
        $n = count($words);

        $starts = [];
        $cum = 0;
        foreach ($counts as $i => $c) {
            $idx = $i === 0 ? 0 : min($n - 1, (int) round($cum / $totalScript * $n));
            $starts[$i] = $i === 0 ? 0.0 : $words[$idx]['start'];
            $cum += $c;
        }

        $values = $scenes->values();
        foreach ($values as $i => $scene) {
            $end = $starts[$i + 1] ?? $totalDuration;
            $scene->update(['duration_seconds' => round(max(0.5, $end - $starts[$i]), 2)]);
        }

        return $values->count();
    }
}
