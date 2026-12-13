<?php

namespace Tests\Feature;

use App\Http\Controllers\SettingsController;
use App\Models\Chapter;
use App\Models\Idea;
use App\Models\Job;
use App\Models\Scene;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_and_job_creation_and_review_actions(): void
    {
        $this->get('/')->assertOk()->assertSee('Jobs Inbox');

        $response = $this->post('/jobs', [
            'title' => 'UI Test Video',
            'video_type' => 'short',
            'targets' => ['short', 'reel'],
        ]);

        $job = Job::firstOrFail();
        $response->assertRedirect(route('jobs.show', $job));

        $chapter = Chapter::create([
            'job_id' => $job->id,
            'chapter_key' => 'ch_01',
            'position' => 1,
            'title' => 'Main',
        ]);
        $scene = Scene::create([
            'job_id' => $job->id,
            'chapter_id' => $chapter->id,
            'scene_key' => 'scene_01',
            'position' => 1,
            'narration' => 'Test narration',
            'prompt' => 'Test prompt',
            'hash' => Scene::computeHash('Test narration', 'Test prompt'),
        ]);

        $job->update(['status' => Job::STATUS_AWAITING_REVIEW]);

        $this->get(route('jobs.show', $job))
            ->assertOk()
            ->assertSee('UI Test Video')
            ->assertSee('scene_01');

        $this->post(route('jobs.scenes.comment', [$job, $scene]), [
            'text' => 'Make this punchier',
        ])->assertRedirect(route('jobs.show', $job));

        $this->assertDatabaseHas('comments', [
            'job_id' => $job->id,
            'scene_id' => $scene->id,
            'text' => 'Make this punchier',
            'resolved' => false,
        ]);

        $this->post(route('jobs.send-back', $job), ['note' => 'Revise hook'])
            ->assertRedirect(route('jobs.show', $job));

        $job->refresh();
        $this->assertSame(Job::STATUS_NEEDS_REVISION, $job->status);
    }

    public function test_ideas_backlog_and_promote_to_job(): void
    {
        $this->post('/ideas', [
            'topic' => 'SQLite vs Postgres locally',
            'video_type' => 'short',
            'score' => 90,
        ])->assertRedirect(route('ideas.index'));

        $idea = Idea::firstOrFail();
        $this->post(route('ideas.promote', $idea))->assertRedirect();

        $idea->refresh();
        $this->assertSame('promoted', $idea->status);
        $this->assertNotNull($idea->job_id);
    }

    public function test_inline_scene_editing_updates_hash_and_resets_approval(): void
    {
        $job = Job::create([
            'title' => 'Edit Scene Test',
            'video_type' => 'short',
            'format' => '9:16',
            'stage' => Job::STAGE_SCRIPT,
            'status' => Job::STATUS_AWAITING_REVIEW,
        ]);

        $scene = Scene::create([
            'job_id' => $job->id,
            'scene_key' => 'scene_01',
            'position' => 1,
            'narration' => 'Original narration',
            'prompt' => 'Original prompt',
            'hash' => Scene::computeHash('Original narration', 'Original prompt'),
            'approved' => true,
        ]);

        $this->patch(route('jobs.scenes.update', [$job, $scene]), [
            'narration' => 'Edited narration',
            'prompt' => 'Edited prompt',
        ])->assertRedirect(route('jobs.show', $job));

        $scene->refresh();
        $this->assertSame('Edited narration', $scene->narration);
        $this->assertSame('Edited prompt', $scene->prompt);
        $this->assertSame(Scene::computeHash('Edited narration', 'Edited prompt'), $scene->hash);
        $this->assertFalse($scene->approved);
    }

    public function test_settings_page_saves_runtime_overrides(): void
    {
        $this->get(route('settings.index'))->assertOk()->assertSee('Customize every part');

        $this->post(route('settings.update'), [
            'tts_driver' => 'dummy',
            'tts_voice' => 'en-US-AriaNeural',
            'image_driver' => 'dummy',
            'render_driver' => 'dummy',
            'youtube_driver' => 'stub',
            'lease_seconds' => 600,
        ])->assertRedirect(route('settings.index', ['section' => 'pipeline']));

        $this->assertSame('dummy', config('reelforge.tts.driver'));
        $this->assertSame('en-US-AriaNeural', config('reelforge.tts.voice'));
        $this->assertSame(600, config('reelforge.lease_seconds'));

        @unlink(SettingsController::settingsPath());
    }

    public function test_every_settings_section_renders_and_saves(): void
    {
        $backup = [
            SettingsController::brandPath() => @file_get_contents(SettingsController::brandPath()),
            SettingsController::stylePath() => @file_get_contents(SettingsController::stylePath()),
        ];
        @unlink(SettingsController::settingsPath());

        try {
            foreach (SettingsController::SECTIONS as $section) {
                $this->get(route('settings.index', ['section' => $section]))->assertOk();
            }

            $this->post(route('settings.update'), [
                'section' => 'formats',
                'formats' => collect(config('formats'))->map(fn ($f) => [
                    'label' => $f['label'], 'width' => $f['width'], 'height' => $f['height'],
                    'max_seconds' => $f['max_seconds'], 'scenes_min' => $f['scenes'][0], 'scenes_max' => $f['scenes'][1],
                ])->put('short', [
                    'label' => 'Shorts X', 'width' => 720, 'height' => 1280,
                    'max_seconds' => 45, 'scenes_min' => 3, 'scenes_max' => 8,
                ])->all(),
            ])->assertRedirect();
            $this->assertSame('9:16', config('formats.short.ratio'));
            $this->assertSame(45, config('formats.short.max_seconds'));
            $this->assertSame([3, 8], config('formats.short.scenes'));

            $this->post(route('settings.update'), [
                'section' => 'appearance', 'app_name' => 'MyForge', 'accent' => '#ff0066', 'poll_seconds' => 10,
                'default_video_type' => 'reel', 'backup_keep' => 3,
            ])->assertRedirect();
            $this->get('/')->assertSee('MyForge')->assertSee('#ff0066');

            $this->post(route('settings.update'), [
                'section' => 'integrations', 'api_token' => 'tok-123', 'webhook_url' => 'https://example.test/h',
            ])->assertRedirect();
            $this->assertSame('tok-123', config('reelforge.api.token'));
            // blank secret keeps existing value
            $this->post(route('settings.update'), ['section' => 'integrations', 'api_token' => ''])->assertRedirect();
            $this->assertSame('tok-123', config('reelforge.api.token'));
            $this->get(route('settings.index', ['section' => 'integrations']))->assertDontSee('tok-123');

            $this->post(route('settings.update'), ['section' => 'style', 'style' => "# Custom\n- rule"])->assertRedirect();
            $this->assertStringContainsString('# Custom', file_get_contents(SettingsController::stylePath()));

            $this->post(route('settings.update'), [
                'section' => 'brand', 'name' => 'B', 'color_primary' => '#111111', 'color_accent' => '#222222',
                'color_background' => '#333333', 'color_text' => '#444444', 'font_heading' => 'Inter',
                'font_captions' => 'Lato', 'voice' => 'en-US-AriaNeural', 'rate' => '-10%',
            ])->assertRedirect();
            $this->assertSame('#222222', json_decode(file_get_contents(SettingsController::brandPath()), true)['colors']['accent']);
        } finally {
            foreach ($backup as $path => $content) {
                if ($content !== false) {
                    file_put_contents($path, $content);
                }
            }
            @unlink(SettingsController::settingsPath());
        }
    }
}
