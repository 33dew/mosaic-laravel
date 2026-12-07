<?php

use Mosaic\Tests\Fixtures\Post;
use Mosaic\Tests\Fixtures\PostResource;
use Mosaic\Tests\Fixtures\PostStatus;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    actingAs(admin());
});

it('runs a bulk action on the selected records', function (): void {
    $first = post(['status' => PostStatus::Draft]);
    $second = post(['status' => PostStatus::Draft]);
    $untouched = post(['status' => PostStatus::Draft]);

    postJson('/api/posts/actions/publish-posts', ['ids' => [$first->id, $second->id]])
        ->assertOk()
        ->assertExactJson(['data' => ['type' => 'message', 'message' => 'Published 2 posts.']]);

    expect($first->fresh()?->status)->toBe(PostStatus::Published)
        ->and($second->fresh()?->status)->toBe(PostStatus::Published)
        ->and($untouched->fresh()?->status)->toBe(PostStatus::Draft);
});

it('runs a bulk-enabled action on a single record', function (): void {
    $post = post(['status' => PostStatus::Draft]);

    postJson("/api/posts/{$post->id}/actions/publish-posts")->assertOk();

    expect($post->fresh()?->status)->toBe(PostStatus::Published);
});

it('validates and passes action fields', function (): void {
    $post = post();

    postJson("/api/posts/{$post->id}/actions/feature-post", ['fields' => ['boost' => 0]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['fields.note', 'fields.boost']);

    postJson("/api/posts/{$post->id}/actions/feature-post", ['fields' => ['note' => 'Editors pick', 'boost' => 50]])
        ->assertOk()
        ->assertExactJson(['data' => ['type' => 'message', 'message' => 'The action ran successfully.']]);

    $post->refresh();

    expect($post->is_featured)->toBeTrue()
        ->and($post->internal_note)->toBe('Editors pick')
        ->and($post->views)->toBe(50);
});

it('returns 404 for unknown actions and unsupported modes', function (): void {
    $post = post();

    postJson('/api/posts/actions/missing', ['ids' => [$post->id]])->assertNotFound();
    postJson('/api/posts/actions/feature-post', ['ids' => [$post->id]])->assertNotFound();
    postJson("/api/posts/{$post->id}/actions/archive-posts")->assertNotFound();
    postJson('/api/posts/999/actions/feature-post')->assertNotFound();
});

it('validates the selected ids', function (): void {
    postJson('/api/posts/actions/publish-posts', [])->assertJsonValidationErrors(['ids']);
    postJson('/api/posts/actions/publish-posts', ['ids' => [999]])->assertJsonValidationErrors(['ids']);
    postJson('/api/posts/actions/publish-posts', ['ids' => [post(['status' => PostStatus::Archived])->id]])->assertJsonValidationErrors(['ids']);

    config(['mosaic.actions.max_records' => 1]);

    postJson('/api/posts/actions/publish-posts', ['ids' => [post()->id, post()->id]])->assertJsonValidationErrors(['ids']);
});

it('authorizes every record with the update ability by default', function (): void {
    $author = user();
    $own = post(['author_id' => $author->id, 'status' => PostStatus::Draft]);
    $foreign = post(['status' => PostStatus::Draft]);
    actingAs($author);

    postJson('/api/posts/actions/publish-posts', ['ids' => [$own->id, $foreign->id]])->assertForbidden();

    expect($own->fresh()?->status)->toBe(PostStatus::Draft);

    postJson('/api/posts/actions/publish-posts', ['ids' => [$own->id]])->assertOk();
});

it('uses the custom run authorization', function (): void {
    $post = post();

    actingAs(user());
    postJson('/api/posts/actions/archive-posts', ['ids' => [$post->id]])->assertForbidden();

    actingAs(admin());
    postJson('/api/posts/actions/archive-posts', ['ids' => [$post->id]])
        ->assertOk()
        ->assertExactJson(['data' => ['type' => 'danger', 'message' => 'Archived.']]);

    expect(Post::query()->withoutGlobalScopes()->find($post->id)?->status)->toBe(PostStatus::Archived);
});

it('returns download responses and injects dependencies into handle', function (): void {
    $post = post();

    postJson("/api/posts/{$post->id}/actions/download-post")
        ->assertOk()
        ->assertExactJson(['data' => ['type' => 'download', 'url' => "http://localhost/downloads/post-{$post->id}.pdf", 'filename' => 'post.pdf']]);
});

it('hides actions the user cannot see', function (): void {
    auth()->logout();
    config(['mosaic.middleware' => ['api']]);
    config(['mosaic.authorization.require_policy' => false]);

    expect((new PostResource)->findAction(request(), 'download-post'))->toBeNull()
        ->and((new PostResource)->findAction(request(), 'publish-posts'))->not->toBeNull();
});
