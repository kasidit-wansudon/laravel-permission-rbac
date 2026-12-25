<?php

namespace OakStack\Rbac\Http;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use OakStack\Rbac\Names;
use OakStack\Rbac\Permission;
use OakStack\Rbac\Role;

class RoleController
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Role::with('permissions')->orderBy('name')->get()->map($this->present(...)),
        ]);
    }

    public function permissions(): JsonResponse
    {
        return response()->json([
            'data' => Permission::orderBy('name')->get(['id', 'name', 'display_name']),
        ]);
    }

    public function store(Request $request, Delegation $delegation): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'regex:'.Names::ROLE, Rule::unique(Role::class)],
            'display_name' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            ...$this->permissionRules('sometimes'),
        ]);

        $permissions = Arr::pull($input, 'permissions', []);

        try {
            $role = DB::transaction(function () use ($input, $permissions, $delegation) {
                $delegation->mustHold($permissions);
                $delegation->mustCover($role = Role::create($input));

                return $role->givePermissionTo($permissions);
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'This role was created a moment ago.');
        }

        return response()->json(['data' => $this->present($role)], 201);
    }

    /** The list replaces the one the role has. */
    public function syncPermissions(Request $request, Delegation $delegation, int $id): JsonResponse
    {
        $wanted = $request->validate($this->permissionRules('present'))['permissions'];

        $role = DB::transaction(function () use ($id, $wanted, $delegation) {
            $role = Role::lockForUpdate()->findOrFail($id);
            abort_if($role->isSuperAdmin(), 409, 'A super admin may do everything, permissions would change nothing.');

            $has = $role->permissions()->pluck('name')->all();
            $delegation->mustHold([...array_diff($wanted, $has), ...array_diff($has, $wanted)]);

            return $role->syncPermissions($wanted);
        });

        return response()->json(['data' => $this->present($role)]);
    }

    private function permissionRules(string $presence): array
    {
        return [
            'permissions' => [$presence, 'array', 'list', 'max:1000'],
            'permissions.*' => ['string', Rule::in(Permission::pluck('name'))],
        ];
    }

    private function present(Role $role): array
    {
        return [
            ...$role->only('id', 'name', 'display_name', 'description'),
            'permissions' => $role->permissions->pluck('name')->sort()->values(),
        ];
    }
}
