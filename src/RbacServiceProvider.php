<?php

namespace OakStack\Rbac;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OakStack\Rbac\Middleware\RequirePermission;
use OakStack\Rbac\Middleware\RequireRole;

class RbacServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/rbac.php', 'rbac');

        // Scoped: a queue worker starts every job without the answers of the job before.
        $this->app->scoped(GrantCache::class);
    }

    public function boot(Router $router): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $router->aliasMiddleware('role', RequireRole::class);
        $router->aliasMiddleware('permission', RequirePermission::class);

        Blade::if('role', fn ($role) => (bool) self::signedInWithRoles()?->hasRole($role));
        Blade::if('hasanyrole', fn ($roles) => (bool) self::signedInWithRoles()?->hasAnyRole($roles));

        Event::listen(TransactionRolledBack::class, fn () => $this->app->make(GrantCache::class)->forgetLocal());

        // After the providers of the application, so that its own Gate::before() hooks ("banned
        // users may do nothing") are asked first.
        $this->app->booted(fn () => $this->app->make(Gate::class)->before(
            fn ($user, $ability, $arguments = []) => $this->app->make(PermissionGate::class)->check($user, $ability, $arguments)
        ));

        if (config('rbac.api.enabled')) {
            Route::prefix(config('rbac.api.prefix'))
                ->middleware([...config('rbac.api.middleware'), 'permission:'.config('rbac.api.permission')])
                ->group(__DIR__.'/../routes/api.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\CreatePermission::class,
                Console\SyncPermissions::class,
                Console\CreateRole::class,
                Console\AssignRole::class,
                Console\ResetCache::class,
            ]);
            $this->publishes([__DIR__.'/../config/rbac.php' => config_path('rbac.php')], 'rbac-config');
            $this->publishesMigrations([__DIR__.'/../database/migrations' => database_path('migrations')], 'rbac-migrations');
        }
    }

    /** @return class-string<Model> */
    public static function userModel(): string
    {
        return config('rbac.user_model') ?? config('auth.providers.users.model');
    }

    private static function signedInWithRoles(): ?object
    {
        $user = auth()->user();

        return $user && method_exists($user, 'hasRole') ? $user : null;
    }
}
