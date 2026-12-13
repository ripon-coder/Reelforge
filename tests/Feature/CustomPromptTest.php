<?php

namespace Tests\Feature;

use App\Jobs\GenerateAssets;
use App\Models\Job;
use App\Models\Scene;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomPromptTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_prompt_is_saved_and_reaches_the_agent(): void
    {
        config(['reelforge.prompts.agent_instructions' => 'Always be concise.']);

        $this->post('/jobs', ['title' => 'CP', 'video_type' => 'short', 'custom_prompt' => 'Funny tone for beginners'])
            ->assertRedirect();
        $job = Job::firstOrFail();
        $this->assertSame('Funny tone for beginners', $job->custom_prompt);

        Artisan::call('reelforge:next', ['--stage' => 'script']);
        $payload = json_decode(Artisan::output(), true);
        $this->assertSame('Funny tone for beginners', $payload['job']['custom_prompt']);
        $this->assertSame('Always be concise.', $payload['agent_instructions']);

        $this->patch(route('jobs.prompt', $job), ['custom_prompt' => 'Serious tone'])->assertRedirect();
        $this->assertSame('Serious tone', $job->refresh()->custom_prompt);
        $this->get(route('jobs.show', $job))->assertSee('Serious tone');
    }

    public function test_global_image_prefix_and_suffix_wrap_scene_prompts(): void
    {
        config([
            'reelforge.tts.driver' => 'dummy',
            'reelforge.image.driver' => 'cloudflare',
            'reelforge.image.cloudflare_account_id' => 'a',
            'reelforge.image.cloudflare_api_token' => 't',
            'reelforge.prompts.image_prefix' => 'cinematic,',
            'reelforge.prompts.image_suffix' => 'no text',
        ]);
        Http::fake(['api.cloudflare.com/*' => Http::response(['result' => ['image' => base64_encode('IMG')]])]);

        $job = Job::create(['title' => 'I', 'video_type' => 'short', 'format' => '9:16', 'stage' => 'assets', 'status' => 'queued']);
        Scene::create([
            'job_id' => $job->id, 'scene_key' => 's1', 'position' => 1, 'narration' => 'Hello there',
            'prompt' => 'a red car', 'hash' => Scene::computeHash('Hello there', 'a red car'),
        ]);

        GenerateAssets::dispatchSync($job->id);

        Http::assertSent(fn ($r) => $r['prompt'] === 'cinematic, a red car no text');
        File::deleteDirectory($job->storageDir());
    }

    public function test_settings_style_tab_saves_prompt_fields(): void
    {
        $style = file_get_contents(base_path('STYLE.md'));
        try {
            $this->post(route('settings.update'), [
                'section' => 'style', 'style' => $style, 'agent_instructions' => 'Be brief',
                'image_prefix' => 'pre', 'image_suffix' => 'suf',
            ])->assertRedirect();
            $this->assertSame('Be brief', config('reelforge.prompts.agent_instructions'));
            $this->assertSame('pre', config('reelforge.prompts.image_prefix'));
        } finally {
            file_put_contents(base_path('STYLE.md'), $style);
            @unlink(\App\Http\Controllers\SettingsController::settingsPath());
        }
    }
}
