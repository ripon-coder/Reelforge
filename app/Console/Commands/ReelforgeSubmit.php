<?php

namespace App\Console\Commands;

use App\Models\Job;
use App\Services\ScriptSubmitter;
use Illuminate\Console\Command;

class ReelforgeSubmit extends Command
{
    protected $signature = 'reelforge:submit {job : Job ID} {file : Path to script.json} {--actor=agent : Actor identifier}';

    protected $description = 'Validate and submit a script.json payload for a running job';

    public function handle(ScriptSubmitter $submitter): int
    {
        $jobId = (int) $this->argument('job');
        $file = (string) $this->argument('file');

        /** @var Job|null $job */
        $job = Job::query()->find($jobId);
        if (! $job) {
            $this->error("Job #{$jobId} not found.");

            return self::FAILURE;
        }

        if ($job->status !== Job::STATUS_RUNNING) {
            $this->error("Job #{$jobId} must be in 'running' status (currently '{$job->status}').");

            return self::FAILURE;
        }

        if (! is_file($file)) {
            $this->error("Script file not found: {$file}");

            return self::FAILURE;
        }

        $payload = json_decode((string) file_get_contents($file), true);
        if (! is_array($payload)) {
            $this->error("Invalid JSON in {$file}");

            return self::FAILURE;
        }

        $errors = $submitter->submit($job, $payload, (string) $this->option('actor'));
        if (! empty($errors)) {
            foreach ($errors as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $this->info("Job #{$job->id} submitted and moved to awaiting_review.");

        return self::SUCCESS;
    }
}
