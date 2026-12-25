<?php

namespace OakStack\Rbac\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\Request;
use OakStack\Rbac\Names;

/** permission:reports.view,reports.export needs one of them; use the middleware twice to need both. */
class RequirePermission
{
    public function __construct(private Gate $gate) {}

    public function handle(Request $request, Closure $next, string ...$permissions): mixed
    {
        $user = $request->user() ?? throw new AuthenticationException;

        foreach (Names::from($permissions) as $permission) {
            if ($this->gate->forUser($user)->allows($permission)) {
                return $next($request);
            }
        }

        throw new AuthorizationException;
    }
}
