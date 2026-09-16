<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\File;

//Usage:
//- php artisan logs:clear --all — clears every *.log file in storage/logs
//- php artisan logs:clear laravel mpesa — clears only logs matching those names (matches laravel.log and rotated files like laravel-2024-01-01.log too, since the daily channel shares the same base path)
//- --dry-run — lists matched files and sizes, makes no changes
//- --force — skips the confirmation prompt (prompt only appears when APP_ENV=production, matching Laravel's own migrate:fresh convention via ConfirmableTrait)
//- Running with no arguments and no --all fails fast with an error rather than silently doing nothing or wiping everything
class ClearLogs extends Command
{
    use ConfirmableTrait;

    protected $signature = 'logs:clear
        {logs?* : Base names of the logs to clear (e.g. laravel mpesa). Omit with --all.}
        {--all : Clear every *.log file in storage/logs (except browser.log)}
        {--dry-run : List matched files and sizes without modifying them}
        {--force : Skip the confirmation prompt in production}';

    protected $description = 'Truncate log files in storage/logs, all at once or by name';

    /**
     * Base names written by dev-only tooling, not application logging.
     *
     * @var array<int, string>
     */
    private const EXCLUDED_FROM_ALL = ['browser'];

    public function handle(): int
    {
        if (! $this->option('all') && empty($this->argument('logs'))) {
            $this->error('Specify --all or at least one log name to clear.');

            return self::FAILURE;
        }

        $files = $this->option('all')
            ? $this->allLogFiles()
            : $this->namedLogFiles($this->argument('logs'));

        if (empty($files)) {
            $this->warn('No matching log files found.');

            return self::SUCCESS;
        }

        $this->line('Matched log files:');

        foreach ($files as $file) {
            $this->line(sprintf('  - %s (%s)', basename($file), $this->humanSize(File::size($file))));
        }

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        foreach ($files as $file) {
            File::put($file, '');
        }

        $this->info(sprintf('Cleared %d log file(s).', count($files)));

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function allLogFiles(): array
    {
        $files = File::glob(storage_path('logs/*.log'));

        return array_values(array_filter($files, function (string $file): bool {
            return ! in_array($this->baseName($file), self::EXCLUDED_FROM_ALL, true);
        }));
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, string>
     */
    private function namedLogFiles(array $names): array
    {
        $files = [];

        foreach ($names as $name) {
            $matches = array_merge(
                File::glob(storage_path("logs/{$name}.log")),
                File::glob(storage_path("logs/{$name}-*.log")),
            );

            if (empty($matches)) {
                $this->warn("No log files matched '{$name}'.");

                continue;
            }

            array_push($files, ...$matches);
        }

        return array_values(array_unique($files));
    }

    private function baseName(string $file): string
    {
        return preg_replace('/(-\d{4}-\d{2}-\d{2})?\.log$/', '', basename($file)) ?? basename($file);
    }

    private function humanSize(int $bytes): string
    {
        return $bytes < 1024
            ? "{$bytes} B"
            : number_format($bytes / 1024, 1).' KB';
    }
}
