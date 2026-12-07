<?php

use Mosaic\Tests\Fixtures\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;

it('deletes a record', function (): void {
    actingAs(admin());
    $post = post();

    deleteJson("/api/posts/{$post->id}")->assertNoContent();

    expect(Post::query()->count())->toBe(0);
});

it('authorizes deletion', function (): void {
    actingAs(user());
    $post = post();

    deleteJson("/api/posts/{$post->id}")->assertForbidden();

    expect(Post::query()->count())->toBe(1);
});

it('denies abilities missing from the policy', function (): void {
    $user = user();
    actingAs(admin());

    deleteJson("/api/users/{$user->id}")->assertForbidden();
});

it('returns 404 for missing records', function (): void {
    actingAs(admin());

    deleteJson('/api/posts/999')->assertNotFound();
});
