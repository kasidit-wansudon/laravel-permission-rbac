<?php

namespace OakStack\Rbac\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

/** role:manager,admin lets either of them in. */
class RequireRole
{
    public function handle(Request $request, Closure $next, string ...$roles): mixed
    {
        $user = $request->user() ?? throw new AuthenticationException;

        if (! method_exists($user, 'hasAnyRole') || ! $user->hasAnyRole($roles)) {
            throw new AuthorizationException;
        }

        return $next($request);
    }
}
