<?php

namespace App\Console\Commands;

use App\Models\Job;
use App\Services\ScriptSubmitter;
use Illuminate\Console\Command;

class ReelforgeNext extends Command
{
    protected $signature = 'reelforge:next {--stage=script : Pipeline stage to claim} {--actor=agent : Actor identifier}';

    protected $description = 'Claim the next queued or needs_revision job for a stage and print its JSON payload';

    public function handle(ScriptSubmitter $submitter): int
    {
        $job = Job::claimNextForStage((string) $this->option('stage'), (string) $this->option('actor'));

        if (! $job) {
            $this->line(json_encode(['job' => null], JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->line(json_encode($submitter->taskPayload($job), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
