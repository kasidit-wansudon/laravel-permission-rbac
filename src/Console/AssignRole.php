<?php

namespace OakStack\Rbac\Console;

use Illuminate\Console\Command;
use OakStack\Rbac\RbacServiceProvider;
use OakStack\Rbac\UnknownName;

class AssignRole extends Command
{
    protected $signature = 'role:assign {role} {--user= : id of the user}';

    protected $description = 'Give a role to a user';

    public function handle(): int
    {
        $user = RbacServiceProvider::userModel()::find($this->option('user'));

        if (! $user) {
            $this->components->error('There is no user with the id "'.$this->option('user').'".');

            return self::FAILURE;
        }

        try {
            $user->assignRole($this->argument('role'));
        } catch (UnknownName $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("User {$user->getKey()} has the role {$this->argument('role')}.");

        return self::SUCCESS;
    }
}
