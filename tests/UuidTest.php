<?php

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use OakStack\Rbac\HasRoles;

class Member extends Authenticatable
{
    use HasRoles, HasUuids;

    public $timestamps = false;

    protected $guarded = [];
}

it('works with users that have a uuid', function () {
    config(['rbac.user_model' => Member::class]);
    Schema::dropAllTables();
    Schema::create('members', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->string('name');
    });
    Artisan::call('migrate', ['--force' => true]);

    role('admin', ['rbac.manage']);
    role('clerk');
    $admin = Member::create(['name' => 'Admin'])->assignRole('admin');
    $clerk = Member::create(['name' => 'Clerk']);

    $this->actingAs($admin)->postJson("api/users/{$clerk->id}/roles", ['role' => 'clerk'])
        ->assertOk()->assertJsonPath('data.user_id', $clerk->id)->assertJsonPath('data.roles', ['clerk']);
    $this->postJson('api/users/7/roles', ['role' => 'clerk'])->assertNotFound();   // PostgreSQL would answer with an error
    expect($clerk->hasRole('clerk'))->toBeTrue()->and($admin->hasRole('clerk'))->toBeFalse();
});
