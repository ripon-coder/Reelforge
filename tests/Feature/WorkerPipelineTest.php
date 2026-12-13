<?php

namespace Tests\Feature;

use App\Jobs\GenerateAssets;
use App\Jobs\RenderVideo;
use App\Jobs\UploadVideo;
use App\Models\Job;
use App\Models\JobTarget;
use App\Models\Scene;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class WorkerPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_worker_pipeline_assets_render_upload(): void
    {
        config([
            'reelforge.tts.driver' => 'dummy',
            'reelforge.image.driver' => 'dummy',
            'reelforge.render.driver' => 'dummy',
            'reelforge.youtube.driver' => 'stub',
        ]);

        $job = Job::create([
            'title' => 'Worker Pipeline Test',
            'video_type' => 'short',
            'format' => '9:16',
            'stage' => Job::STAGE_ASSETS,
            'status' => Job::STATUS_QUEUED,
            'metadata' => ['title' => 'Worker Pipeline Test', 'caption' => 'Test caption', 'hashtags' => ['#reelforge']],
        ]);

        JobTarget::create(['job_id' => $job->id, 'platform' => 'short']);
        JobTarget::create(['job_id' => $job->id, 'platform' => 'reel']);

        $scene = Scene::create([
            'job_id' => $job->id,
            'scene_key' => 'scene_01',
            'position' => 1,
            'narration' => 'Hello Reelforge world.',
            'prompt' => 'Futuristic studio desk.',
            'hash' => Scene::computeHash('Hello Reelforge world.', 'Futuristic studio desk.'),
        ]);

        // 1. Assets
        GenerateAssets::dispatchSync($job->id);
        $job->refresh();
        $scene->refresh();

        $this->assertSame(Job::STATUS_AWAITING_REVIEW, $job->status);
        $this->assertNotNull($scene->audio_path);
        $this->assertNotNull($scene->image_path);
        $this->assertFileExists($job->storageDir($scene->audio_path));
        $this->assertFileExists($job->storageDir($scene->image_path));

        // 2. Approve -> Render
        $job->approve('user');
        $this->assertSame(Job::STAGE_RENDER, $job->stage);

        RenderVideo::dispatchSync($job->id);
        $job->refresh();
        $this->assertSame(Job::STATUS_AWAITING_REVIEW, $job->status);
        $this->assertFileExists($job->storageDir('out.mp4'));
        $this->assertFileExists($job->storageDir('thumbnail.png'));
        $this->assertFileExists($job->storageDir('exports/short.mp4'));
        $this->assertFileExists($job->storageDir('exports/reel.mp4'));

        // 3. Approve -> Upload
        $job->approve('user');
        $this->assertSame(Job::STAGE_UPLOAD, $job->stage);

        UploadVideo::dispatchSync($job->id);
        $job->refresh();
        $this->assertSame(Job::STATUS_DONE, $job->status);

        $shortTarget = $job->targets()->where('platform', 'short')->firstOrFail();
        $reelTarget = $job->targets()->where('platform', 'reel')->firstOrFail();

        $this->assertSame(JobTarget::STATUS_UPLOADED, $shortTarget->status);
        $this->assertNotNull($shortTarget->external_id);
        $this->assertSame(JobTarget::STATUS_EXPORTED, $reelTarget->status);

        File::deleteDirectory($job->storageDir());
    }
}
