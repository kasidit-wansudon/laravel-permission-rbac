<?php

namespace OakStack\Rbac;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $display_name
 * @property string|null $description
 */
class Role extends Model
{
    use FindsByName;

    protected const PATTERN = Names::ROLE;

    protected const LABEL = 'role';

    protected $fillable = ['name', 'display_name', 'description'];

    public function permissions(): GrantRelation
    {
        return GrantRelation::make($this, Permission::class, 'role_permissions', 'role_id', 'permission_id', 'permissions');
    }

    public function users(): GrantRelation
    {
        return GrantRelation::make($this, RbacServiceProvider::userModel(), 'user_roles', 'role_id', 'user_id', 'users');
    }

    public function givePermissionTo(mixed ...$permissions): static
    {
        $this->permissions()->give(Permission::named(...$permissions));

        return $this->unsetRelation('permissions');
    }

    public function revokePermissionTo(mixed ...$permissions): static
    {
        $this->permissions()->detach(Permission::named(...$permissions));

        return $this->unsetRelation('permissions');
    }

    public function syncPermissions(mixed ...$permissions): static
    {
        $this->permissions()->replace(Permission::named(...$permissions));

        return $this->unsetRelation('permissions');
    }

    public function isSuperAdmin(): bool
    {
        return $this->name === config('rbac.super_admin');
    }
}
