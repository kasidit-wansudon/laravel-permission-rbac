<?php

namespace OakStack\Rbac\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use OakStack\Rbac\GrantCache;
use OakStack\Rbac\RbacServiceProvider;
use Orchestra\Testbench\TestCase;

/** An application with a users table, a documents table and the package. */
abstract class Warehouse extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [RbacServiceProvider::class, AppServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        self::environment($app);
    }

    public static function environment($app): void
    {
        $server = getenv('TEST_DB') ?: 'sqlite';

        $app['config']->set([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'auth.providers.users.model' => User::class,
            'cache.default' => getenv('TEST_CACHE') ?: 'array',
            'cache.prefix' => 'rbac_test_',
            'database.redis.client' => 'predis',
            'database.redis.options.prefix' => '',
            'database.redis.cache.port' => getenv('REDIS_PORT') ?: 6379,
            'database.connections.testing.foreign_key_constraints' => true,   // the default of a new application
            'database.connections.testing.database' => getenv('SQLITE_FILE') ?: ':memory:',
            'database.connections.testing.busy_timeout' => 20000,
            'database.connections.testing.transaction_mode' => 'IMMEDIATE',
            'database.default' => $server === 'sqlite' ? 'testing' : $server,
        ]);

        if ($server !== 'sqlite') {
            foreach (['host', 'port', 'database', 'username', 'password'] as $key) {
                $app['config']->set("database.connections.$server.$key", getenv('DB_'.strtoupper($key)) ?: '');
            }
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        self::migrate();
        cache()->store()->clear();
    }

    public static function migrate(): void
    {
        Schema::dropAllTables();
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
        });
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id');
        });
        Artisan::call('migrate', ['--force' => true]);
    }

    /** What another server does at the same time: the same database and cache, but its own memory. */
    protected function elsewhere(callable $do): mixed
    {
        $mine = app(GrantCache::class);
        app()->forgetInstance(GrantCache::class);

        try {
            return $do();
        } finally {
            app()->instance(GrantCache::class, $mine);
        }
    }

    protected function queries(callable $do): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $do();

        return count(DB::getQueryLog());
    }
}
