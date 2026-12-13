<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

class ReelforgeRun extends Command
{
    protected $signature = 'reelforge:run {--host=127.0.0.1} {--port=8000} {--no-migrate : Skip running migrations}';

    protected $description = 'Start everything Reelforge needs: web server, queue worker, and scheduler';

    /** @var array<string, Process> */
    private array $processes = [];

    public function handle(): int
    {
        $php = (new PhpExecutableFinder())->find() ?: 'php';
        $artisan = base_path('artisan');

        if (! $this->option('no-migrate')) {
            $this->info('Running migrations...');
            $this->call('migrate', ['--force' => true]);
        }

        $commands = [
            'web' => [$php, $artisan, 'serve', '--host=' . $this->option('host'), '--port=' . $this->option('port')],
            'queue' => [$php, $artisan, 'queue:work', '--tries=1', '--timeout=0'],
            'schedule' => [$php, $artisan, 'schedule:work'],
        ];

        foreach ($commands as $name => $cmd) {
            $process = new Process($cmd, base_path());
            $process->setTimeout(null);
            $process->start();
            $this->processes[$name] = $process;
        }

        $url = 'http://' . $this->option('host') . ':' . $this->option('port');
        $this->newLine();
        $this->info("Reelforge is running at {$url}");
        $this->line('Web server, queue worker and scheduler started. Press Ctrl+C to stop.');
        $this->newLine();

        if (function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            foreach ([SIGINT, SIGTERM] as $sig) {
                pcntl_signal($sig, fn () => $this->stopAll() || exit(0));
            }
        }

        while (true) {
            foreach ($this->processes as $name => $process) {
                $this->flush($name, $process->getIncrementalOutput());
                $this->flush($name, $process->getIncrementalErrorOutput());

                if (! $process->isRunning()) {
                    $this->error("[{$name}] exited with code {$process->getExitCode()}. Stopping all.");
                    $this->stopAll();

                    return self::FAILURE;
                }
            }
            usleep(300000);
        }
    }

    private function flush(string $name, string $output): void
    {
        foreach (preg_split('/\R/', trim($output)) ?: [] as $line) {
            if ($line !== '') {
                $this->line("<fg=cyan>[{$name}]</> {$line}");
            }
        }
    }

    private function stopAll(): bool
    {
        foreach ($this->processes as $process) {
            if ($process->isRunning()) {
                $process->stop(3);
            }
        }

        return true;
    }
}
