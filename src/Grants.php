<?php

namespace OakStack\Rbac;

/** What one user holds at one moment. */
final readonly class Grants
{
    /**
     * @param  list<string>  $roles
     * @param  list<string>  $permissions
     */
    public function __construct(public array $roles = [], public array $permissions = []) {}

    /**
     * Asks the database, not the cache, and the server that takes the writes. A replica may be a
     * moment behind, and its old answer would stay in the cache.
     */
    public static function read(int|string $userId): self
    {
        $roles = Role::query()->useWritePdo()
            ->whereIn('id', fn ($query) => $query->select('role_id')->from('user_roles')->where('user_id', $userId))
            ->pluck('name', 'id');

        $permissions = Permission::query()->useWritePdo()
            ->whereIn('id', fn ($query) => $query->select('permission_id')->from('role_permissions')->whereIn('role_id', $roles->keys()))
            ->orWhereIn('id', fn ($query) => $query->select('permission_id')->from('user_permissions')->where('user_id', $userId))
            ->pluck('name');

        return new self($roles->values()->all(), $permissions->all());
    }

    public function has(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    public function isSuperAdmin(): bool
    {
        return in_array(config('rbac.super_admin'), $this->roles, true);
    }

    /**
     * The permissions of this list that are not held.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public function missing(array $permissions): array
    {
        return $this->isSuperAdmin() ? [] : array_values(array_diff($permissions, $this->permissions));
    }
}
