<?php

namespace OakStack\Rbac\Tests;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use OakStack\Rbac\HasRoles;

class User extends Authenticatable
{
    use HasRoles, SoftDeletes;

    public $timestamps = false;

    protected $guarded = [];
}
