<?php

use Illuminate\Support\Facades\DB;
use OakStack\Rbac\Tests\Warehouse;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/** Real processes that act in the same moment. SQLite needs a file for that, not a database in memory. */
beforeEach(function () {
    if (DB::getDriverName() === 'sqlite') {
        putenv('SQLITE_FILE='.($this->file = tempnam(sys_get_temp_dir(), 'rbac')));
        $this->refreshApplication();
        Warehouse::migrate();
    }
});

afterEach(function () {
    putenv('SQLITE_FILE');
    isset($this->file) && unlink($this->file);
});

/** Without immediate transactions SQLite answers "database is locked" when two of them read and then write. */
function sqliteCannotWait(): bool
{
    return DB::getDriverName() === 'sqlite' && (PHP_VERSION_ID < 80400 || version_compare(app()->version(), '12.0', '<'));
}

function race(array ...$calls): array
{
    $start = microtime(true) + 1.5;
    $processes = array_map(fn ($call) => new Process(
        [(new PhpExecutableFinder)->find(), __DIR__.'/worker.php', $start, ...$call],
        env: ['SQLITE_FILE' => getenv('SQLITE_FILE')],
    ), $calls);

    array_walk($processes, fn ($process) => $process->start());
    array_walk($processes, fn ($process) => $process->wait());

    return array_map(fn ($process) => trim($process->getOutput().$process->getErrorOutput()), $processes);
}

it('assigns a role once if several servers do it together', function () {
    role('clerk');
    $user = user();

    $output = race(...array_fill(0, 6, ['assign', $user->id, $user->id]));

    expect($output)->each->toBe('done')
        ->and($user->roles()->count())->toBe(1);
});

it('lets the last one win if two servers sync different roles', function () {
    role('clerk');
    role('driver');
    $user = user();

    $output = race(['sync', 'clerk', $user->id], ['sync', 'driver', $user->id]);

    expect($output)->each->toBe('done')
        ->and($user->roles()->count())->toBe(1);
})->skip(sqliteCannotWait(...), 'Immediate transactions on SQLite need Laravel 12 and PHP 8.4.')->repeat(3);

it('keeps one super admin if two remove each other', function () {
    role('super_admin');
    $a = user('A', 'super_admin');
    $b = user('B', 'super_admin');

    $status = race(['demote', $a->id, $b->id], ['demote', $b->id, $a->id]);

    expect(DB::table('user_roles')->count())->toBe(1)
        ->and(array_count_values($status)[200] ?? 0)->toBe(1);
})->skip(sqliteCannotWait(...), 'Immediate transactions on SQLite need Laravel 12 and PHP 8.4.')->repeat(3);
