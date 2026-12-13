<?php

namespace App\Console\Commands;

use App\Models\Job;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ReelforgeCleanup extends Command
{
    protected $signature = 'reelforge:cleanup {--days= : Delete intermediate files for done jobs older than N days}';

    protected $description = 'Delete intermediate scene audio/assets for completed jobs while keeping out.mp4 and DB rows';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('reelforge.cleanup_days', 7));
        $cutoff = now()->subDays($days);

        $jobs = Job::query()
            ->where('status', Job::STATUS_DONE)
            ->where('updated_at', '<', $cutoff)
            ->get();

        $cleaned = 0;
        foreach ($jobs as $job) {
            foreach (['audio', 'assets'] as $dir) {
                $path = $job->storageDir($dir);
                if (is_dir($path)) {
                    File::deleteDirectory($path);
                    $cleaned++;
                }
            }
        }

        $this->info("Cleaned {$cleaned} intermediate directory(s) for jobs older than {$days} days.");

        return self::SUCCESS;
    }
}
