<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->logsRoot = sys_get_temp_dir().'/clear-logs-test-'.uniqid();
    File::makeDirectory($this->logsRoot.'/logs', recursive: true);
    $this->app->useStoragePath($this->logsRoot);
});

afterEach(function () {
    File::deleteDirectory($this->logsRoot);
});

function putLog(string $name, string $content = 'log line'): void
{
    File::put(storage_path("logs/{$name}"), $content);
}

test('running with no arguments and no --all fails without touching any file', function () {
    putLog('laravel.log');

    $this->artisan('logs:clear')->assertFailed();

    expect(File::get(storage_path('logs/laravel.log')))->toBe('log line');
});

test('--all clears every log file except browser.log', function () {
    putLog('laravel.log');
    putLog('mpesa.log');
    putLog('browser.log');

    $this->artisan('logs:clear', ['--all' => true, '--force' => true])->assertSuccessful();

    expect(File::get(storage_path('logs/laravel.log')))->toBe('')
        ->and(File::get(storage_path('logs/mpesa.log')))->toBe('')
        ->and(File::get(storage_path('logs/browser.log')))->toBe('log line');
});

test('naming a log clears its base file and rotated files but not other logs', function () {
    putLog('laravel.log');
    putLog('laravel-2024-01-01.log');
    putLog('mpesa.log');

    $this->artisan('logs:clear', ['logs' => ['laravel'], '--force' => true])->assertSuccessful();

    expect(File::get(storage_path('logs/laravel.log')))->toBe('')
        ->and(File::get(storage_path('logs/laravel-2024-01-01.log')))->toBe('')
        ->and(File::get(storage_path('logs/mpesa.log')))->toBe('log line');
});

test('--dry-run reports matches without modifying any file', function () {
    putLog('laravel.log');

    $this->artisan('logs:clear', ['--all' => true, '--dry-run' => true])->assertSuccessful();

    expect(File::get(storage_path('logs/laravel.log')))->toBe('log line');
});

test('production confirmation prompt aborts the command when declined', function () {
    putLog('laravel.log');

    app()->detectEnvironment(fn () => 'production');

    $this->artisan('logs:clear', ['--all' => true])
        ->expectsConfirmation('Are you sure you want to run this command?', 'no')
        ->assertFailed();

    expect(File::get(storage_path('logs/laravel.log')))->toBe('log line');
});

test('--force skips the confirmation prompt in production', function () {
    putLog('laravel.log');

    app()->detectEnvironment(fn () => 'production');

    $this->artisan('logs:clear', ['--all' => true, '--force' => true])->assertSuccessful();

    expect(File::get(storage_path('logs/laravel.log')))->toBe('');
});
