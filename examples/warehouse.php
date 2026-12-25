<?php

/*
 * One day in a warehouse: who may do what, and what changes when a role changes.
 * Runs on an SQLite database in memory:
 *
 *     composer install && php examples/warehouse.php
 */

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use OakStack\Rbac\HasRoles;
use OakStack\Rbac\RbacServiceProvider;
use OakStack\Rbac\Role;
use Orchestra\Testbench\Foundation\Application;

require __DIR__.'/../vendor/autoload.php';

class Employee extends User
{
    use HasRoles;

    public $timestamps = false;

    protected $guarded = [];
}

class Shipment extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}

class ShipmentPolicy
{
    public function release(Employee $employee, Shipment $shipment): Response
    {
        return $shipment->site === $employee->site
            ? Response::allow()
            : Response::deny("This shipment is in {$shipment->site}.");
    }
}

Application::create(options: ['extra' => ['providers' => [RbacServiceProvider::class]]]);
config([
    'database.default' => 'testing',
    'cache.default' => 'array',
    'auth.providers.users.model' => Employee::class,
    'rbac.permissions' => ['stock.adjust' => 'Adjust stock', 'shipments.release' => 'Release a shipment'],
    'rbac.roles' => ['picker' => ['stock.adjust'], 'shift_lead' => ['stock.adjust', 'shipments.release'], 'super_admin' => []],
]);
Schema::create('employees', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('site');
});
Artisan::call('migrate', ['--force' => true]);
Artisan::call('permission:sync');
Gate::policy(Shipment::class, ShipmentPolicy::class);

$people = [
    Employee::create(['name' => 'Ploy', 'site' => 'Bangkok'])->assignRole('picker'),
    Employee::create(['name' => 'Niran', 'site' => 'Bangkok'])->assignRole('shift_lead'),
    Employee::create(['name' => 'Mali', 'site' => 'Rayong'])->assignRole('super_admin'),
];
$here = new Shipment(['site' => 'Bangkok']);
$there = new Shipment(['site' => 'Chonburi']);

$table = function (string $title) use ($people, $here, $there) {
    printf("\n%s\n  %-8s%-14s%-18s%-18s\n", $title, '', 'stock.adjust', 'release Bangkok', 'release Chonburi');

    foreach ($people as $person) {
        printf("  %-8s%-14s%-18s%-18s\n", $person->name, ...array_map(fn ($yes) => $yes ? 'yes' : '-', [
            $person->can('stock.adjust'),
            $person->can('shipments.release', $here),
            $person->can('shipments.release', $there),
        ]));
    }
};

$table('In the morning');
echo "\n  Niran and the Chonburi shipment: ".Gate::forUser($people[1])->inspect('shipments.release', $there)->message()."\n";

Role::firstWhere('name', 'shift_lead')->revokePermissionTo('stock.adjust');
$people[0]->givePermissionTo('shipments.release');

$table('Shift leads stop adjusting stock, Ploy may release shipments today');
