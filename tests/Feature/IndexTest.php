<?php

use Mosaic\Tests\Fixtures\PostStatus;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    actingAs(user());
});

it('requires authentication', function (): void {
    auth()->logout();

    getJson('/api/posts')->assertUnauthorized();
});

it('lists records with index fields only', function (): void {
    $post = post(['title' => 'Hello', 'excerpt' => 'Short', 'views' => 3, 'rating' => 4.5, 'publish_on' => '2026-03-01', 'published_at' => '2026-03-01 10:15:00']);

    getJson('/api/posts')
        ->assertOk()
        ->assertExactJson([
            'data' => [[
                'id' => $post->id,
                'title' => 'Hello',
                'status' => 'published',
                'views' => 3,
                'rating' => 4.5,
                'price' => null,
                'is_featured' => false,
                'publish_on' => '2026-03-01',
                'published_at' => '2026-03-01T10:15:00Z',
                'author' => $post->author_id,
                'cover_path' => null,
            ]],
            'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 1, 'last_page' => 1, 'from' => 1, 'to' => 1],
            'links' => [
                'first' => url('/api/posts?page%5Bsize%5D=25&page%5Bnumber%5D=1'),
                'prev' => null,
                'next' => null,
                'last' => url('/api/posts?page%5Bsize%5D=25&page%5Bnumber%5D=1'),
            ],
        ]);
});

it('applies the resource query scope', function (): void {
    post(['status' => PostStatus::Archived]);
    $visible = post();

    getJson('/api/posts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $visible->id);
});

it('orders by primary key by default', function (): void {
    $first = post();
    $second = post();

    getJson('/api/posts')->assertJsonPath('data.*.id', [$first->id, $second->id]);
});

it('paginates by page number and size', function (): void {
    $author = user();
    $posts = collect(range(1, 5))->map(fn (): int => post(['author_id' => $author->id])->id);

    $response = getJson('/api/posts?page[size]=2&page[number]=2&sort=-views')->assertOk();

    expect($response->json('data.*.id'))->toBe([$posts[2], $posts[3]])
        ->and($response->json('meta'))->toBe(['current_page' => 2, 'per_page' => 2, 'total' => 5, 'last_page' => 3, 'from' => 3, 'to' => 4])
        ->and(urldecode(jsonString($response, 'links.next')))->toEndWith('/api/posts?page[size]=2&page[number]=3&sort=-views')
        ->and(urldecode(jsonString($response, 'links.prev')))->toContain('page[number]=1');
});

it('paginates with a cursor', function (): void {
    $author = user();
    $posts = collect(range(1, 5))->map(fn (int $i): int => post(['author_id' => $author->id, 'views' => $i % 2])->id);

    $first = getJson('/api/posts?page[size]=2&page[cursor]=&sort=views')->assertOk();

    expect($first->json('data.*.id'))->toBe([$posts[1], $posts[3]])
        ->and($first->json('meta.per_page'))->toBe(2)
        ->and($first->json('meta.prev_cursor'))->toBeNull()
        ->and($first->json('meta'))->not->toHaveKey('total');

    $second = getJson('/api/posts?page[size]=2&sort=views&page[cursor]='.jsonString($first, 'meta.next_cursor'))->assertOk();

    expect($second->json('data.*.id'))->toBe([$posts[0], $posts[2]])
        ->and($second->json('meta.prev_cursor'))->toBeString();

    $third = getJson('/api/posts?page[size]=2&sort=views&page[cursor]='.jsonString($second, 'meta.next_cursor'))->assertOk();

    expect($third->json('data.*.id'))->toBe([$posts[4]])
        ->and($third->json('meta.next_cursor'))->toBeNull()
        ->and($third->json('links.next'))->toBeNull();
});

it('paginates with a cursor in descending order', function (): void {
    $author = user();
    $posts = collect(range(1, 3))->map(fn (): int => post(['author_id' => $author->id])->id);

    $first = getJson('/api/posts?page[size]=2&page[cursor]=&sort=-id')->assertOk();
    $second = getJson('/api/posts?page[size]=2&sort=-id&page[cursor]='.jsonString($first, 'meta.next_cursor'))->assertOk();

    expect($first->json('data.*.id'))->toBe([$posts[2], $posts[1]])
        ->and($second->json('data.*.id'))->toBe([$posts[0]]);
});

it('paginates with a cursor over mixed sort directions', function (): void {
    $author = user();
    $posts = collect([2, 1, 2, 1, 2])->map(fn (int $views): int => post(['author_id' => $author->id, 'views' => $views])->id);

    $first = getJson('/api/posts?page[size]=2&page[cursor]=&sort=-views')->assertOk();
    $second = getJson('/api/posts?page[size]=2&sort=-views&page[cursor]='.jsonString($first, 'meta.next_cursor'))->assertOk();
    $third = getJson('/api/posts?page[size]=2&sort=-views&page[cursor]='.jsonString($second, 'meta.next_cursor'))->assertOk();
    $back = getJson('/api/posts?page[size]=2&sort=-views&page[cursor]='.jsonString($third, 'meta.prev_cursor'))->assertOk();

    expect($first->json('data.*.id'))->toBe([$posts[0], $posts[2]])
        ->and($second->json('data.*.id'))->toBe([$posts[4], $posts[1]])
        ->and($third->json('data.*.id'))->toBe([$posts[3]])
        ->and($back->json('data.*.id'))->toBe([$posts[4], $posts[1]]);
});

it('rejects invalid pagination parameters', function (string $query, string $key): void {
    getJson('/api/posts?'.$query)->assertStatus(400)->assertJsonValidationErrorFor($key, 'errors');
})->with([
    'size too large' => ['page[size]=101', 'page.size'],
    'size zero' => ['page[size]=0', 'page.size'],
    'size not numeric' => ['page[size]=abc', 'page.size'],
    'number zero' => ['page[number]=0', 'page.number'],
    'number with cursor' => ['page[number]=2&page[cursor]=', 'page'],
    'malformed cursor' => ['page[cursor]=not-a-cursor', 'page.cursor'],
    'page not an array' => ['page=2', 'page'],
]);

it('rejects cursor pagination sorted by nullable fields', function (): void {
    getJson('/api/posts?page[cursor]=&sort=publish_on')
        ->assertStatus(400)
        ->assertJsonPath('errors', ['page.cursor' => ['Cursor pagination cannot sort by the nullable field [publish_on].']]);
});

it('rejects a cursor that does not match the sort', function (): void {
    post();
    post();

    $cursor = jsonString(getJson('/api/posts?page[size]=1&page[cursor]=&sort=views'), 'meta.next_cursor');

    getJson('/api/posts?page[size]=1&sort=title&page[cursor]='.$cursor)
        ->assertStatus(400)
        ->assertJsonPath('errors', ['page.cursor' => ['The cursor is invalid.']]);
});

it('uses the configured default page size', function (): void {
    config(['mosaic.pagination.default_size' => 2]);
    post();
    post();
    post();

    getJson('/api/posts')->assertJsonCount(2, 'data')->assertJsonPath('meta.per_page', 2);
});

it('returns 404 for unknown resources', function (): void {
    getJson('/api/missing')->assertNotFound();
});
