<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Mosaic\Fields\HasMany;
use Mosaic\Tests\Fixtures\Comment;
use Mosaic\Tests\Fixtures\CommentResource;
use Mosaic\Tests\Fixtures\Reaction;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    actingAs(user());
});

it('lists has many records of the parent with the related resource fields', function (): void {
    $post = post();
    $first = comment($post, ['body' => 'First']);
    $second = comment($post, ['body' => 'Second']);
    comment(post());

    getJson("/api/posts/{$post->id}/comments")
        ->assertOk()
        ->assertJsonPath('data', [
            ['id' => $first->id, 'post' => $post->id, 'body' => 'First', 'approved' => true],
            ['id' => $second->id, 'post' => $post->id, 'body' => 'Second', 'approved' => true],
        ])
        ->assertJsonPath('meta.total', 2);
});

it('applies filters, search, sorting, pagination and the related scope', function (): void {
    $post = post();
    comment($post, ['body' => 'Apple']);
    $banana = comment($post, ['body' => 'Banana']);
    $cherry = comment($post, ['body' => 'Cherry pie']);
    comment($post, ['body' => 'Hidden pie', 'approved' => false]);

    getJson("/api/posts/{$post->id}/comments?search=pie")->assertJsonPath('data.*.id', [$cherry->id]);
    getJson("/api/posts/{$post->id}/comments?sort=-body&page[size]=2")
        ->assertJsonPath('data.*.id', [$cherry->id, $banana->id])
        ->assertJsonPath('meta.total', 3);
    getJson("/api/posts/{$post->id}/comments?page[cursor]=&page[size]=2")->assertJsonCount(2, 'data')->assertJsonPath('meta.prev_cursor', null);
});

it('lists belongs to many records with pivot values', function (): void {
    $post = post();
    $php = tag('php');
    $laravel = tag('laravel');
    $post->tags()->attach($php->id, ['position' => 2, 'featured' => true]);
    $post->tags()->attach($laravel->id, ['position' => 1]);
    $post->tags()->attach(tag('secret')->id);

    getJson("/api/posts/{$post->id}/tags?sort=name")
        ->assertOk()
        ->assertJsonPath('data', [
            ['id' => $laravel->id, 'name' => 'laravel', 'pivot' => ['position' => 1, 'featured' => false]],
            ['id' => $php->id, 'name' => 'php', 'pivot' => ['position' => 2, 'featured' => true]],
        ]);
});

it('lists morph many records', function (): void {
    $post = post();
    $reaction = Reaction::query()->create(['reactable_type' => $post->getMorphClass(), 'reactable_id' => $post->id, 'emoji' => '🎉']);

    getJson("/api/posts/{$post->id}/reactions")
        ->assertOk()
        ->assertJsonPath('data', [['id' => $reaction->id, 'reactable' => ['type' => 'posts', 'id' => $post->id], 'emoji' => '🎉']]);
});

it('includes relations of the related records without n+1 queries', function (): void {
    $post = post();
    foreach (range(1, 5) as $i) {
        comment($post);
    }

    DB::enableQueryLog();
    getJson("/api/posts/{$post->id}/comments?include=post")->assertOk()->assertJsonPath('data.0.post.id', $post->id);

    expect(DB::getQueryLog())->toHaveCount(4);
});

it('returns 404 for unknown, hidden or to-one relations and missing parents', function (): void {
    $post = post();

    getJson("/api/posts/{$post->id}/unknown")->assertNotFound();
    getJson("/api/posts/{$post->id}/author")->assertNotFound();
    getJson('/api/posts/999/comments')->assertNotFound();
});

it('authorizes the parent and the related resource', function (): void {
    $post = post();

    Gate::before(fn ($user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && ($arguments[0] ?? null) === Comment::class ? false : null);

    getJson("/api/posts/{$post->id}/comments")->assertForbidden();
});

it('rejects invalid query parameters for the related resource', function (): void {
    getJson('/api/posts/'.post()->id.'/comments?sort=title')
        ->assertStatus(400)
        ->assertJsonPath('errors.sort', ['Sorting by [title] is not allowed. Allowed: id, body.']);
});

it('filters by to-many relations', function (): void {
    $php = tag('php');
    $withPhp = post();
    $withPhp->tags()->attach($php);
    $withoutTags = post();
    $withComment = post();
    comment($withComment);

    expect(getJson("/api/posts?filter[tags]={$php->id}")->json('data.*.id'))->toBe([$withPhp->id])
        ->and(getJson("/api/posts?filter[tags][nin]={$php->id}")->json('data.*.id'))->toBe([$withoutTags->id, $withComment->id])
        ->and(getJson('/api/posts?filter[tags][null]=false')->json('data.*.id'))->toBe([$withPhp->id])
        ->and(getJson('/api/posts?filter[comments][null]=true')->json('data.*.id'))->toBe([$withPhp->id, $withoutTags->id]);
});

it('does not expose to-many relations in record payloads', function (): void {
    $post = post();

    getJson("/api/posts/{$post->id}")->assertJsonMissingPath('data.tags')->assertJsonMissingPath('data.comments');
});

it('rejects relation names reserved for routes', function (string $name): void {
    HasMany::make($name, CommentResource::class);
})->throws(InvalidArgumentException::class)->with(['actions', 'restore', 'force']);
