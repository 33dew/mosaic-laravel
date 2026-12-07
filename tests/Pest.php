<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mosaic\Tests\Fixtures\Comment;
use Mosaic\Tests\Fixtures\Post;
use Mosaic\Tests\Fixtures\PostStatus;
use Mosaic\Tests\Fixtures\Tag;
use Mosaic\Tests\Fixtures\User;
use Mosaic\Tests\TenancyTestCase;
use Mosaic\Tests\TestCase;
use Symfony\Component\HttpFoundation\Response;

pest()->extend(TestCase::class)->in('Feature');
pest()->extend(TenancyTestCase::class)->in('Tenancy');

/**
 * @param  array<string, mixed>  $attributes
 */
function user(array $attributes = []): User
{
    return User::query()->create([
        'name' => 'User '.Str::random(6),
        'email' => Str::lower(Str::random(10)).'@example.com',
        'password' => 'secret-password',
        ...$attributes,
    ]);
}

function admin(): User
{
    return user(['is_admin' => true]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function post(array $attributes = []): Post
{
    return Post::query()->create([
        'author_id' => $attributes['author_id'] ?? user()->id,
        'title' => 'Post '.Str::random(6),
        'status' => PostStatus::Published,
        ...$attributes,
    ]);
}

/**
 * @return array<mixed>
 */
function arrayAt(mixed $target, string $key): array
{
    $value = data_get($target, $key);

    return is_array($value) ? $value : [];
}

/**
 * @param  TestResponse<Response>  $response
 */
function jsonString(TestResponse $response, string $key): string
{
    $value = $response->json($key);

    if (! is_string($value)) {
        throw new UnexpectedValueException("[{$key}] is not a string.");
    }

    return $value;
}

/**
 * @param  TestResponse<Response>  $response
 */
function jsonInt(TestResponse $response, string $key): int
{
    $value = $response->json($key);

    if (! is_int($value)) {
        throw new UnexpectedValueException("[{$key}] is not an integer.");
    }

    return $value;
}

function tag(string $name): Tag
{
    return Tag::query()->create(['name' => $name]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function comment(Post $post, array $attributes = []): Comment
{
    return Comment::query()->create(['post_id' => $post->id, 'body' => 'Comment '.Str::random(6), ...$attributes]);
}

/**
 * @param  TestResponse<Response>  $response
 * @return array<mixed>
 */
function schemaResource(TestResponse $response, string $key): array
{
    $resources = $response->json('data.resources');

    foreach (is_array($resources) ? $resources : [] as $resource) {
        if (is_array($resource) && ($resource['key'] ?? null) === $key) {
            return $resource;
        }
    }

    throw new RuntimeException("Resource [{$key}] is missing from the schema.");
}

/**
 * @param  array<mixed>  $resource
 * @return array<mixed>
 */
function schemaField(array $resource, string $attribute): array
{
    foreach (is_array($resource['fields'] ?? null) ? $resource['fields'] : [] as $field) {
        if (is_array($field) && ($field['attribute'] ?? null) === $attribute) {
            return $field;
        }
    }

    throw new RuntimeException("Field [{$attribute}] is missing from the schema.");
}
