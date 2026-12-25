<?php

use OakStack\Rbac\Permission;
use OakStack\Rbac\Role;

it('creates and assigns from the command line', function () {
    $user = user();

    $this->artisan('permission:create inventory.adjust "Adjust inventory stock"')->assertSuccessful();
    $this->artisan('role:create warehouse_manager --permission=inventory.adjust')->assertSuccessful();
    $this->artisan("role:assign warehouse_manager --user={$user->id}")->assertSuccessful();

    expect($user->can('inventory.adjust'))->toBeTrue()
        ->and(Permission::first()->display_name)->toBe('Adjust inventory stock');
});

it('fails with a message and an exit code', function (string $command, string $message) {
    role('editor', ['documents.edit']);
    user();

    $this->artisan($command)->expectsOutputToContain($message)->assertFailed();
    expect(Role::count())->toBe(1)->and(Permission::count())->toBe(1);
})->with([
    ['permission:create documents.edit', 'exists already'],
    ['permission:create documents', 'not a valid permission name'],
    ['role:create editor', 'exists already'],
    ['role:create Editor', 'not a valid role name'],
    ['role:create helper --permission=no.such', 'Unknown permission: no.such'],
    ['role:assign editor --user=999', 'no user'],
    ['role:assign editor', 'no user'],
    ['role:assign editor --user=1x', 'no user'],
    ['role:assign nobody --user=1', 'Unknown role: nobody'],
]);

it('syncs from the config file', function () {
    config([
        'rbac.permissions' => ['stock.view' => 'See stock', 'stock.adjust' => 'Adjust stock'],
        'rbac.roles' => ['manager' => ['stock.view', 'stock.adjust'], 'viewer' => ['stock.view']],
    ]);
    $this->artisan('permission:sync')->assertSuccessful();
    $user = user(roles: 'viewer');

    config(['rbac.permissions' => ['stock.view' => 'Look at stock', 'stock.adjust' => 'Adjust stock']]);
    $this->artisan('permission:sync')->expectsOutputToContain('Changed permission stock.view')->assertSuccessful();
    $this->artisan('permission:sync')->expectsOutputToContain('Nothing to do')->assertSuccessful();

    expect($user->can('stock.view'))->toBeTrue()->and($user->can('stock.adjust'))->toBeFalse();
});

it('takes away only when it is told to prune', function () {
    role('manager', ['stock.view', 'stock.old', 'stock.adjust']);
    role('made_in_the_app', ['stock.view']);
    config(['rbac.permissions' => ['stock.view' => null, 'stock.adjust' => null], 'rbac.roles' => ['manager' => ['stock.view']]]);
    $manager = user(roles: 'manager');

    $this->artisan('permission:sync')->assertSuccessful();
    expect($manager->can('stock.old'))->toBeTrue();

    $this->artisan('permission:sync --prune')->assertSuccessful();
    expect($manager->grants()->permissions)->toBe(['stock.view'])
        ->and(Permission::orderBy('name')->pluck('name')->all())->toBe(['stock.adjust', 'stock.view'])
        ->and(Role::firstWhere('name', 'made_in_the_app')->permissions()->count())->toBe(1);
});

it('changes nothing if the config has a typing error', function () {
    config(['rbac.permissions' => ['stock.view' => null], 'rbac.roles' => ['viewer' => ['stock.veiw']]]);

    $this->artisan('permission:sync')->expectsOutputToContain('stock.veiw')->assertFailed();
    expect(Permission::count())->toBe(0)->and(Role::count())->toBe(0);
});

it('refuses a plain list where names are expected', function (string $key) {
    role('viewer', ['stock.view']);
    config(['rbac.permissions' => ['stock.view' => null], "rbac.$key" => ['stock.adjust']]);

    $this->artisan('permission:sync')->expectsOutputToContain('"0" is not a valid')->assertFailed();
    expect(Permission::pluck('display_name', 'name')->all())->toBe(['stock.view' => null]);
})->with(['permissions', 'roles']);
