<?php

namespace OakStack\Rbac\Http;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use OakStack\Rbac\RbacServiceProvider;
use OakStack\Rbac\Role;

class UserRoleController
{
    public function store(Request $request, Delegation $delegation, string $id): JsonResponse
    {
        $name = $request->validate(['role' => ['required', 'string', Rule::in(Role::pluck('name'))]])['role'];
        $user = $this->user($id);

        DB::transaction(function () use ($user, $name, $delegation) {
            $delegation->mustCover($role = $this->lockedRole($name));
            $user->assignRole($role);
        });

        return $this->rolesOf($user);
    }

    public function destroy(Delegation $delegation, string $id, string $role): JsonResponse
    {
        $user = $this->user($id);

        DB::transaction(function () use ($user, $role, $delegation) {
            $delegation->mustCover($role = $this->lockedRole($role));

            // Behind the lock of the role, so two super admins cannot remove each other at the same moment.
            abort_if(
                $role->isSuperAdmin() && $role->users()->whereKeyNot($user->getKey())->doesntExist(),
                409, 'This is the last super admin.'
            );

            $user->removeRole($role);
        });

        return $this->rolesOf($user);
    }

    private function lockedRole(string $name): Role
    {
        return Role::where('name', $name)->lockForUpdate()->firstOrFail();
    }

    private function user(string $id): Model
    {
        $model = RbacServiceProvider::userModel();

        // PostgreSQL answers an impossible number with an error and not with "not found".
        abort_if((new $model)->getKeyType() === 'int' && ! preg_match('/^\d{1,18}$/D', $id), 404);

        return $model::findOrFail($id);
    }

    private function rolesOf(Model $user): JsonResponse
    {
        return response()->json(['data' => [
            'user_id' => $user->getKey(),
            'roles' => $user->roles()->orderBy('name')->pluck('name'),
        ]]);
    }
}
