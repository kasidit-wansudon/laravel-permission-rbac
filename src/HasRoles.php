<?php

namespace OakStack\Rbac;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * For the user model. Checks go through the cache, changes go to the database.
 *
 * @mixin Model
 */
trait HasRoles
{
    protected static function bootHasRoles(): void
    {
        // The rows go with the foreign key, the cached copy has to go as well.
        static::deleted(fn (self $user) => app(GrantCache::class)->forgetUser($user->getKey()));
    }

    public function roles(): GrantRelation
    {
        return GrantRelation::make($this, Role::class, 'user_roles', 'user_id', 'role_id', 'roles');
    }

    /** Permissions given to this user directly, without a role. */
    public function permissions(): GrantRelation
    {
        return GrantRelation::make($this, Permission::class, 'user_permissions', 'user_id', 'permission_id', 'permissions');
    }

    public function assignRole(mixed ...$roles): static
    {
        $this->roles()->give(Role::named(...$roles));

        return $this->unsetRelation('roles');
    }

    public function removeRole(mixed ...$roles): static
    {
        $this->roles()->detach(Role::named(...$roles));

        return $this->unsetRelation('roles');
    }

    public function syncRoles(mixed ...$roles): static
    {
        $this->roles()->replace(Role::named(...$roles));

        return $this->unsetRelation('roles');
    }

    public function givePermissionTo(mixed ...$permissions): static
    {
        $this->permissions()->give(Permission::named(...$permissions));

        return $this->unsetRelation('permissions');
    }

    /** Takes back a direct permission. What comes from a role stays. */
    public function revokePermissionTo(mixed ...$permissions): static
    {
        $this->permissions()->detach(Permission::named(...$permissions));

        return $this->unsetRelation('permissions');
    }

    /** Says what is in the database: a super admin has no other role just because of being one. */
    public function hasRole(string|BackedEnum|Role $role): bool
    {
        $name = is_string($role) ? $role : Names::from($role)[0];

        return in_array($name, $this->grants()->roles, true);
    }

    public function hasAnyRole(mixed ...$roles): bool
    {
        return array_intersect(Names::from(...$roles), $this->grants()->roles) !== [];
    }

    public function hasAllRoles(mixed ...$roles): bool
    {
        $names = Names::from(...$roles);

        return $names !== [] && array_diff($names, $this->grants()->roles) === [];
    }

    public function isSuperAdmin(): bool
    {
        return $this->grants()->isSuperAdmin();
    }

    /** Everything this user holds, from roles and directly. */
    public function grants(): Grants
    {
        return app(GrantCache::class)->of($this);
    }
}
