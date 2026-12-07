<?php

use Illuminate\Support\Carbon;
use Mosaic\Metrics\Trend;
use Mosaic\Metrics\Value;
use Mosaic\Tests\Fixtures\PostResource;
use Mosaic\Tests\Fixtures\PostStatus;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\travelTo;

beforeEach(function (): void {
    travelTo(Carbon::parse('2026-06-15 12:00:00'));
});

it('aggregates values over the whole table', function (): void {
    actingAs(user());
    post(['views' => 10]);
    post(['views' => 32]);

    getJson('/api/posts/metrics/total-views')
        ->assertOk()
        ->assertExactJson(['data' => ['type' => 'value', 'range' => null, 'value' => 42, 'previous' => null]]);
});

it('compares a value with the previous period of the same length', function (): void {
    actingAs(user());
    post(['created_at' => '2026-06-14 10:00:00']);
    post(['created_at' => '2026-06-10 10:00:00']);
    post(['created_at' => '2026-06-05 10:00:00']);
    post(['created_at' => '2026-05-01 10:00:00']);

    getJson('/api/posts/metrics/new-posts')
        ->assertOk()
        ->assertJsonPath('data.range', 7)
        ->assertJsonPath('data.value', 2)
        ->assertJsonPath('data.previous', 1);

    getJson('/api/posts/metrics/new-posts?range=30')
        ->assertOk()
        ->assertJsonPath('data.value', 3)
        ->assertJsonPath('data.previous', 1);
});

it('averages and rounds values', function (): void {
    actingAs(user());
    post(['rating' => 7]);
    post(['rating' => 8.5]);
    post(['rating' => 9]);

    getJson('/api/posts/metrics/average-rating')->assertOk()->assertJsonPath('data.value', 8.17);
});

it('builds a zero filled daily trend', function (): void {
    actingAs(user());
    post(['created_at' => '2026-06-15 08:00:00']);
    post(['created_at' => '2026-06-15 09:00:00']);
    post(['created_at' => '2026-06-12 09:00:00']);
    post(['created_at' => '2026-06-01 09:00:00']);

    $response = getJson('/api/posts/metrics/posts-per-day')->assertOk()
        ->assertJsonPath('data.type', 'trend')
        ->assertJsonPath('data.value', 3)
        ->assertJsonCount(7, 'data.series')
        ->assertJsonPath('data.series.0', ['date' => '2026-06-09', 'value' => 0]);

    expect($response->json('data.series.3'))->toBe(['date' => '2026-06-12', 'value' => 1])
        ->and($response->json('data.series.6'))->toBe(['date' => '2026-06-15', 'value' => 2]);
});

it('partitions records with enum labels', function (): void {
    actingAs(user());
    post(['status' => PostStatus::Published]);
    post(['status' => PostStatus::Published]);
    post(['status' => PostStatus::Draft]);

    getJson('/api/posts/metrics/posts-by-status')
        ->assertOk()
        ->assertJsonPath('data.items', [
            ['key' => 'published', 'label' => 'Published', 'value' => 2],
            ['key' => 'draft', 'label' => 'Draft', 'value' => 1],
        ]);
});

it('applies the resource scope and the metric query', function (): void {
    actingAs(user());
    post(['is_featured' => true]);
    post(['is_featured' => true, 'status' => PostStatus::Archived]);
    post(['is_featured' => false]);

    getJson('/api/posts/metrics/featured')->assertOk()->assertJsonPath('data.value', 1);
});

it('authorizes metrics with the resource policy and canSee', function (): void {
    getJson('/api/posts/metrics/total-views')->assertUnauthorized();

    actingAs(user());
    getJson('/api/notes/metrics/anything')->assertForbidden();
    getJson('/api/posts/metrics/admin-only')->assertNotFound();
    getJson('/api/posts/metrics/unknown')->assertNotFound();

    actingAs(admin());
    getJson('/api/posts/metrics/admin-only')->assertOk();
});

it('rejects ranges the metric does not offer', function (): void {
    actingAs(user());

    getJson('/api/posts/metrics/new-posts?range=14')->assertStatus(400)->assertJsonValidationErrorFor('range', 'errors');
    getJson('/api/posts/metrics/new-posts?range=abc')->assertStatus(400)->assertJsonValidationErrorFor('range', 'errors');
    getJson('/api/posts/metrics/total-views?range=7')->assertStatus(400)->assertJsonValidationErrorFor('range', 'errors');
});

it('describes metrics in the schema', function (): void {
    actingAs(user());

    $metrics = arrayAt(collect(arrayAt(getJson('/api/mosaic/schema')->assertOk()->json(), 'data.resources'))->firstWhere('key', 'posts'), 'metrics');

    expect(collect($metrics)->pluck('key')->all())->toBe(['total-views', 'new-posts', 'average-rating', 'posts-per-day', 'posts-by-status', 'featured'])
        ->and($metrics[1])->toBe([
            'key' => 'new-posts',
            'name' => 'New Posts',
            'type' => 'value',
            'ranges' => [7, 30],
            'default_range' => 7,
            'format' => null,
            'prefix' => null,
            'suffix' => null,
            'dashboard' => true,
            'conditional' => false,
        ])
        ->and(data_get($metrics, '2.suffix'))->toBe(' / 10');
});

it('divides every value of a result', function (): void {
    $request = request();
    $query = fn () => (new PostResource)->newQuery($request);
    $value = Value::make('revenue')->sum('views')->divideBy(100);
    $trend = Trend::make('daily')->sum('views')->dateColumn('created_at')->ranges([2])->divideBy(100);

    post(['views' => 1250, 'created_at' => '2026-06-15 08:00:00']);
    post(['views' => 101, 'created_at' => '2026-06-14 08:00:00']);

    expect($value->resolve($query(), null, $request))->toBe(['type' => 'value', 'range' => null, 'value' => 13.51, 'previous' => null])
        ->and($trend->resolve($query(), 2, $request)['series'])->toBe([
            ['date' => '2026-06-14', 'value' => 1.01],
            ['date' => '2026-06-15', 'value' => 12.5],
        ]);
});

it('validates metric definitions', function (): void {
    expect(fn () => Value::make('x')->ranges([0]))->toThrow(InvalidArgumentException::class);
    expect(fn () => Value::make('x')->divideBy(0))->toThrow(InvalidArgumentException::class);
    expect(Value::make('orders_total')->key)->toBe('orders-total');
    expect(Trend::make('x')->dateColumn('created_at')->availableRanges())->toBe([30, 90, 365]);
});
