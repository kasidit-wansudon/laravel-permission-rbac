<?php

namespace OakStack\Rbac\Tests;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** The provider of the application. It boots after the ones of the packages. */
class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::before(fn ($user) => $user->name === 'Banned' ? false : null);
    }
}
