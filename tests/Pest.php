<?php

use OakStack\Rbac\GrantCache;
use OakStack\Rbac\Permission;
use OakStack\Rbac\Role;
use OakStack\Rbac\Tests\User;
use OakStack\Rbac\Tests\Warehouse;

pest()->extend(Warehouse::class)->in(__DIR__);

function user(string $name = 'Somchai', array|string $roles = []): User
{
    return User::create(['name' => $name])->assignRole($roles);
}

/** Creates a role and whatever permissions of it are missing. */
function role(string $name, array $permissions = []): Role
{
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission]);
    }

    return Role::create(['name' => $name])->givePermissionTo($permissions);
}

/** The next request of the same server. */
function nextRequest(): void
{
    app()->forgetInstance(GrantCache::class);
}
