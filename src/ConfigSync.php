<?php

namespace OakStack\Rbac;

use Illuminate\Support\Facades\DB;

/** Brings the database to what config/rbac.php says. All of it or, if a name is wrong, nothing. */
class ConfigSync
{
    /**
     * @param  array<string, string|null>  $permissions  name => display name
     * @param  array<string, list<string>>  $roles  name => permissions
     * @return list<string> what was changed
     */
    public function run(array $permissions, array $roles, bool $prune = false): array
    {
        return DB::transaction(function () use ($permissions, $roles, $prune) {
            $log = [];

            // The names may be numbers if somebody wrote a plain list. As strings they are refused; as
            // numbers MySQL would find the first permission it has, because 'stock.view' = 0 there.
            foreach ($permissions as $name => $label) {
                $name = (string) $name;
                $permission = Permission::firstOrNew(['name' => $name])->fill(['display_name' => $label]);

                if ($permission->isDirty()) {
                    $log[] = ($permission->exists ? 'Changed' : 'Created')." permission $name";
                    $permission->save();
                }
            }

            foreach ($roles as $name => $wanted) {
                $name = (string) $name;
                $role = Role::firstOrCreate(['name' => $name]);

                if ($role->wasRecentlyCreated) {
                    $log[] = "Created role $name";
                }

                $has = $role->permissions()->pluck('name')->all();

                if ($add = array_diff($wanted, $has)) {
                    $role->givePermissionTo($add);
                    $log[] = "Gave $name: ".implode(', ', $add);
                }

                if ($prune && $remove = array_diff($has, $wanted)) {
                    $role->revokePermissionTo($remove);
                    $log[] = "Took from $name: ".implode(', ', $remove);
                }
            }

            if ($prune) {
                foreach (Permission::whereNotIn('name', array_keys($permissions))->get() as $permission) {
                    $permission->delete();
                    $log[] = "Deleted permission {$permission->name}";
                }
            }

            return $log;
        });
    }
}
