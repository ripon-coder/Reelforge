<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class ReelforgeBackup extends Command
{
    protected $signature = 'reelforge:backup {--keep= : Number of backups to keep} {--connection= : Database connection to back up}';

    protected $description = 'Back up the database (SQLite copy or mysqldump) into storage/app/backups';

    public function handle(): int
    {
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $stamp = now()->format('Y-m-d_His');

        $conn = $this->option('connection') ?: config('database.default');
        $cfg = config("database.connections.{$conn}");

        if (($cfg['driver'] ?? null) === 'sqlite') {
            $src = $cfg['database'];
            if (! is_file($src)) {
                $this->error("SQLite database not found: {$src}");

                return self::FAILURE;
            }
            $dest = "{$dir}/db-{$stamp}.sqlite";
            copy($src, $dest);
        } elseif (in_array($cfg['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $dest = "{$dir}/db-{$stamp}.sql";
            $p = new Process([
                'mysqldump', '-h', $cfg['host'], '-P', (string) $cfg['port'], '-u', $cfg['username'],
                '--result-file=' . $dest, $cfg['database'],
            ], null, ['MYSQL_PWD' => (string) ($cfg['password'] ?? '')]);
            $p->setTimeout(300);
            $p->run();
            if (! $p->isSuccessful()) {
                $this->error('mysqldump failed: ' . $p->getErrorOutput());

                return self::FAILURE;
            }
        } else {
            $this->error('Unsupported database driver for backup.');

            return self::FAILURE;
        }

        $keep = (int) ($this->option('keep') ?: config('reelforge.backup.keep', 7));
        $files = glob("{$dir}/db-*") ?: [];
        rsort($files);
        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }

        $this->info('Backup created: ' . basename($dest) . " (keeping {$keep})");

        return self::SUCCESS;
    }
}
