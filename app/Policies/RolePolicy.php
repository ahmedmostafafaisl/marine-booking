<?php

namespace App\Policies;

use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Roles and their permissions. Anyone holding roles.view may LOOK; creating, changing and deleting are for a super admin only, whatever permissions anyone is given (a role that
 * could change roles could give itself every permission). The super_admin role itself is never changed, and a role that is in use or is one of the system's own is never deleted.
 */
class RolePolicy
{
    public const SYSTEM_ROLES = ['super_admin', 'admin', 'support_admin', 'content_admin', 'provider', 'customer'];

    /** Roles of the people who use the apps, not of staff: they carry no dashboard permissions and are not edited here. */
    public const APP_ROLES = ['provider', 'customer'];

    public function viewAny(User $user): bool
    {
        return $user->can('roles.view');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('super_admin');
    }

    public function update(User $user, Role $role): bool
    {
        return $user->hasRole('super_admin') && ! in_array($role->name, ['super_admin', ...self::APP_ROLES], true);
    }

    public function delete(User $user, Role $role): bool
    {
        return $user->hasRole('super_admin') && ! in_array($role->name, self::SYSTEM_ROLES, true) && $role->users()->count() === 0;
    }
}
