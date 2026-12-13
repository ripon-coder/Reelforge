<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Job;
use App\Models\JobTarget;
use App\Services\ScriptSubmitter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReelforgeMake extends Command
{
    protected $signature = 'reelforge:make {topic : Video topic/title} {--type=short : reel|short|tiktok|long} {--express : Auto-approve script+assets, review only the final video} {--prompt= : Extra instructions for the script}';

    protected $description = 'Create a job and claim it for the agent; prints the script task payload JSON';

    public function handle(ScriptSubmitter $submitter): int
    {
        $type = (string) $this->option('type');
        $preset = config("formats.{$type}");
        if (! $preset) {
            $this->error("Unknown video type '{$type}'.");

            return self::FAILURE;
        }

        $job = DB::transaction(function () use ($type, $preset) {
            $job = Job::create([
                'title' => (string) $this->argument('topic'),
                'custom_prompt' => $this->option('prompt') ?: null,
                'video_type' => $type,
                'format' => $preset['ratio'],
                'stage' => Job::STAGE_SCRIPT,
                'status' => Job::STATUS_QUEUED,
                'revision' => 1,
                'express' => (bool) $this->option('express'),
            ]);
            JobTarget::create(['job_id' => $job->id, 'platform' => $type, 'status' => JobTarget::STATUS_PENDING]);
            Event::create([
                'job_id' => $job->id, 'from_status' => null, 'to_status' => Job::STATUS_QUEUED,
                'actor' => 'agent', 'note' => 'Job created via reelforge:make',
            ]);

            return $job;
        });

        $claimed = $job->claim('agent');
        if (! $claimed) {
            $this->error("Job #{$job->id} created but could not be claimed.");

            return self::FAILURE;
        }

        $this->line(json_encode($submitter->taskPayload($job->fresh()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
