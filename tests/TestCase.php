<?php

namespace Mosaic\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Mosaic\MosaicServiceProvider;
use Mosaic\Tests\Fixtures\Comment;
use Mosaic\Tests\Fixtures\CommentResource;
use Mosaic\Tests\Fixtures\NoteResource;
use Mosaic\Tests\Fixtures\Policies\CommentPolicy;
use Mosaic\Tests\Fixtures\Policies\PostPolicy;
use Mosaic\Tests\Fixtures\Policies\ReactionPolicy;
use Mosaic\Tests\Fixtures\Policies\TagPolicy;
use Mosaic\Tests\Fixtures\Policies\UserPolicy;
use Mosaic\Tests\Fixtures\Post;
use Mosaic\Tests\Fixtures\PostResource;
use Mosaic\Tests\Fixtures\Reaction;
use Mosaic\Tests\Fixtures\ReactionResource;
use Mosaic\Tests\Fixtures\Tag;
use Mosaic\Tests\Fixtures\TagResource;
use Mosaic\Tests\Fixtures\User;
use Mosaic\Tests\Fixtures\UserResource;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Model::preventLazyLoading();
        Gate::policy(Post::class, PostPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Tag::class, TagPolicy::class);
        Gate::policy(Comment::class, CommentPolicy::class);
        Gate::policy(Reaction::class, ReactionPolicy::class);
    }

    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [MosaicServiceProvider::class];
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('mosaic.middleware', ['api', 'auth']);
        $app['config']->set('mosaic.resources', [
            PostResource::class,
            UserResource::class,
            NoteResource::class,
            TagResource::class,
            CommentResource::class,
            ReactionResource::class,
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
    }
}
