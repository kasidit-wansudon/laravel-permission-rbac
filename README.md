# laravel-permission-rbac

Roles and permissions for Laravel. `$user->can('inventory.adjust')` is answered from the user's roles, so
everything that already asks the Gate (`@can`, `authorize()`, form requests, policies) works without
learning anything new.

```php
class User extends Authenticatable
{
    use \OakStack\Rbac\HasRoles;
}

$user->assignRole('warehouse_manager');
$user->assignRole(['editor', 'viewer']);
$user->givePermissionTo('reports.export');        // directly, without a role

$user->can('inventory.adjust');                   // bool
$user->hasRole('warehouse_manager');              // bool
$user->hasAnyRole(['admin', 'manager']);          // bool

Route::post('/inventory/adjust', AdjustInventory::class)->middleware('permission:inventory.adjust');
Route::get('/reports', Reports::class)->middleware('role:manager,admin');   // one of them is enough
```

There are also `removeRole`, `syncRoles`, `hasAllRoles`, `revokePermissionTo`, and on a role
`givePermissionTo`, `revokePermissionTo` and `syncPermissions`. Giving or taking a name that does not exist
throws `UnknownName`. Asking for one is no error: `can()` and `hasRole()` say no.

## Install

Laravel 11, 12 or 13, PHP 8.2 or newer. It is not on Packagist:

```bash
composer config repositories.rbac vcs https://github.com/kasidit-wansudon/laravel-permission-rbac
composer require kasidit-wansudon/laravel-permission-rbac:dev-main
php artisan vendor:publish --tag=rbac-config
php artisan migrate
```

Add the trait to your user model, list your permissions and roles in `config/rbac.php`, and write them to
the database:

```php
'permissions' => ['inventory.adjust' => 'Adjust inventory stock'],
'roles' => ['warehouse_manager' => ['inventory.adjust']],
```

```bash
php artisan permission:sync
php artisan role:assign warehouse_manager --user=1
```

To see it at work without an application, clone this repository and run
`composer install && php examples/warehouse.php`.

## Permission and policy together

A permission says what somebody may do in general, a policy says to which record. Give the record along and
both are asked:

```php
$user->can('documents.update', $document);   // has documents.update AND DocumentPolicy::update() agrees
$user->can('update', $document);             // the policy alone, as always
```

The policy method is the last part of the permission name. If the policy has no such method, the permission
decides. Permission names must contain a dot and role names must not, which keeps the two worlds apart.

Whoever has the role `super_admin` passes every check of the Gate, policies included. The role does not exist
until you create it (`php artisan role:create super_admin`). Its name is a setting, `null` switches this off.
A `Gate::before()` in your `AppServiceProvider` is asked first, so "banned users may do nothing" holds for
super admins as well.

`hasRole()` and the `role:` middleware do not know this bypass, they say what is in the database. That is one
reason to check permissions instead of roles.

## Blade

```blade
@can('inventory.adjust')
    <button>Adjust stock</button>
@endcan

@role('admin')
    <a href="/admin">Admin panel</a>
@endrole

@hasanyrole('admin|manager')
    <div>Management view</div>
@endhasanyrole
```

## Cache

Answers are kept in the cache store of your application, Redis or any other. A role that was taken away is
gone with the next request on every server:

- Changing a role replaces a random stamp that is part of the cache key. A slow request that read the old
  roles writes them to a key nobody reads any more.
- Nothing is written to the cache inside a transaction, so a rollback leaves no rights behind.
- If the store is down, the database is asked.
- Rights are read from the server that takes the writes, not from a replica that may be behind.

What fires no model events needs `php artisan permission:cache-reset`: `DB::table('user_roles')`, a database
client, a mass statement such as `Role::where(...)->delete()`.

If the store is unreachable in the very moment of a change, old answers can live on for `cache_ttl`, one hour
by default. The error is reported to your log.

## HTTP API

| Method | Path | Body |
|---|---|---|
| GET | `/api/roles` | |
| POST | `/api/roles` | `name`, `display_name`, `description`, `permissions` |
| PUT | `/api/roles/{id}/permissions` | `permissions`, replaces the whole list |
| GET | `/api/permissions` | |
| POST | `/api/users/{id}/roles` | `role` |
| DELETE | `/api/users/{id}/roles/{role}` | |

All of it needs the permission `rbac.manage`. The middleware is `['api', 'auth']`, which asks your default
guard. A new Laravel application has only the session guard, and the `api` group starts no session: set
`['api', 'auth:sanctum']` for tokens or `['web', 'auth']` for a page of your own. `'enabled' => false`
removes the routes.

`rbac.manage` is not a way to more permissions. Nobody can hand out or take away one that he does not hold
himself, only a super admin can make another one, and the last super admin cannot be removed. A role without
permissions can be handed out by everybody who has `rbac.manage`, so do not let `role:` guard what matters.
PHP code and the commands below are trusted and not restricted.

## Commands

```bash
php artisan permission:create inventory.adjust "Adjust inventory stock"
php artisan role:create warehouse_manager --permission=inventory.adjust
php artisan role:assign warehouse_manager --user=1
php artisan permission:sync            # adds what config/rbac.php lists
php artisan permission:sync --prune    # and takes away what it does not list
php artisan permission:cache-reset
```

`--prune` deletes unlisted permissions and trims the listed roles. Roles that were made in the application
stay. A mistake in the file changes nothing at all.

## Limits

- One user model and one set of roles. There are no guards and no teams.
- No wildcards such as `inventory.*`, no roles that inherit from others, no roles that end on a date.
- The tables need foreign keys. They are on in a new Laravel application, SQLite included; if you switched
  them off, deleted users and roles leave rows behind.
- The primary key of the user may be an integer or a UUID; ULIDs should work and are not tested.
- Roles and users have to be in the same database, the default connection.
- On SQLite two role changes in the same moment can fail with `database is locked`; nothing is half written. Set
  `busy_timeout` and, from Laravel 12 with PHP 8.4 on, `transaction_mode => IMMEDIATE` in the connection, and the
  second one waits. MySQL and PostgreSQL wait by themselves.
- Not tested with Octane.

## Tests

```bash
composer install
composer test
```

SQLite in memory by default. For a server, with Redis as the cache:

```bash
TEST_DB=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=rbac_test DB_USERNAME=postgres DB_PASSWORD= \
TEST_CACHE=redis REDIS_PORT=6379 composer test
```

**It drops all tables of that database and empties the cache store.** With Redis that is the whole
database number 1. Some tests start several PHP processes that change roles in the same moment. On SQLite
six of them need Laravel 12 and PHP 8.4 and are skipped below that.

What was run:

| PHP | Laravel | Database |
|---|---|---|
| 8.2 | 11.0.3, 12.78 | SQLite, MySQL 8.4 with Redis |
| 8.3 | 11.0.3, 13.49 | SQLite, MySQL 8.4 with Redis |
| 8.4, 8.5 | the newest 11, 12 and 13 | SQLite, some also PostgreSQL 14 and MySQL 9.6 with Redis |

11.0.3 is the oldest release that the test tools accept.

To repeat a run with the oldest Laravel:

```bash
composer update --with laravel/framework:11.0.3 --with symfony/console:~7.3.0
composer test
```

The second limit is for Laravel itself: releases this old cannot run their commands with Symfony Console 7.4.

## License

[MIT](LICENSE)
