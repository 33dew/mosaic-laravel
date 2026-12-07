<?php

namespace Mosaic\Tests\Fixtures\Policies;

use Mosaic\Tests\Fixtures\Reaction;
use Mosaic\Tests\Fixtures\User;

final class ReactionPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Reaction $reaction): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Reaction $reaction): bool
    {
        return true;
    }
}
