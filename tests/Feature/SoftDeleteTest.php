<?php

use Mosaic\Tests\Fixtures\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    actingAs(admin());
});

it('soft deletes records and hides them by default', function (): void {
    $post = post();
    $kept = post();

    deleteJson("/api/posts/{$post->id}")->assertNoContent();

    expect(Post::withTrashed()->find($post->id)?->trashed())->toBeTrue();

    getJson('/api/posts')->assertJsonPath('data.*.id', [$kept->id]);
});

it('filters trashed records', function (): void {
    $trashed = post();
    $trashed->delete();
    $active = post();

    getJson('/api/posts?filter[trashed]=with')->assertJsonPath('data.*.id', [$trashed->id, $active->id]);
    getJson('/api/posts?filter[trashed]=only')->assertJsonPath('data.*.id', [$trashed->id]);
    getJson('/api/posts?filter[trashed]=without')->assertJsonPath('data.*.id', [$active->id]);
});

it('rejects invalid trashed filters and trashed filters on resources without soft deletes', function (): void {
    getJson('/api/posts?filter[trashed]=all')->assertStatus(400)->assertJsonValidationErrorFor('filter.trashed', 'errors');
    getJson('/api/users?filter[trashed]=with')->assertStatus(400)->assertJsonValidationErrorFor('filter.trashed', 'errors');
});

it('shows trashed records', function (): void {
    $post = post();
    $post->delete();

    getJson("/api/posts/{$post->id}")->assertOk()->assertJsonPath('data.id', $post->id);
});

it('restores trashed records', function (): void {
    $post = post();
    $post->delete();

    postJson("/api/posts/{$post->id}/restore")->assertOk()->assertJsonPath('data.id', $post->id);

    expect($post->fresh()?->trashed())->toBeFalse();
});

it('force deletes records', function (): void {
    $post = post();
    $post->delete();

    deleteJson("/api/posts/{$post->id}/force")->assertNoContent();

    expect(Post::withTrashed()->find($post->id))->toBeNull();
});

it('authorizes restoring and force deleting', function (): void {
    $post = post();
    $post->delete();
    actingAs(user());

    postJson("/api/posts/{$post->id}/restore")->assertForbidden();
    deleteJson("/api/posts/{$post->id}/force")->assertForbidden();

    expect(Post::withTrashed()->find($post->id)?->trashed())->toBeTrue();
});

it('does not register restore routes for resources without soft deletes', function (): void {
    $user = user();

    expect(Route::has('mosaic.users.restore'))->toBeFalse()
        ->and(Route::has('mosaic.posts.restore'))->toBeTrue();

    postJson("/api/users/{$user->id}/restore")->assertNotFound();
    deleteJson("/api/users/{$user->id}/force")->assertNotFound();
});
