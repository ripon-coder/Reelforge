<?php

namespace Tests\Feature;

use App\Models\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ExpressAgentPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_express_agent_pipeline_advances_from_topic_to_rendered_video_in_one_flow(): void
    {
        config([
            'reelforge.tts.driver' => 'dummy',
            'reelforge.image.driver' => 'agent',
            'reelforge.render.driver' => 'dummy',
        ]);

        // 1. Create & claim job in Express mode
        $this->artisan('reelforge:make', [
            'topic' => 'Antigravity Express Short',
            '--type' => 'short',
            '--express' => true,
        ])->assertSuccessful();

        $job = Job::firstOrFail();
        $this->assertTrue($job->express);
        $this->assertSame(Job::STAGE_SCRIPT, $job->stage);
        $this->assertSame(Job::STATUS_RUNNING, $job->status);

        // 2. Submit script (pauses at script awaiting_review until agent images are adopted)
        $scenes = [];
        for ($i = 1; $i <= 5; $i++) {
            $scenes[] = [
                'id' => "scene_0{$i}",
                'narration' => "Punchy narration line number {$i}.",
                'prompt' => "Vertical 9:16 cinematic visual for scene {$i}.",
            ];
        }

        $scriptPath = storage_path('framework/testing_express_script.json');
        file_put_contents($scriptPath, json_encode([
            'video_type' => 'short',
            'chapters' => [['id' => 'ch_01', 'title' => 'Main', 'scenes' => $scenes]],
            'metadata' => ['title' => 'Antigravity Express Short', 'caption' => 'No external APIs', 'hashtags' => ['#antigravity']],
        ]));

        $this->artisan('reelforge:submit', ['job' => $job->id, 'file' => $scriptPath])->assertSuccessful();
        @unlink($scriptPath);

        $job->refresh();
        $this->assertSame(Job::STAGE_SCRIPT, $job->stage);
        $this->assertSame(Job::STATUS_AWAITING_REVIEW, $job->status);

        // 3. List pending agent images and simulate Nano Banana writing PNGs
        Artisan::call('reelforge:images', ['job' => $job->id]);
        $todo = json_decode(Artisan::output(), true);
        $this->assertCount(5, $todo['images']);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        foreach ($todo['images'] as $item) {
            File::ensureDirectoryExists(dirname($item['save_to']));
            file_put_contents($item['save_to'], $png);
        }

        // 4. Adopt images -> Express auto-approves script -> assets -> render -> stops at final video review
        $this->artisan('reelforge:images', ['job' => $job->id, '--adopt' => true])->assertSuccessful();

        $job->refresh();
        $this->assertSame(Job::STAGE_RENDER, $job->stage);
        $this->assertSame(Job::STATUS_AWAITING_REVIEW, $job->status);
        $this->assertFileExists($job->storageDir('out.mp4'));
        $this->assertFileExists($job->storageDir('exports/short.mp4'));

        // Re-running reelforge:images without --all returns 0 pending images
        Artisan::call('reelforge:images', ['job' => $job->id]);
        $after = json_decode(Artisan::output(), true);
        $this->assertCount(0, $after['images']);

        File::deleteDirectory($job->storageDir());
    }
}
