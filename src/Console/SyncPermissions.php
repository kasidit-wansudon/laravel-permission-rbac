<?php

namespace OakStack\Rbac\Console;

use Illuminate\Console\Command;
use InvalidArgumentException;
use OakStack\Rbac\ConfigSync;

class SyncPermissions extends Command
{
    protected $signature = 'permission:sync
                            {--prune : also delete permissions and take them from roles if config/rbac.php does not list them}';

    protected $description = 'Write the permissions and roles of config/rbac.php to the database';

    public function handle(ConfigSync $sync): int
    {
        try {
            $changes = $sync->run(config('rbac.permissions', []), config('rbac.roles', []), $this->option('prune'));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage().' Nothing was changed.');

            return self::FAILURE;
        }

        $changes ? $this->components->bulletList($changes) : $this->components->info('Nothing to do.');

        return self::SUCCESS;
    }
}
