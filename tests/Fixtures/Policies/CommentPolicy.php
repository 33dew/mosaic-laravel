<?php

namespace Mosaic\Tests\Fixtures\Policies;

use Mosaic\Tests\Fixtures\Comment;
use Mosaic\Tests\Fixtures\User;

final class CommentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Comment $comment): bool
    {
        return true;
    }

    public function export(User $user): bool
    {
        return false;
    }
}
