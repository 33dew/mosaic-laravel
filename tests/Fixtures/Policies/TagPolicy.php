<?php

namespace Mosaic\Tests\Fixtures\Policies;

use Mosaic\Tests\Fixtures\Tag;
use Mosaic\Tests\Fixtures\User;

final class TagPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Tag $tag): bool
    {
        return true;
    }
}
