<?php

namespace Mosaic\Tests\Fixtures\Policies;

use Mosaic\Tests\Fixtures\Post;
use Mosaic\Tests\Fixtures\User;

final class PostPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Post $post): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->is_admin === true;
    }

    public function update(User $user, Post $post): bool
    {
        return $user->is_admin === true || $post->author_id === $user->id;
    }

    public function delete(User $user, Post $post): bool
    {
        return $user->is_admin === true;
    }

    public function restore(User $user, Post $post): bool
    {
        return $user->is_admin === true;
    }

    public function forceDelete(User $user, Post $post): bool
    {
        return $user->is_admin === true;
    }

    public function detachTags(User $user, Post $post): bool
    {
        return $user->is_admin === true;
    }
}
