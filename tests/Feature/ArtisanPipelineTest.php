<?php

namespace Tests\Feature;

use App\Models\Job;
use App\Models\JobTarget;
use App\Models\Scene;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ArtisanPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_next_and_submit_preserve_unchanged_scene_hashes_on_revision(): void
    {
        $job = Job::create([
            'title' => 'Hash Test',
            'video_type' => 'short',
            'format' => '9:16',
            'stage' => Job::STAGE_SCRIPT,
            'status' => Job::STATUS_QUEUED,
        ]);
        JobTarget::create(['job_id' => $job->id, 'platform' => 'short']);

        Artisan::call('reelforge:next', ['--stage' => 'script']);
        $nextOutput = json_decode(Artisan::output(), true);
        $this->assertSame($job->id, $nextOutput['job']['id']);

        $scenes = [];
        for ($i = 1; $i <= 5; $i++) {
            $scenes[] = [
                'id' => "scene_0{$i}",
                'narration' => "Narration {$i}",
                'prompt' => "Prompt {$i}",
            ];
        }

        $scriptPath = storage_path('framework/testing_script.json');
        file_put_contents($scriptPath, json_encode([
            'video_type' => 'short',
            'chapters' => [['id' => 'ch_01', 'title' => 'Main', 'scenes' => $scenes]],
            'metadata' => ['title' => 'Hash Test Updated', 'caption' => 'Watch this', 'hashtags' => ['#test']],
        ]));

        $exit = Artisan::call('reelforge:submit', ['job' => $job->id, 'file' => $scriptPath]);
        $this->assertSame(0, $exit);

        $job->refresh();
        $this->assertSame(Job::STATUS_AWAITING_REVIEW, $job->status);
        $this->assertCount(5, $job->scenes);

        // Simulate scene_01 having generated assets & approval
        $scene1 = Scene::where('job_id', $job->id)->where('scene_key', 'scene_01')->firstOrFail();
        $scene1->update([
            'approved' => true,
            'audio_path' => 'audio/scene_01.wav',
            'image_path' => 'assets/scene_01.svg',
        ]);

        // Send back and revise ONLY scene_02
        $job->sendBack('user', 'Change scene_02');
        Artisan::call('reelforge:next', ['--stage' => 'script']);

        $scenes[1]['narration'] = 'Updated Narration 2';
        file_put_contents($scriptPath, json_encode([
            'video_type' => 'short',
            'chapters' => [['id' => 'ch_01', 'title' => 'Main', 'scenes' => $scenes]],
        ]));

        $exit2 = Artisan::call('reelforge:submit', ['job' => $job->id, 'file' => $scriptPath]);
        $this->assertSame(0, $exit2);

        $scene1->refresh();
        $scene2 = Scene::where('job_id', $job->id)->where('scene_key', 'scene_02')->firstOrFail();

        // scene_01 was unchanged so its approval and asset paths are preserved!
        $this->assertTrue($scene1->approved);
        $this->assertSame('audio/scene_01.wav', $scene1->audio_path);
        // scene_02 changed so its approval is reset
        $this->assertFalse($scene2->approved);

        @unlink($scriptPath);
    }

    public function test_submit_with_lint_errors_sends_job_back_with_comments(): void
    {
        $job = Job::create([
            'title' => 'Bad Script',
            'video_type' => 'short',
            'format' => '9:16',
            'stage' => Job::STAGE_SCRIPT,
            'status' => Job::STATUS_RUNNING,
        ]);

        $scriptPath = storage_path('framework/bad_script.json');
        file_put_contents($scriptPath, json_encode([
            'video_type' => 'short',
            'chapters' => [['id' => 'ch_01', 'title' => 'Only One', 'scenes' => [
                ['id' => 'scene_01', 'narration' => 'Too short', 'prompt' => 'Prompt'],
            ]]],
        ]));

        $exit = Artisan::call('reelforge:submit', ['job' => $job->id, 'file' => $scriptPath]);
        $this->assertSame(1, $exit);

        $job->refresh();
        $this->assertSame(Job::STATUS_NEEDS_REVISION, $job->status);
        $this->assertGreaterThan(0, $job->comments()->count());

        @unlink($scriptPath);
    }
}
