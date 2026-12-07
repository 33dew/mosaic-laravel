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
final class PublishPosts extends Action
{
    /**
     * @param  Fluent<string, mixed>  $fields
     * @param  Collection<int, Post>  $models
     */
    public function handle(Fluent $fields, Collection $models): ActionResponse
    {
        foreach ($models as $model) {
            $model->update(['status' => PostStatus::Published, 'published_at' => now()]);
        }

        return ActionResponse::message("Published {$models->count()} posts.");
    }
}
