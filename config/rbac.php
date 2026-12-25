<?php

return [

    // The model that uses HasRoles. Null takes the one of the "users" provider in config/auth.php.
    'user_model' => null,

    // Whoever has this role passes every Gate check, policies included. Null switches the bypass off.
    'super_admin' => 'super_admin',

    'cache' => [
        'store' => null,   // null is the default store of the application
        'ttl' => 3600,     // seconds; the longest an outdated answer can live if the store misses a change
    ],

    'api' => [
        'enabled' => true,
        'prefix' => 'api',
        'middleware' => ['api', 'auth'],
        'permission' => 'rbac.manage',
    ],

    /*
     * What `php artisan permission:sync` writes to the database.
     */

    'permissions' => [
        'rbac.manage' => 'Manage roles and permissions',
        // 'inventory.adjust' => 'Adjust inventory stock',
    ],

    'roles' => [
        // 'warehouse_manager' => ['inventory.adjust'],
    ],

];
