<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Job;
use App\Models\JobTarget;
use App\Models\Scene;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class JobToolsTest extends TestCase
{
    use RefreshDatabase;

    private function jobWithScenes(string $status = Job::STATUS_AWAITING_REVIEW): Job
    {
        $job = Job::create([
            'title' => 'Tools Job', 'video_type' => 'short', 'format' => '9:16',
            'stage' => Job::STAGE_SCRIPT, 'status' => $status,
        ]);
        JobTarget::create(['job_id' => $job->id, 'platform' => 'short']);
        $ch = Chapter::create(['job_id' => $job->id, 'chapter_key' => 'ch_01', 'position' => 1, 'title' => 'Main']);
        foreach ([1, 2] as $i) {
            Scene::create([
                'job_id' => $job->id, 'chapter_id' => $ch->id, 'scene_key' => "scene_0{$i}", 'position' => $i,
                'narration' => "Line {$i}", 'prompt' => "Prompt {$i}",
                'hash' => Scene::computeHash("Line {$i}", "Prompt {$i}"), 'duration_seconds' => 2.5,
            ]);
        }

        return $job;
    }

    public function test_srt_export(): void
    {
        $job = $this->jobWithScenes();
        $res = $this->get(route('jobs.captions', $job))->assertOk();
        $body = $res->getContent();
        $this->assertStringContainsString("1\n00:00:00,000 --> 00:00:02,500\nLine 1", $body);
        $this->assertStringContainsString("2\n00:00:02,500 --> 00:00:05,000\nLine 2", $body);
    }

    public function test_duplicate_copies_script_without_media(): void
    {
        $job = $this->jobWithScenes();
        $this->post(route('jobs.duplicate', $job))->assertRedirect();

        $copy = Job::where('id', '!=', $job->id)->firstOrFail();
        $this->assertSame('Tools Job (copy)', $copy->title);
        $this->assertSame(Job::STATUS_AWAITING_REVIEW, $copy->status);
        $this->assertCount(2, $copy->scenes);
        $this->assertCount(1, $copy->targets);
        $this->assertNull($copy->scenes->first()->audio_path);
    }

    public function test_delete_removes_job_and_files_but_not_running_jobs(): void
    {
        $job = $this->jobWithScenes();
        File::ensureDirectoryExists($job->storageDir('audio'));
        file_put_contents($job->storageDir('audio/a.wav'), 'x');

        $this->delete(route('jobs.destroy', $job))->assertRedirect(route('jobs.index'));
        $this->assertDatabaseMissing('reelforge_jobs', ['id' => $job->id]);
        $this->assertDirectoryDoesNotExist($job->storageDir());

        $running = $this->jobWithScenes(Job::STATUS_RUNNING);
        $this->delete(route('jobs.destroy', $running))->assertRedirect(route('jobs.show', $running));
        $this->assertDatabaseHas('reelforge_jobs', ['id' => $running->id]);
    }

    public function test_inbox_filters(): void
    {
        $this->jobWithScenes();
        Job::create(['title' => 'Other Thing', 'video_type' => 'long', 'format' => '16:9', 'stage' => 'script', 'status' => 'queued']);

        $this->get('/?q=Tools')->assertSee('Tools Job')->assertDontSee('Other Thing');
        $this->get('/?status=queued')->assertSee('Other Thing')->assertDontSee('Tools Job');
        $this->get('/?type=long')->assertSee('Other Thing')->assertDontSee('Tools Job');
    }

    public function test_health_page_and_attention_banner(): void
    {
        Job::create([
            'title' => 'Stuck One', 'video_type' => 'short', 'format' => '9:16', 'stage' => 'assets',
            'status' => 'running', 'lease_expires_at' => now()->subMinutes(10),
        ]);

        $this->get('/')->assertSee('failed or stuck');
        $this->get(route('health.index'))->assertOk()->assertSee('Stuck One')->assertSee('System Health');

        $this->post(route('health.recover'))->assertRedirect(route('health.index'));
        $this->assertSame('queued', Job::firstOrFail()->status);
    }

    public function test_backup_command_copies_sqlite_and_prunes(): void
    {
        $db = storage_path('framework/backup_test.sqlite');
        file_put_contents($db, 'sqlite');
        config(['database.connections.bk' => ['driver' => 'sqlite', 'database' => $db]]);

        $dir = storage_path('app/backups');
        File::deleteDirectory($dir);
        File::ensureDirectoryExists($dir);
        foreach (['2020-01-01_000001', '2020-01-01_000002', '2020-01-01_000003'] as $s) {
            file_put_contents("{$dir}/db-{$s}.sqlite", 'old');
        }

        $this->artisan('reelforge:backup', ['--keep' => 2, '--connection' => 'bk'])->assertSuccessful();
        $files = glob("{$dir}/db-*");
        $this->assertCount(2, $files);

        File::deleteDirectory($dir);
        @unlink($db);
    }
}
