<?php

namespace OakStack\Rbac;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $display_name
 */
class Permission extends Model
{
    use FindsByName;

    protected const PATTERN = Names::PERMISSION;

    protected const LABEL = 'permission';

    protected $fillable = ['name', 'display_name'];

    public function roles(): GrantRelation
    {
        return GrantRelation::make($this, Role::class, 'role_permissions', 'permission_id', 'role_id', 'roles');
    }
}
