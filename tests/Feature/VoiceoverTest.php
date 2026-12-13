<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Job;
use App\Models\Scene;
use App\Services\VoiceoverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VoiceoverTest extends TestCase
{
    use RefreshDatabase;

    private function wav(float $seconds): string
    {
        $rate = 8000;
        $data = (int) ($rate * $seconds) * 2;
        $hdr = pack('A4VA4A4VvvVVvvA4V', 'RIFF', 36 + $data, 'WAVE', 'fmt ', 16, 1, 1, $rate, $rate * 2, 2, 16, 'data', $data);

        return $hdr . str_repeat("\0", $data);
    }

    private function job(): Job
    {
        $job = Job::create([
            'title' => 'VO', 'video_type' => 'short', 'format' => '9:16',
            'stage' => Job::STAGE_ASSETS, 'status' => Job::STATUS_AWAITING_REVIEW,
        ]);
        $ch = Chapter::create(['job_id' => $job->id, 'position' => 1, 'title' => 'Main']);
        foreach ([['a', 'one two three four'], ['b', 'five six seven eight']] as $i => [$k, $text]) {
            Scene::create([
                'job_id' => $job->id, 'chapter_id' => $ch->id, 'scene_key' => $k, 'position' => $i + 1,
                'narration' => $text, 'prompt' => 'p', 'hash' => Scene::computeHash($text, 'p'),
            ]);
        }

        return $job;
    }

    public function test_upload_audio_generates_srt_and_times_scenes_via_cloudflare_whisper(): void
    {
        config([
            'reelforge.transcribe.driver' => 'cloudflare',
            'reelforge.image.cloudflare_account_id' => 'acc',
            'reelforge.image.cloudflare_api_token' => 'tok',
        ]);
        $words = [];
        foreach (['one', 'two', 'three', 'four.', 'five', 'six', 'seven', 'eight.'] as $i => $w) {
            $words[] = ['word' => $w, 'start' => $i * 1.0, 'end' => $i * 1.0 + 0.9];
        }
        Http::fake(['api.cloudflare.com/*' => Http::response(['result' => ['words' => $words]])]);

        $job = $this->job();
        $file = UploadedFile::fake()->createWithContent('voice.mp3', 'fake-audio-bytes');

        $this->post(route('jobs.voiceover.upload', $job), ['audio' => $file])->assertRedirect(route('jobs.show', $job));

        $job->refresh();
        $this->assertSame('audio/voiceover.mp3', $job->voiceover_path);
        $srt = file_get_contents($job->storageDir('captions.srt'));
        $this->assertStringContainsString("1\n00:00:00,000 --> 00:00:03,900\none two three four.", $srt);
        $this->assertStringContainsString('five six seven eight.', $srt);

        $a = Scene::where('scene_key', 'a')->first();
        $b = Scene::where('scene_key', 'b')->first();
        $this->assertEqualsWithDelta(4.0, $a->duration_seconds, 0.01); // 0 -> start of "five"
        $this->assertEqualsWithDelta(3.9, $b->duration_seconds, 0.01); // 4.0 -> end 7.9

        $this->get(route('jobs.captions', $job))->assertOk()->assertDownload("job-{$job->id}.srt");
        File::deleteDirectory($job->storageDir());
    }

    public function test_estimate_driver_uses_wav_length_and_uploaded_srt_is_respected(): void
    {
        config(['reelforge.transcribe.driver' => 'estimate']);
        $job = $this->job();

        $wav = UploadedFile::fake()->createWithContent('v.wav', $this->wav(8.0));
        $this->post(route('jobs.voiceover.upload', $job), ['audio' => $wav])->assertRedirect();
        $job->refresh();
        $this->assertEqualsWithDelta(8.0, $job->voiceover_seconds, 0.05);
        $this->assertEqualsWithDelta(4.0, Scene::where('scene_key', 'a')->first()->duration_seconds, 0.05);

        $srtText = "1\n00:00:00,000 --> 00:00:01,000\none two three four\n\n2\n00:00:01,000 --> 00:00:06,000\nfive six seven eight\n";
        $srt = UploadedFile::fake()->createWithContent('own.srt', $srtText);
        $audio = UploadedFile::fake()->createWithContent('v2.wav', $this->wav(6.0));
        $this->post(route('jobs.voiceover.upload', $job), ['audio' => $audio, 'srt' => $srt])->assertRedirect();

        $this->assertEqualsWithDelta(1.0, Scene::where('scene_key', 'a')->first()->duration_seconds, 0.05);
        $this->assertEqualsWithDelta(5.0, Scene::where('scene_key', 'b')->first()->duration_seconds, 0.05);

        $this->delete(route('jobs.voiceover.remove', $job))->assertRedirect();
        $this->assertNull($job->refresh()->voiceover_path);
        File::deleteDirectory($job->storageDir());
    }

    public function test_srt_parser_and_cue_builder(): void
    {
        $svc = app(VoiceoverService::class);
        $words = $svc->parseSrt("1\n00:00:01,000 --> 00:00:03,000\nHello brave new world.\n");
        $this->assertCount(4, $words);
        $this->assertEqualsWithDelta(1.0, $words[0]['start'], 0.001);
        $this->assertEqualsWithDelta(3.0, $words[3]['end'], 0.001);
        $this->assertCount(1, $svc->buildCues($words));
    }

    public function test_generate_assets_skips_tts_when_voiceover_present(): void
    {
        config(['reelforge.tts.driver' => 'dummy', 'reelforge.image.driver' => 'dummy']);
        $job = $this->job();
        $job->update(['stage' => 'assets', 'status' => 'queued', 'voiceover_path' => 'audio/voiceover.wav']);
        File::ensureDirectoryExists($job->storageDir('audio'));
        file_put_contents($job->storageDir('audio/voiceover.wav'), $this->wav(2));

        \App\Jobs\GenerateAssets::dispatchSync($job->id);

        $job->refresh();
        $this->assertSame('awaiting_review', $job->status, (string) $job->error);
        $this->assertNull(Scene::where('scene_key', 'a')->first()->audio_path);
        $this->assertFileDoesNotExist($job->storageDir('audio/a.wav'));
        File::deleteDirectory($job->storageDir());
    }
}
