<?php

namespace App\Support;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role as PermissionRole;

class AdministrativeAccess
{
    public static function canDelegate(User $actor, PermissionRole $role): bool
    {
        if ($role->guard_name !== 'web') {
            return false;
        }

        if ($actor->hasRole('Super-Admin')) {
            return true;
        }

        return $role->name !== 'Super-Admin'
            && $role->permissions->every(fn ($permission) => $actor->can($permission->name));
    }

    public static function roles(User $actor): Collection
    {
        return Role::with('permissions')->where('guard_name', 'web')->orderBy('name')->get()
            ->filter(fn ($role) => self::canDelegate($actor, $role));
    }

    public static function permissions(User $actor): Collection
    {
        return Permission::where('guard_name', 'web')->get()
            ->filter(fn ($permission) => $actor->hasRole('Super-Admin') || $actor->can($permission->name));
    }

    public static function authorizeAssignments(User $actor, array $names): void
    {
        $allowed = self::roles($actor)->pluck('name');
        abort_unless(collect($names)->every(fn ($name) => $allowed->containsStrict($name)), 403);
    }

    public static function authorizeUser(User $actor, User $target): void
    {
        abort_unless($target->roles->every(fn ($role) => self::canDelegate($actor, $role)), 403);
        abort_unless($actor->hasRole('Super-Admin')
            || $target->getAllPermissions()->every(fn ($permission) => $actor->can($permission->name)), 403);
    }

    public static function authorizeRole(User $actor, PermissionRole $role): void
    {
        abort_if($actor->hasRole($role), 403, 'Você não pode editar uma função que possui.');
        abort_unless(self::canDelegate($actor, $role), 403);
    }

    public static function authorizeRoleData(User $actor, array $data): void
    {
        abort_if(strcasecmp(trim($data['name']), 'Super-Admin') === 0
            && ! $actor->hasRole('Super-Admin'), 403);
        $allowed = self::permissions($actor)->pluck('name');
        abort_unless(collect($data['permissions'])->every(fn ($name) => $allowed->containsStrict($name)), 403);
    }
}
