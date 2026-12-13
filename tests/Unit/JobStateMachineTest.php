<?php

namespace Tests\Unit;

use App\Models\Job;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobStateMachineTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_transitions_and_audit_events(): void
    {
        $job = Job::create([
            'title' => 'Test Short',
            'video_type' => 'short',
            'format' => '9:16',
            'stage' => Job::STAGE_SCRIPT,
            'status' => Job::STATUS_QUEUED,
        ]);

        $this->assertTrue($job->claim('agent'));
        $this->assertSame(Job::STATUS_RUNNING, $job->status);
        $this->assertSame(1, $job->attempts);

        $job->markAwaitingReview('agent');
        $this->assertSame(Job::STATUS_AWAITING_REVIEW, $job->status);

        $job->sendBack('user', 'Fix scene 1');
        $this->assertSame(Job::STATUS_NEEDS_REVISION, $job->status);
        $this->assertSame(2, $job->revision);

        $this->assertTrue($job->claim('agent'));
        $job->markAwaitingReview('agent');
        $job->approve('user');

        $this->assertSame(Job::STAGE_ASSETS, $job->stage);
        $this->assertSame(Job::STATUS_QUEUED, $job->status);
        $this->assertCount(6, $job->events);
    }

    public function test_invalid_transition_throws_domain_exception(): void
    {
        $job = Job::create([
            'title' => 'Invalid Transition',
            'video_type' => 'short',
            'format' => '9:16',
            'stage' => Job::STAGE_SCRIPT,
            'status' => Job::STATUS_QUEUED,
        ]);

        $this->expectException(DomainException::class);
        $job->approve('user');
    }

    public function test_release_expired_leases_returns_job_to_queued(): void
    {
        $job = Job::create([
            'title' => 'Stuck Job',
            'video_type' => 'short',
            'format' => '9:16',
            'stage' => Job::STAGE_ASSETS,
            'status' => Job::STATUS_RUNNING,
            'locked_by' => 'dead-worker',
            'lease_expires_at' => now()->subMinutes(5),
        ]);

        $released = Job::releaseExpiredLeases();

        $this->assertSame(1, $released);
        $job->refresh();
        $this->assertSame(Job::STATUS_QUEUED, $job->status);
        $this->assertNull($job->locked_by);
        $this->assertNull($job->lease_expires_at);
    }
}
