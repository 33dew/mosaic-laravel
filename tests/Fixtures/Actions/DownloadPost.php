<?php

namespace Mosaic\Tests\Fixtures\Actions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Fluent;
use Mosaic\Actions\Action;
use Mosaic\Actions\ActionResponse;
use Mosaic\Tests\Fixtures\Post;

/**
 * @extends Action<Post>
 */
final class DownloadPost extends Action
{
    /**
     * @param  Fluent<string, mixed>  $fields
     * @param  Collection<int, Post>  $models
     */
    public function handle(Fluent $fields, Collection $models, ?Repository $config = null): ActionResponse
    {
        $id = $models->firstOrFail()->getKey();
        $app = $config?->get('app.url');

        return ActionResponse::download((is_string($app) ? $app : '').'/downloads/post-'.(is_scalar($id) ? (string) $id : '').'.pdf', 'post.pdf');
    }
}
