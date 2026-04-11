# laravel-permission-rbac

Fine-grained Role-Based Access Control for Laravel. Roles, permissions, resource-level policies, Blade directives, and API middleware — with Redis caching.

[![Laravel](https://img.shields.io/badge/Laravel-11-red)](https://laravel.com)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)

## Features

- Roles and permissions with many-to-many assignment
- User can have multiple roles
- Permission check via Gate, middleware, or Blade
- Resource-level policies
- Redis-cached permission checks
- Artisan commands for management
- Super-admin bypass

## Quick Start

```php
// Add trait to User model
class User extends Model {
    use HasRoles;
}

// Assign role
$user->assignRole('warehouse_manager');
$user->assignRole(['editor', 'viewer']);

// Check permission
$user->can('inventory.adjust');      // bool
$user->hasRole('warehouse_manager'); // bool
$user->hasAnyRole(['admin', 'manager']); // bool

// Middleware on routes
Route::post('/inventory/adjust', ...)->middleware('permission:inventory.adjust');
Route::get('/reports', ...)->middleware('role:manager,admin');
```

## Blade Directives

```blade
@role('admin')
    <a href="/admin">Admin Panel</a>
@endrole

@can('inventory.adjust')
    <button>Adjust Stock</button>
@endcan

@hasanyrole('admin|manager')
    <div>Management View</div>
@endhasanyrole
```

## Database Schema

```sql
CREATE TABLE roles (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL UNIQUE,
    display_name    VARCHAR(200),
    description     TEXT,
    guard_name      VARCHAR(50)  NOT NULL DEFAULT 'api',
    created_at      DATETIME,
    updated_at      DATETIME
) ENGINE=InnoDB;

CREATE TABLE permissions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(200) NOT NULL,
    display_name    VARCHAR(200),
    group           VARCHAR(100),
    guard_name      VARCHAR(50)  NOT NULL DEFAULT 'api',
    UNIQUE KEY uq_name_guard (name, guard_name)
) ENGINE=InnoDB;

CREATE TABLE role_permissions (
    role_id         INT UNSIGNED NOT NULL,
    permission_id   INT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    FOREIGN KEY (role_id)       REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE user_roles (
    user_id         INT UNSIGNED NOT NULL,
    role_id         INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, role_id),
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE user_permissions (
    user_id         INT UNSIGNED NOT NULL,
    permission_id   INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, permission_id),
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

## API Reference

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/api/roles` | Admin | List roles |
| POST | `/api/roles` | Admin | Create role |
| PUT | `/api/roles/{id}/permissions` | Admin | Sync permissions to role |
| GET | `/api/permissions` | Admin | List all permissions |
| POST | `/api/users/{id}/roles` | Admin | Assign role to user |
| DELETE | `/api/users/{id}/roles/{role}` | Admin | Remove role from user |

## Artisan Commands

```bash
php artisan permission:create inventory.adjust "Adjust inventory stock"
php artisan permission:sync                    # sync from config file
php artisan role:create warehouse_manager
php artisan role:assign warehouse_manager --user=1
php artisan permission:cache-reset
```

## Related Projects

- [laravel-api-scaffold](https://github.com/kasidit-wansudon/laravel-api-scaffold)
- [laravel-audit-trail](https://github.com/kasidit-wansudon/laravel-audit-trail)

## License

MIT
