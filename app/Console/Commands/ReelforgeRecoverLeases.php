<?php

namespace App\Console\Commands;

use App\Models\Job;
use Illuminate\Console\Command;

class ReelforgeRecoverLeases extends Command
{
    protected $signature = 'reelforge:recover-leases';

    protected $description = 'Return running jobs with expired leases back to queued';

    public function handle(): int
    {
        $count = Job::releaseExpiredLeases();

        $this->info("Released {$count} expired lease(s).");

        return self::SUCCESS;
    }
}
