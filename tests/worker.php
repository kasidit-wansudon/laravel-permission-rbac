<?php

/*
 * One server of several, started by RaceTest:
 *
 *     php worker.php <start time> <assign|sync|demote> <id of the acting user, for sync a role> <id of the other user>
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use OakStack\Rbac\RbacServiceProvider;
use OakStack\Rbac\Tests\User;
use OakStack\Rbac\Tests\Warehouse;
use Orchestra\Testbench\Foundation\Application;

error_reporting(E_ALL & ~E_DEPRECATED);   // the parent compares what is printed

require __DIR__.'/../vendor/autoload.php';

[, $start, $action, $actor, $target] = $argv;

$app = Application::create(options: ['extra' => ['providers' => [RbacServiceProvider::class]]]);
Warehouse::environment($app);

$target = User::find($target);

time_sleep_until((float) $start);

if ($action === 'assign') {
    $target->assignRole('clerk');
    exit('done');
}

if ($action === 'sync') {
    $target->syncRoles($actor);
    exit('done');
}

// demote: over HTTP, where the rule about the last super admin lives
auth()->setUser(User::find($actor));
$request = Request::create("api/users/{$target->id}/roles/super_admin", 'DELETE', server: ['HTTP_ACCEPT' => 'application/json']);
echo $app->make(Kernel::class)->handle($request)->getStatusCode();
