<?php

use Mosaic\MosaicServiceProvider;
use Mosaic\ResourceRegistry;
use Mosaic\Tests\Fixtures\CommentResource;
use Mosaic\Tests\Fixtures\NoteResource;
use Mosaic\Tests\Fixtures\PostResource;
use Mosaic\Tests\Fixtures\ReactionResource;
use Mosaic\Tests\Fixtures\TagResource;
use Mosaic\Tests\Fixtures\UserResource;

use function Pest\Laravel\getJson;

it('registers the service provider and merges the config', function (): void {
    expect(app()->getProvider(MosaicServiceProvider::class))->toBeInstanceOf(MosaicServiceProvider::class)
        ->and(config('mosaic.prefix'))->toBe('api')
        ->and(config('mosaic.pagination.max_size'))->toBe(100)
        ->and(config('mosaic.authorization.require_policy'))->toBeTrue();
});

it('registers configured resources by uri key', function (): void {
    expect(app(ResourceRegistry::class)->all())->toBe([
        'posts' => PostResource::class,
        'users' => UserResource::class,
        'notes' => NoteResource::class,
        'tags' => TagResource::class,
        'comments' => CommentResource::class,
        'reactions' => ReactionResource::class,
    ]);
});

it('registers named routes for every resource', function (): void {
    expect(route('mosaic.posts.index'))->toEndWith('/api/posts')
        ->and(route('mosaic.posts.show', ['id' => 5]))->toEndWith('/api/posts/5')
        ->and(route('mosaic.schema'))->toEndWith('/api/mosaic/schema');
});

it('responds on the public health route', function (): void {
    getJson('/api/mosaic/health')
        ->assertOk()
        ->assertExactJson(['data' => ['status' => 'ok']]);
});
