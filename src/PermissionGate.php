<?php

namespace OakStack\Rbac;

use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Answers $user->can(), @can, authorize() and the permission middleware. */
class PermissionGate
{
    public function __construct(private Gate $gate) {}

    /** Null means "no opinion": policies and Gate::define() decide. */
    public function check(mixed $user, string $ability, array $arguments): bool|Response|null
    {
        if (! $user instanceof Model || ! method_exists($user, 'grants')) {
            return null;
        }

        $grants = $user->grants();

        if ($grants->isSuperAdmin()) {
            return true;
        }

        if (! $grants->has($ability)) {
            return null;
        }

        // Permission names have a dot, policy methods have none, so this cannot run in circles.
        // can('documents.update', $document) needs the permission and the consent of
        // DocumentPolicy::update(). The permission alone must not overrule "only your own".
        $method = Str::camel(Str::afterLast($ability, '.'));
        $policy = isset($arguments[0]) ? $this->gate->getPolicyFor($arguments[0]) : null;

        return $policy && is_callable([$policy, $method])
            ? $this->gate->forUser($user)->inspect($method, $arguments)
            : true;
    }
}
