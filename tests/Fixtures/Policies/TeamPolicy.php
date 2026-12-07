<?php

namespace Mosaic\Tests\Fixtures\Policies;

use Mosaic\Tests\Fixtures\Team;
use Mosaic\Tests\Fixtures\User;

final class TeamPolicy
{
    public function view(User $user, Team $team): bool
    {
        return $user->getAttribute('team_id') === $team->getKey();
    }
}
