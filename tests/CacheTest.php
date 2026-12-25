<?php

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use OakStack\Rbac\Permission;
use OakStack\Rbac\Role;
use OakStack\Rbac\Tests\User;
use OakStack\Rbac\Tests\Warehouse;

beforeEach(function () {
    $this->role = role('manager', ['stock.adjust']);
    user('Somebody else');   // so that the user and the role do not share an id
    $this->user = user(roles: 'manager');
});

it('asks the database once and then the cache', function () {
    $check = fn () => User::make()->forceFill(['id' => $this->user->id])->can('stock.adjust');

    expect($this->queries($check))->toBe(2);
    nextRequest();
    expect($this->queries($check))->toBe(0)->and($check())->toBeTrue();
});

it('sees every kind of change at once, also on other servers', function (Closure $change, bool $can) {
    expect($this->user->can('stock.adjust'))->toBe(! $can);

    $this->elsewhere(fn () => $change($this->user, $this->role));
    nextRequest();

    expect($this->user->can('stock.adjust'))->toBe($can);
})->with([
    'role removed' => [fn ($user) => $user->removeRole('manager'), false],
    'permission taken from the role' => [fn ($user, $role) => $role->revokePermissionTo('stock.adjust'), false],
    'permissions synced' => [fn ($user, $role) => $role->syncPermissions([]), false],
    'role deleted' => [fn ($user, $role) => $role->delete(), false],
    'permission deleted' => [fn () => Permission::first()->delete(), false],
    'permission renamed' => [fn () => Permission::first()->update(['name' => 'stock.count']), false],
    'plain detach' => [fn ($user) => $user->roles()->detach(), false],
    'plain sync' => [fn ($user) => $user->roles()->sync([]), false],
    'detach from the other side' => [fn ($user, $role) => $role->users()->detach($user), false],
    'detach from the permission' => [fn ($user, $role) => Permission::first()->roles()->detach($role), false],
]);

it('sees new grants at once', function (Closure $change) {
    $user = user('Late');
    expect($user->can('stock.adjust'))->toBeFalse();

    $this->elsewhere(fn () => $change($user));
    nextRequest();

    expect($user->can('stock.adjust'))->toBeTrue();
})->with([
    'role' => [fn ($user) => $user->assignRole('manager')],
    'direct' => [fn ($user) => $user->givePermissionTo('stock.adjust')],
    'plain attach' => [fn ($user) => $user->roles()->attach(Role::first())],
]);

it('does not put grants of an open transaction into the cache', function () {
    $user = user('Trainee');
    expect($user->can('stock.adjust'))->toBeFalse();

    try {
        DB::transaction(function () use ($user) {
            $user->assignRole('manager');
            expect($user->can('stock.adjust'))->toBeTrue();   // the transaction sees its own change
            throw new RuntimeException;
        });
    } catch (RuntimeException) {
    }

    expect($user->can('stock.adjust'))->toBeFalse();
    nextRequest();
    expect($user->can('stock.adjust'))->toBeFalse();
});

it('tells the other servers after the commit and not before', function () {
    // Before the commit they still read the old rows and would store them as the new answer.
    $stamp = fn () => Cache::get("rbac:stamp:{$this->user->id}");
    $old = $stamp();

    DB::transaction(function () use ($stamp, $old) {
        $this->user->removeRole('manager');
        expect($stamp())->toBe($old);
    });

    expect($stamp())->not->toBe($old);
});

it('goes back to the old answer when a removal is rolled back', function () {
    expect($this->user->can('stock.adjust'))->toBeTrue();
    DB::beginTransaction();
    $this->user->removeRole('manager');
    expect($this->user->can('stock.adjust'))->toBeFalse();
    DB::rollBack();

    expect($this->user->can('stock.adjust'))->toBeTrue();
});

it('ignores what a slow reader writes after a change', function () {
    // The role is taken away in the moment between reading the database and writing the cache.
    $done = false;
    DB::listen(function ($query) use (&$done) {
        if (! $done && str_contains($query->sql, 'user_permissions') && str_starts_with($query->sql, 'select')) {
            $done = true;
            $this->elsewhere(fn () => $this->user->removeRole('manager'));
        }
    });

    $this->user->can('stock.adjust');
    expect($done)->toBeTrue();
    nextRequest();

    expect($this->user->can('stock.adjust'))->toBeFalse();
});

it('does not bring old grants back when the store evicts the stamps', function () {
    Cache::flush();
    nextRequest();
    expect($this->user->can('stock.adjust'))->toBeTrue();
    $this->elsewhere(fn () => $this->user->removeRole('manager'));

    Cache::forget('rbac:stamp');
    Cache::forget("rbac:stamp:{$this->user->id}");
    nextRequest();

    expect($this->user->can('stock.adjust'))->toBeFalse();
});

it('notices rows edited by hand after cache-reset', function () {
    expect($this->user->can('stock.adjust'))->toBeTrue();
    DB::table('user_roles')->delete();
    nextRequest();
    expect($this->user->can('stock.adjust'))->toBeTrue();

    $this->artisan('permission:cache-reset')->assertSuccessful();
    nextRequest();

    expect($this->user->can('stock.adjust'))->toBeFalse();
});

it('drops the cache of one user only when that user changes', function () {
    $other = user('Other', 'manager');
    $other->can('stock.adjust');
    $this->user->removeRole('manager');
    nextRequest();

    expect($this->queries(fn () => $other->can('stock.adjust')))->toBe(0);
});

it('keeps deciding when the cache is down', function () {
    Cache::extend('broken', fn () => new Repository(new class extends ArrayStore
    {
        public function get($key)
        {
            throw new RuntimeException('Connection refused');
        }

        public function forever($key, $value)
        {
            throw new RuntimeException('Connection refused');
        }
    }));
    config(['cache.stores.broken' => ['driver' => 'broken'], 'rbac.cache_store' => 'broken']);

    expect($this->user->can('stock.adjust'))->toBeTrue()
        ->and($this->user->removeRole('manager')->can('stock.adjust'))->toBeFalse();
});

it('starts every queue job without the answers of the one before', function () {
    $this->user->can('stock.adjust');
    $this->elsewhere(fn () => $this->user->removeRole('manager'));

    app()->forgetScopedInstances();   // what the worker does between two jobs

    expect($this->user->can('stock.adjust'))->toBeFalse();
});

it('does not take the answer of a replica that is behind', function () {
    $files = [tempnam(sys_get_temp_dir(), 'rbac'), tempnam(sys_get_temp_dir(), 'rbac')];
    $connect = function (array $settings) {
        config(['database.connections.testing' => [...config('database.connections.testing'), ...$settings]]);
        DB::purge('testing');
    };

    $connect(['database' => $files[0]]);
    Warehouse::migrate();
    role('manager', ['stock.adjust']);
    $driver = role('driver', ['stock.move']);
    $user = user(roles: 'manager|driver');
    copy(...$files);
    $user->removeRole('manager');
    $driver->revokePermissionTo('stock.move');
    $connect(['read' => ['database' => $files[1]], 'write' => ['database' => $files[0]]]);
    nextRequest();

    expect($user->roles()->count())->toBe(2)   // what the replica says
        ->and($user->can('stock.adjust'))->toBeFalse()
        ->and($user->can('stock.move'))->toBeFalse();

    DB::purge('testing');
    array_map(unlink(...), $files);
})->skip(fn () => DB::getDriverName() !== 'sqlite', 'two SQLite files play the two servers');
