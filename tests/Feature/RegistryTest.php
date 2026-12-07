<?php

use Mosaic\Mosaic;
use Mosaic\Resource;
use Mosaic\ResourceRegistry;
use Mosaic\Tests\Fixtures\Note;
use Mosaic\Tests\Fixtures\PostResource;
use Mosaic\Tests\Fixtures\UserResource;

it('rejects classes that do not extend Resource', function (): void {
    app(ResourceRegistry::class)->register(stdClass::class); // @phpstan-ignore argument.type (invalid class on purpose)
})->throws(InvalidArgumentException::class, 'must extend');

it('rejects the reserved mosaic uri key', function (): void {
    $resource = new class extends Resource
    {
        public static string $model = Note::class;

        public static function uriKey(): string
        {
            return 'mosaic';
        }

        public function fields(): array
        {
            return [];
        }
    };

    app(ResourceRegistry::class)->register($resource::class);
})->throws(InvalidArgumentException::class, 'reserved');

it('rejects two resources with the same uri key', function (): void {
    $resource = new class extends Resource
    {
        public static string $model = Note::class;

        public static function uriKey(): string
        {
            return 'posts';
        }

        public function fields(): array
        {
            return [];
        }
    };

    app(ResourceRegistry::class)->register($resource::class);
})->throws(InvalidArgumentException::class, 'share the uri key');

it('discovers resources in a directory', function (): void {
    $registry = new ResourceRegistry(app());

    $registry->discover(dirname(__DIR__).'/Fixtures', 'Mosaic\\Tests\\Fixtures');

    expect($registry->all())->toHaveKeys(['posts', 'users', 'notes'])
        ->and($registry->resolve('posts'))->toBeInstanceOf(PostResource::class)
        ->and($registry->resolve('missing'))->toBeNull();
});

it('discovers resources in the order of their file paths', function (): void {
    $registry = new ResourceRegistry(app());

    $registry->discover(dirname(__DIR__).'/Fixtures', 'Mosaic\\Tests\\Fixtures');

    expect(array_keys($registry->all()))->toBe(['comments', 'notes', 'posts', 'reactions', 'tags', 'users']);
});

it('registers resources through the Mosaic facade', function (): void {
    $registry = app(ResourceRegistry::class);

    Mosaic::resources([UserResource::class]);
    Mosaic::resourcesIn(dirname(__DIR__).'/Fixtures', 'Mosaic\\Tests\\Fixtures');

    expect($registry->find('users'))->toBe(UserResource::class);
});

it('derives uri keys and labels from the class name', function (): void {
    expect(PostResource::uriKey())->toBe('posts')
        ->and(PostResource::label())->toBe('Posts')
        ->and(PostResource::singularLabel())->toBe('Post');
});
