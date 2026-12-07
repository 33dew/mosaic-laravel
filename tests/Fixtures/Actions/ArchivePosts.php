<?php

namespace Mosaic\Tests\Fixtures\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Fluent;
use Mosaic\Actions\Action;
use Mosaic\Actions\ActionResponse;
use Mosaic\Tests\Fixtures\Post;
use Mosaic\Tests\Fixtures\PostStatus;

/**
 * @extends Action<Post>
 */
final class ArchivePosts extends Action
{
    /**
     * @param  Fluent<string, mixed>  $fields
     * @param  Collection<int, Post>  $models
     */
    public function handle(Fluent $fields, Collection $models): ActionResponse
    {
        $models->each->update(['status' => PostStatus::Archived]);

        return ActionResponse::danger('Archived.');
    }
}
