<?php

use Mosaic\Tests\Fixtures\PostStatus;
use Mosaic\Tests\Fixtures\Reaction;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    actingAs(user());
});

it('creates a record pointing at one of the allowed types', function (): void {
    $post = post();

    postJson('/api/reactions', ['reactable' => ['type' => 'posts', 'id' => $post->id], 'emoji' => '👍'])
        ->assertCreated()
        ->assertJsonPath('data.reactable', ['type' => 'posts', 'id' => $post->id]);

    $reaction = Reaction::query()->sole();

    expect($reaction->reactable_type)->toBe($post->getMorphClass())
        ->and($reaction->reactable_id)->toBe($post->id);
});

it('changes the target type', function (): void {
    $post = post();
    $comment = comment($post);
    $reaction = Reaction::query()->create(['reactable_type' => $post->getMorphClass(), 'reactable_id' => $post->id, 'emoji' => '👍']);

    patchJson("/api/reactions/{$reaction->id}", ['reactable' => ['type' => 'comments', 'id' => $comment->id]])
        ->assertOk()
        ->assertJsonPath('data.reactable', ['type' => 'comments', 'id' => $comment->id]);
});

it('rejects unknown types, missing ids and records outside the target scope', function (array $reactable): void {
    postJson('/api/reactions', ['reactable' => $reactable, 'emoji' => '👍'])->assertJsonValidationErrors(['reactable']);
})->with([
    'unknown type' => [['type' => 'users', 'id' => 1]],
    'missing id' => [['type' => 'posts']],
    'missing record' => [['type' => 'posts', 'id' => 999]],
    'not an object' => [['posts', 1]],
]);

it('rejects targets hidden by the target resource scope', function (): void {
    $archived = post(['status' => PostStatus::Archived]);

    postJson('/api/reactions', ['reactable' => ['type' => 'posts', 'id' => $archived->id], 'emoji' => '👍'])->assertJsonValidationErrors(['reactable']);
});

it('reports types that are not mapped to a resource', function (): void {
    $user = user();
    $reaction = Reaction::query()->create(['reactable_type' => $user->getMorphClass(), 'reactable_id' => $user->id, 'emoji' => '👍']);

    getJson("/api/reactions/{$reaction->id}")->assertJsonPath('data.reactable', ['type' => null, 'id' => $user->id]);
});
