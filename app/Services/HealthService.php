<?php

namespace App\Services;

use App\Models\Job;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;

class HealthService
{
    public function stuckJobs()
    {
        return Job::query()
            ->where('status', Job::STATUS_RUNNING)
            ->whereNotNull('lease_expires_at')
            ->where('lease_expires_at', '<', now())
            ->get();
    }

    public function report(): array
    {
        $finder = new ExecutableFinder();
        $tool = fn (string $bin) => $finder->find($bin) !== null;

        $jobsDir = storage_path('app/jobs');
        $bytes = 0;
        if (is_dir($jobsDir)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($jobsDir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $bytes += $f->getSize();
            }
        }

        $backups = glob(storage_path('app/backups/*')) ?: [];
        rsort($backups);

        return [
            'by_status' => Job::query()->select('status', DB::raw('count(*) as c'))->groupBy('status')->pluck('c', 'status')->all(),
            'stuck' => $this->stuckJobs(),
            'failed' => Job::query()->where('status', Job::STATUS_FAILED)->latest('updated_at')->limit(10)->get(),
            'queue_pending' => DB::table('jobs')->count(),
            'queue_failed' => DB::table('failed_jobs')->count(),
            'storage_mb' => round($bytes / 1048576, 1),
            'tools' => [
                'ffmpeg' => $tool(config('reelforge.render.ffmpeg_binary', 'ffmpeg')),
                'edge-tts' => $tool(config('reelforge.tts.binary', 'edge-tts')),
                'node' => $tool('node'),
                'remotion deps' => is_dir(base_path('remotion/node_modules')),
            ],
            'last_backup' => $backups[0] ?? null,
            'backup_count' => count($backups),
        ];
    }

    public function needsAttention(): int
    {
        return $this->stuckJobs()->count() + Job::query()->where('status', Job::STATUS_FAILED)->count();
    }
}
