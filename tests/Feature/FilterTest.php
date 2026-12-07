<?php

use Mosaic\Tests\Fixtures\PostStatus;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    actingAs(admin());
});

/**
 * @return list<int>
 */
function filteredIds(string $query): array
{
    $ids = getJson('/api/posts?'.$query)->assertOk()->json('data.*.id');

    return is_array($ids) ? array_values(array_map(fn (mixed $id): int => is_int($id) ? $id : 0, $ids)) : [];
}

it('filters text fields', function (): void {
    $hello = post(['title' => 'Hello world']);
    $other = post(['title' => 'Other']);
    $third = post(['title' => 'Third']);

    expect(filteredIds('filter[title]=Hello world'))->toBe([$hello->id])
        ->and(filteredIds('filter[title][neq]=Other'))->toBe([$hello->id, $third->id])
        ->and(filteredIds('filter[title]=Other,Third'))->toBe([$other->id, $third->id])
        ->and(filteredIds('filter[title][nin]=Other,Third'))->toBe([$hello->id])
        ->and(filteredIds('filter[title][like]=wor'))->toBe([$hello->id]);
});

it('escapes wildcards in like filters', function (): void {
    $percent = post(['title' => '100% done']);
    post(['title' => '1000 done']);

    expect(filteredIds('filter[title][like]='.urlencode('100%')))->toBe([$percent->id])
        ->and(filteredIds('filter[title][like]=_'))->toBe([]);
});

it('filters numbers with comparison operators', function (): void {
    $low = post(['views' => 5, 'rating' => 2.5]);
    $mid = post(['views' => 10, 'rating' => 7]);
    $high = post(['views' => 20]);

    expect(filteredIds('filter[views]=10'))->toBe([$mid->id])
        ->and(filteredIds('filter[views][gt]=5'))->toBe([$mid->id, $high->id])
        ->and(filteredIds('filter[views][gte]=10&filter[views][lt]=20'))->toBe([$mid->id])
        ->and(filteredIds('filter[views][lte]=10'))->toBe([$low->id, $mid->id])
        ->and(filteredIds('filter[views][in]=5,20'))->toBe([$low->id, $high->id])
        ->and(filteredIds('filter[rating][gte]=2.5'))->toBe([$low->id, $mid->id])
        ->and(filteredIds('filter[rating][null]=true'))->toBe([$high->id])
        ->and(filteredIds('filter[rating][null]=false'))->toBe([$low->id, $mid->id]);
});

it('filters booleans', function (): void {
    $featured = post(['is_featured' => true]);
    $regular = post(['is_featured' => false]);

    expect(filteredIds('filter[is_featured]=true'))->toBe([$featured->id])
        ->and(filteredIds('filter[is_featured]=0'))->toBe([$regular->id]);
});

it('filters enums', function (): void {
    $draft = post(['status' => PostStatus::Draft]);
    $published = post(['status' => PostStatus::Published]);

    expect(filteredIds('filter[status]=draft'))->toBe([$draft->id])
        ->and(filteredIds('filter[status][neq]=draft'))->toBe([$published->id])
        ->and(filteredIds('filter[status]=draft,published'))->toBe([$draft->id, $published->id]);
});

it('filters dates and date times', function (): void {
    $early = post(['publish_on' => '2026-01-10', 'published_at' => '2026-01-10 08:00:00']);
    $late = post(['publish_on' => '2026-02-10', 'published_at' => '2026-02-10 20:00:00']);
    $none = post();

    expect(filteredIds('filter[publish_on]=2026-01-10'))->toBe([$early->id])
        ->and(filteredIds('filter[publish_on][gte]=2026-02-01'))->toBe([$late->id])
        ->and(filteredIds('filter[publish_on][null]=1'))->toBe([$none->id])
        ->and(filteredIds('filter[published_at][gt]='.urlencode('2026-01-10T08:00:00Z')))->toBe([$late->id])
        ->and(filteredIds('filter[published_at][lte]='.urlencode('2026-01-10T09:00:00+01:00')))->toBe([$early->id]);
});

it('filters belongs to relations by key', function (): void {
    $author = user();
    $mine = post(['author_id' => $author->id]);
    $theirs = post();

    expect(filteredIds("filter[author]={$author->id}"))->toBe([$mine->id])
        ->and(filteredIds("filter[author][neq]={$author->id}"))->toBe([$theirs->id])
        ->and(filteredIds("filter[author]={$author->id},{$theirs->author_id}"))->toBe([$mine->id, $theirs->id]);
});

it('filters by id', function (): void {
    $first = post();
    $second = post();

    expect(filteredIds("filter[id][gt]={$first->id}"))->toBe([$second->id]);
});

it('rejects filters that are not declared or not visible', function (): void {
    actingAs(user());

    getJson('/api/posts?filter[body]=x&filter[internal_note]=y')
        ->assertStatus(400)
        ->assertJsonValidationErrors(['filter.body', 'filter.internal_note'], 'errors');
});

it('rejects invalid operators and values', function (string $query, string $key): void {
    getJson('/api/posts?'.$query)->assertStatus(400)->assertJsonValidationErrorFor($key, 'errors');
})->with([
    'unknown operator' => ['filter[views][between]=1', 'filter.views'],
    'operator not allowed for type' => ['filter[status][gt]=draft', 'filter.status'],
    'not a number' => ['filter[views]=many', 'filter.views'],
    'not an integer' => ['filter[views]=1.5', 'filter.views'],
    'invalid enum value' => ['filter[status]=deleted', 'filter.status'],
    'invalid boolean' => ['filter[is_featured]=maybe', 'filter.is_featured'],
    'invalid date' => ['filter[publish_on]=2026-02-30', 'filter.publish_on'],
    'invalid date time' => ['filter[published_at]=yesterday-ish', 'filter.published_at'],
    'invalid null flag' => ['filter[rating][null]=sometimes', 'filter.rating'],
    'nested array value' => ['filter[views][in][]=1', 'filter.views'],
    'empty list' => ['filter[views][in]=,', 'filter.views'],
    'filter not an array' => ['filter=views', 'filter'],
]);

it('lists allowed filters in the error message', function (): void {
    actingAs(user());

    $response = getJson('/api/posts?filter[body]=x')
        ->assertStatus(400)
        ->assertJsonPath('message', 'The query parameters are invalid.');

    expect($response->json('errors'))->toBe(['filter.body' => ['Filtering by [body] is not allowed. Allowed: id, title, status, views, rating, price, is_featured, publish_on, published_at, author, cover_path, tags, comments.']]);
});
