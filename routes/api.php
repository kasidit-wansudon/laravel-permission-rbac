<?php

use Illuminate\Support\Facades\Route;
use OakStack\Rbac\Http\RoleController;
use OakStack\Rbac\Http\UserRoleController;

Route::get('roles', [RoleController::class, 'index']);
Route::post('roles', [RoleController::class, 'store']);
Route::put('roles/{id}/permissions', [RoleController::class, 'syncPermissions'])->where('id', '[0-9]{1,18}');
Route::get('permissions', [RoleController::class, 'permissions']);
Route::post('users/{id}/roles', [UserRoleController::class, 'store']);
Route::delete('users/{id}/roles/{role}', [UserRoleController::class, 'destroy']);
