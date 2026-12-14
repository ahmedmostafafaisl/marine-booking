<?php

namespace App\Policies;

use App\Models\User;

/** Who may see and edit the website's content. */
class SiteSettingPolicy
{
    public function view(User $user): bool
    {
        return $user->can('settings.view');
    }

    public function update(User $user): bool
    {
        return $user->can('settings.update');
    }
}
