<?php

namespace OakStack\Rbac\Console;

use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use OakStack\Rbac\Role;

class CreateRole extends Command
{
    protected $signature = 'role:create {name : like warehouse_manager} {display_name?}
                            {--permission=* : give the role this permission}';

    protected $description = 'Create a role';

    public function handle(): int
    {
        try {
            DB::transaction(fn () => Role::create(Arr::only($this->arguments(), ['name', 'display_name']))
                ->givePermissionTo($this->option('permission')));
        } catch (UniqueConstraintViolationException) {
            $this->components->error("Role {$this->argument('name')} exists already.");

            return self::FAILURE;
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Created role {$this->argument('name')}.");

        return self::SUCCESS;
    }
}
