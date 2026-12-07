<?php

namespace Mosaic\Tests\Fixtures\Policies;

use Mosaic\Tests\Fixtures\User;

final class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, User $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->is_admin === true;
    }

    public function update(User $user, User $model): bool
    {
        return $user->is_admin === true || $user->id === $model->id;
    }
}
