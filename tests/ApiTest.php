<?php

use Illuminate\Support\Facades\DB;
use OakStack\Rbac\Permission;
use OakStack\Rbac\Role;

beforeEach(function () {
    role('super_admin');
    $this->clerk = role('clerk', ['stock.view']);
    $this->auditor = role('auditor', ['audit.read']);
    role('admin', ['rbac.manage', 'stock.view', 'stock.adjust']);
    $this->admin = user('Admin', 'admin');
    $this->boss = user('Boss', 'super_admin');
    $this->target = user('Target');
});

it('is closed without rbac.manage', function (string $method, string $path) {
    $this->json($method, $path)->assertUnauthorized();
    $this->actingAs(user('Clerk', 'clerk'))->json($method, $path)->assertForbidden();
})->with([
    ['GET', 'api/roles'], ['POST', 'api/roles'], ['PUT', 'api/roles/1/permissions'], ['GET', 'api/permissions'],
    ['POST', 'api/users/1/roles'], ['DELETE', 'api/users/1/roles/clerk'],
]);

it('lists roles and permissions', function () {
    $this->actingAs($this->admin)->getJson('api/roles')->assertOk()
        ->assertJsonPath('data.0.name', 'admin')
        ->assertJsonPath('data.0.permissions', ['rbac.manage', 'stock.adjust', 'stock.view']);
    $this->getJson('api/permissions')->assertOk()->assertJsonCount(4, 'data')->assertJsonPath('data.0.name', 'audit.read');
});

it('creates roles', function () {
    $this->actingAs($this->admin)
        ->postJson('api/roles', ['name' => 'picker', 'display_name' => 'Picker', 'permissions' => ['stock.view']])
        ->assertCreated()->assertJsonPath('data.permissions', ['stock.view']);

    $this->postJson('api/roles', ['name' => 'picker'])->assertJsonValidationErrorFor('name');
    $this->postJson('api/roles', ['name' => 'Picker 2'])->assertJsonValidationErrorFor('name');
    $this->postJson('api/roles', ['name' => 'other', 'permissions' => ['no.such']])->assertJsonValidationErrorFor('permissions.0');
    expect(Role::where('name', 'other')->exists())->toBeFalse();
});

it('replaces the permissions of a role', function () {
    $this->actingAs($this->admin)
        ->putJson("api/roles/{$this->clerk->id}/permissions", ['permissions' => ['stock.adjust']])
        ->assertOk()->assertJsonPath('data.permissions', ['stock.adjust']);
    $this->putJson("api/roles/{$this->clerk->id}/permissions", [])->assertJsonValidationErrorFor('permissions');
    $this->putJson("api/roles/{$this->clerk->id}/permissions", ['permissions' => []])->assertOk();
    $this->putJson('api/roles/999/permissions', ['permissions' => []])->assertNotFound();
    $this->actingAs($this->boss)
        ->putJson('api/roles/'.Role::firstWhere('name', 'super_admin')->id.'/permissions', ['permissions' => ['stock.view']])
        ->assertStatus(409);

    expect($this->clerk->permissions()->count())->toBe(0);
});

it('assigns and removes roles', function () {
    $path = "api/users/{$this->target->id}/roles";

    $this->actingAs($this->admin)->postJson($path, ['role' => 'clerk'])->assertOk()->assertJsonPath('data.roles', ['clerk']);
    expect($this->target->can('stock.view'))->toBeTrue();
    $this->deleteJson("$path/clerk")->assertOk()->assertJsonPath('data.roles', []);
    expect($this->target->can('stock.view'))->toBeFalse();

    $this->postJson($path, ['role' => 'nobody'])->assertJsonValidationErrorFor('role');
    $this->deleteJson("$path/nobody")->assertNotFound();
    $this->postJson('api/users/999/roles', ['role' => 'clerk'])->assertNotFound();
    $this->postJson('api/users/99999999999999999999999/roles', ['role' => 'clerk'])->assertNotFound();
    $this->postJson('api/users/1x/roles', ['role' => 'clerk'])->assertNotFound();
});

it('does not let a manager of roles become more powerful', function () {
    $this->actingAs($this->admin);
    $me = "api/users/{$this->admin->id}/roles";

    $this->postJson($me, ['role' => 'super_admin'])->assertForbidden();
    $this->postJson($me, ['role' => 'auditor'])->assertForbidden()->assertJsonPath('message', 'You do not have these permissions yourself: audit.read.');
    $this->postJson('api/roles', ['name' => 'trick', 'permissions' => ['audit.read']])->assertForbidden();
    $this->putJson('api/roles/'.Role::firstWhere('name', 'admin')->id.'/permissions', ['permissions' => ['rbac.manage', 'audit.read']])->assertForbidden();
    // nor take away what he does not have
    $this->putJson("api/roles/{$this->auditor->id}/permissions", ['permissions' => []])->assertForbidden();
    $this->deleteJson("api/users/{$this->boss->id}/roles/super_admin")->assertForbidden();

    expect($this->admin->can('audit.read'))->toBeFalse()
        ->and(Role::where('name', 'trick')->exists())->toBeFalse()
        ->and($this->auditor->permissions()->count())->toBe(1)
        ->and($this->boss->isSuperAdmin())->toBeTrue();
});

it('does not let anybody but a super admin create the super admin role', function () {
    Role::firstWhere('name', 'super_admin')->delete();

    $this->actingAs($this->admin)->postJson('api/roles', ['name' => 'super_admin'])->assertForbidden();
    expect(Role::where('name', 'super_admin')->exists())->toBeFalse();
});

it('decides with the rights of now and not with cached ones', function () {
    $this->actingAs($this->admin)->getJson('api/roles')->assertOk();
    DB::table('role_permissions')->where('permission_id', Permission::firstWhere('name', 'stock.view')->id)
        ->where('role_id', Role::firstWhere('name', 'admin')->id)->delete();   // behind the back of the cache

    $this->postJson("api/users/{$this->target->id}/roles", ['role' => 'clerk'])->assertForbidden();
});

it('keeps the last super admin', function () {
    $this->actingAs($this->boss);

    $this->deleteJson("api/users/{$this->boss->id}/roles/super_admin")->assertStatus(409);
    $this->postJson("api/users/{$this->target->id}/roles", ['role' => 'super_admin'])->assertOk();
    $this->deleteJson("api/users/{$this->boss->id}/roles/super_admin")->assertOk();

    expect($this->boss->isSuperAdmin())->toBeFalse()->and($this->target->isSuperAdmin())->toBeTrue();
});
