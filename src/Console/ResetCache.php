<?php

namespace OakStack\Rbac\Console;

use Illuminate\Console\Command;
use OakStack\Rbac\GrantCache;

class ResetCache extends Command
{
    protected $signature = 'permission:cache-reset';

    protected $description = 'Forget all cached roles and permissions, for example after editing the tables by hand';

    public function handle(GrantCache $cache): int
    {
        $cache->forgetEverybody();
        $this->components->info('Cached roles and permissions are no longer used.');

        return self::SUCCESS;
    }
}
