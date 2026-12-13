<?php

namespace Tests\Feature;

use App\Jobs\SendWebhook;
use App\Models\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    private function auth(): array
    {
        config(['reelforge.api.token' => 'secret-token']);

        return ['Authorization' => 'Bearer secret-token'];
    }

    private function scenes(int $n = 5): array
    {
        $out = [];
        for ($i = 1; $i <= $n; $i++) {
            $out[] = ['id' => "scene_0{$i}", 'narration' => "Narration {$i}", 'prompt' => "Prompt {$i}"];
        }

        return $out;
    }

    public function test_requires_valid_token(): void
    {
        config(['reelforge.api.token' => 'secret-token']);

        $this->getJson('/api/v1/jobs')->assertStatus(401);
        $this->getJson('/api/v1/jobs', ['Authorization' => 'Bearer wrong'])->assertStatus(401);

        config(['reelforge.api.token' => null]);
        $this->getJson('/api/v1/jobs')->assertStatus(503);
    }

    public function test_full_agent_flow_over_api(): void
    {
        $h = $this->auth();

        $id = $this->postJson('/api/v1/jobs', ['title' => 'API Video', 'video_type' => 'short'], $h)
            ->assertCreated()
            ->json('data.id');

        $this->postJson('/api/v1/agent/next?stage=script', [], $h)
            ->assertOk()
            ->assertJsonPath('job.id', $id)
            ->assertJsonPath('job.status', 'running');

        $this->postJson("/api/v1/agent/submit/{$id}", [
            'video_type' => 'short',
            'chapters' => [['id' => 'ch_01', 'title' => 'Main', 'scenes' => $this->scenes()]],
            'metadata' => ['title' => 'API Video', 'caption' => 'c', 'hashtags' => ['#a']],
        ], $h)->assertOk()->assertJsonPath('data.status', 'awaiting_review');

        $this->getJson("/api/v1/jobs/{$id}", $h)
            ->assertOk()
            ->assertJsonCount(5, 'data.scenes');

        $this->postJson("/api/v1/jobs/{$id}/send-back", ['note' => 'punchier'], $h)
            ->assertOk()->assertJsonPath('data.status', 'needs_revision');

        // Approving a job that isn't awaiting review is rejected.
        $this->postJson("/api/v1/jobs/{$id}/approve", [], $h)->assertStatus(409);

        $this->getJson('/api/v1/jobs?status=needs_revision', $h)->assertJsonCount(1, 'data');
    }

    public function test_lint_failure_returns_422(): void
    {
        $h = $this->auth();
        $id = $this->postJson('/api/v1/jobs', ['title' => 'Bad', 'video_type' => 'short'], $h)->json('data.id');
        $this->postJson('/api/v1/agent/next', [], $h);

        $this->postJson("/api/v1/agent/submit/{$id}", [
            'chapters' => [['id' => 'c', 'title' => 'T', 'scenes' => $this->scenes(1)]],
        ], $h)->assertStatus(422)->assertJsonStructure(['errors']);
    }

    public function test_webhook_is_dispatched_and_signed(): void
    {
        config(['reelforge.webhook.url' => 'https://example.test/hook', 'reelforge.webhook.secret' => 's3']);
        Queue::fake();

        $job = Job::create([
            'title' => 'W', 'video_type' => 'short', 'format' => '9:16',
            'stage' => 'script', 'status' => 'running',
        ]);
        $job->markAwaitingReview('agent');

        Queue::assertPushed(SendWebhook::class, fn ($j) => $j->jobId === $job->id && $j->status === 'awaiting_review');

        Http::fake();
        (new SendWebhook($job->id, 'awaiting_review'))->handle();
        Http::assertSent(fn ($r) => $r->hasHeader('X-Reelforge-Signature')
            && $r->url() === 'https://example.test/hook'
            && $r['event'] === 'job.awaiting_review');
    }
}
