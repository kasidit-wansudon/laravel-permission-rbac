<?php

namespace OakStack\Rbac\Console;

use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use OakStack\Rbac\Permission;

class CreatePermission extends Command
{
    protected $signature = 'permission:create {name : like inventory.adjust} {display_name?}';

    protected $description = 'Create a permission';

    public function handle(): int
    {
        try {
            Permission::create(Arr::only($this->arguments(), ['name', 'display_name']));
        } catch (UniqueConstraintViolationException) {
            $this->components->error("Permission {$this->argument('name')} exists already.");

            return self::FAILURE;
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Created permission {$this->argument('name')}.");

        return self::SUCCESS;
    }
}
