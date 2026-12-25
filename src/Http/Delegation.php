<?php

namespace OakStack\Rbac\Http;

use Illuminate\Http\Request;
use OakStack\Rbac\Grants;
use OakStack\Rbac\Role;

/**
 * Being allowed to manage roles is not a way to become more powerful: over HTTP nobody hands out or
 * takes away what he does not hold himself. Without this rule "rbac.manage" would be super admin.
 */
class Delegation
{
    private Grants $grants;

    public function __construct(Request $request)
    {
        $this->grants = Grants::read($request->user()->getKey());   // for a change the cache is not good enough
    }

    /** @param list<string> $permissions */
    public function mustHold(array $permissions): void
    {
        $missing = $this->grants->missing($permissions);

        abort_if($missing !== [], 403, 'You do not have these permissions yourself: '.implode(', ', $missing).'.');
    }

    public function mustCover(Role $role): void
    {
        abort_if($role->isSuperAdmin() && ! $this->grants->isSuperAdmin(), 403, 'Only a super admin can do this.');

        $this->mustHold($role->permissions()->pluck('name')->all());
    }
}
