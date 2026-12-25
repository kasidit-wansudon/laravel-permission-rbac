<?php

use Illuminate\Support\Facades\DB;
use OakStack\Rbac\Permission;
use OakStack\Rbac\Role;
use OakStack\Rbac\Tests\User;
use OakStack\Rbac\UnknownName;

enum Job: string
{
    case Editor = 'editor';
}

it('gives permissions through roles and directly', function () {
    role('warehouse_manager', ['inventory.adjust']);
    role('viewer', ['reports.view']);
    Permission::create(['name' => 'reports.export']);

    $user = user(roles: ['warehouse_manager', 'viewer'])->givePermissionTo('reports.export');

    expect($user->can('inventory.adjust'))->toBeTrue()
        ->and($user->can('reports.view'))->toBeTrue()
        ->and($user->can('reports.export'))->toBeTrue()
        ->and($user->can('inventory.delete'))->toBeFalse()
        ->and(user('Other')->can('inventory.adjust'))->toBeFalse();
});

it('keeps what a second source still gives', function () {
    role('a', ['stock.view']);
    role('b', ['stock.view']);
    $user = user(roles: ['a', 'b'])->givePermissionTo('stock.view');

    expect($user->removeRole('a')->can('stock.view'))->toBeTrue()
        ->and($user->revokePermissionTo('stock.view')->can('stock.view'))->toBeTrue()
        ->and($user->removeRole('b')->can('stock.view'))->toBeFalse();
});

it('answers questions about roles', function () {
    role('editor');
    role('viewer');
    role('admin');
    $user = user(roles: 'editor|viewer');

    expect($user->hasRole('editor'))->toBeTrue()
        ->and($user->hasRole(Job::Editor))->toBeTrue()
        ->and($user->hasRole('admin'))->toBeFalse()
        ->and($user->hasAnyRole(['admin', 'viewer']))->toBeTrue()
        ->and($user->hasAnyRole('admin|viewer'))->toBeTrue()
        ->and($user->hasAnyRole([]))->toBeFalse()
        ->and($user->hasAllRoles('editor', 'viewer'))->toBeTrue()
        ->and($user->hasAllRoles('editor', 'admin'))->toBeFalse()
        ->and($user->hasAllRoles([]))->toBeFalse()
        ->and($user->syncRoles('admin')->roles->pluck('name')->all())->toBe(['admin']);
});

it('takes the same role twice without an error and without a second row', function () {
    role('editor');
    $user = user(roles: 'editor')->assignRole('editor', Role::first());

    expect($user->roles()->count())->toBe(1);
});

it('refuses names it does not know and changes nothing', function () {
    role('editor');
    $user = user();

    expect(fn () => $user->assignRole('editor', 'edtior'))->toThrow(UnknownName::class, 'edtior')
        ->and($user->roles()->count())->toBe(0)
        ->and(fn () => $user->assignRole('Editor'))->toThrow(UnknownName::class)
        ->and(fn () => $user->removeRole('nobody'))->toThrow(UnknownName::class)
        ->and(fn () => $user->givePermissionTo('nothing.here'))->toThrow(UnknownName::class);
});

it('refuses names that could be read in two ways', function (string $class, string $name) {
    expect(fn () => $class::create(['name' => $name]))->toThrow(InvalidArgumentException::class);
})->with([
    [Role::class, 'Admin'], [Role::class, 'a|b'], [Role::class, 'a,b'], [Role::class, 'a.b'], [Role::class, "admin\n"], [Role::class, ''],
    [Permission::class, 'update'], [Permission::class, 'documents.'], [Permission::class, 'Documents.update'],
    [Permission::class, "documents.update\n"], [Permission::class, 'documents.a|b'],
]);

it('refuses to give something to a user or role that is not saved', function () {
    role('editor', ['documents.edit']);

    expect(fn () => (new User)->assignRole('editor'))->toThrow(LogicException::class)
        ->and(fn () => (new User)->syncRoles('editor'))->toThrow(LogicException::class)
        ->and(fn () => (new Role(['name' => 'x']))->givePermissionTo('documents.edit'))->toThrow(LogicException::class)
        ->and((new User)->can('stock.view'))->toBeFalse();
});

it('leaves no rights behind for the next user with the same id', function () {
    role('editor', ['documents.edit']);
    $user = user(roles: 'editor');
    expect($user->can('documents.edit'))->toBeTrue();

    $user->forceDelete();
    DB::table('users')->insert(['id' => $user->id, 'name' => 'New']);
    nextRequest();

    expect(User::find($user->id)->can('documents.edit'))->toBeFalse();
});

it('keeps the old roles if a sync fails half way', function () {
    role('editor');
    role('viewer');
    $user = user(roles: 'editor');
    DB::beforeExecuting(function (string $sql) {
        if (str_starts_with($sql, 'insert')) {
            throw new RuntimeException('connection lost');
        }
    });

    expect(fn () => $user->syncRoles('viewer'))->toThrow(RuntimeException::class)
        ->and($user->fresh()->roles->pluck('name')->all())->toBe(['editor'])
        ->and($user->hasRole('editor'))->toBeTrue();
});
