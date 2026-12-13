<?php

namespace Tests\Feature;

use App\Models\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReferenceVideoTest extends TestCase
{
    use RefreshDatabase;

    private function job(): Job
    {
        return Job::create(['title' => 'R', 'video_type' => 'short', 'format' => '9:16', 'stage' => 'script', 'status' => 'queued']);
    }

    public function test_reference_link_and_notes_reach_the_agent(): void
    {
        $job = $this->job();

        $this->post(route('jobs.reference.save', $job), [
            'reference_url' => 'https://example.com/watch?v=1',
            'reference_transcript' => 'Hook in 2s, then 3 quick tips.',
        ])->assertRedirect();

        Artisan::call('reelforge:next', ['--stage' => 'script']);
        $p = json_decode(Artisan::output(), true);

        $this->assertSame('https://example.com/watch?v=1', $p['reference']['url']);
        $this->assertSame('Hook in 2s, then 3 quick tips.', $p['reference']['transcript']);
        $this->assertStringContainsString('ORIGINAL', $p['reference']['instruction']);
    }

    public function test_no_reference_means_null(): void
    {
        $this->job();
        Artisan::call('reelforge:next', ['--stage' => 'script']);
        $this->assertNull(json_decode(Artisan::output(), true)['reference']);
    }

    public function test_upload_video_then_transcribe_and_remove(): void
    {
        config([
            'reelforge.transcribe.driver' => 'cloudflare',
            'reelforge.image.cloudflare_account_id' => 'a',
            'reelforge.image.cloudflare_api_token' => 't',
        ]);
        Http::fake(['api.cloudflare.com/*' => Http::response(['result' => ['words' => [
            ['word' => 'Stop', 'start' => 0, 'end' => 0.4], ['word' => 'scrolling.', 'start' => 0.4, 'end' => 1.0],
        ]]])]);

        $job = $this->job();
        $video = UploadedFile::fake()->createWithContent('ref.mp4', 'fake-video');
        $this->post(route('jobs.reference.save', $job), ['video' => $video])->assertRedirect();

        $job->refresh();
        $this->assertSame('reference/reference.mp4', $job->reference_path);
        $this->assertFileExists($job->storageDir('reference/reference.mp4'));

        $this->post(route('jobs.reference.transcribe', $job))->assertRedirect();
        $this->assertSame('Stop scrolling.', $job->refresh()->reference_transcript);

        $this->get(route('jobs.show', $job))->assertOk()->assertSee('Reference video');

        $this->delete(route('jobs.reference.remove', $job))->assertRedirect();
        $this->assertNull($job->refresh()->reference_path);
        $this->assertDirectoryDoesNotExist($job->storageDir('reference'));
        File::deleteDirectory($job->storageDir());
    }

    public function test_transcribe_without_recognition_gives_clear_error(): void
    {
        config(['reelforge.transcribe.driver' => 'estimate']);
        $job = $this->job();
        $job->update(['reference_path' => 'reference/reference.mp4']);
        File::ensureDirectoryExists($job->storageDir('reference'));
        file_put_contents($job->storageDir('reference/reference.mp4'), 'x');

        $this->post(route('jobs.reference.transcribe', $job))
            ->assertRedirect()
            ->assertSessionHas('error');
        File::deleteDirectory($job->storageDir());
    }
}
