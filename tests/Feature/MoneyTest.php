<?php

use Mosaic\Fields\Money;
use Mosaic\Tests\Fixtures\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    actingAs(admin());
});

it('stores and returns amounts in minor units', function (): void {
    postJson('/api/posts', ['title' => 'Priced', 'status' => 'draft', 'author' => user()->id, 'price' => 12_999])
        ->assertCreated()
        ->assertJsonPath('data.price', 12_999);

    $post = Post::query()->sole();

    expect($post->getAttribute('price'))->toBe(12_999);

    patchJson("/api/posts/{$post->id}", ['price' => 0])->assertOk()->assertJsonPath('data.price', 0);
    patchJson("/api/posts/{$post->id}", ['price' => null])->assertOk()->assertJsonPath('data.price', null);
    getJson("/api/posts/{$post->id}")->assertJsonPath('data.price', null);
});

it('validates amounts as non negative integers', function (mixed $price): void {
    postJson('/api/posts', ['title' => 'Priced', 'status' => 'draft', 'author' => user()->id, 'price' => $price])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('price');
})->with([[12.5], ['12,99'], [-1], ['abc']]);

it('filters and sorts by amount in minor units', function (): void {
    $cheap = post(['price' => 500]);
    $middle = post(['price' => 2_500]);
    $expensive = post(['price' => 10_000]);

    getJson('/api/posts?filter[price][gte]=1000&sort=price')->assertOk()->assertJsonPath('data.*.id', [$middle->id, $expensive->id]);
    getJson('/api/posts?filter[price][lt]=2500')->assertOk()->assertJsonPath('data.*.id', [$cheap->id]);
    getJson('/api/posts?sort=-price')->assertOk()->assertJsonPath('data.*.id', [$expensive->id, $middle->id, $cheap->id]);
});

it('rejects filter values that are not whole minor units', function (): void {
    getJson('/api/posts?filter[price][gte]=10.50')
        ->assertStatus(400)
        ->assertJsonValidationErrors(['filter.price' => 'Expected an integer.'], 'errors');
});

it('exports amounts without decimal places', function (): void {
    $post = post(['price' => 1_500]);

    expect(Money::make('price')->decimals(0)->exportValue($post))->toBe('1500')
        ->and(Money::make('price')->decimals(3)->exportValue($post))->toBe('1.500');
});

it('describes the currency in the schema and the openapi document', function (): void {
    $field = schemaField(schemaResource(getJson('/api/mosaic/schema'), 'posts'), 'price');

    expect($field)->toMatchArray([
        'type' => 'money',
        'meta' => ['currency' => 'EUR', 'decimals' => 2],
        'filters' => ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'in', 'nin', 'null'],
        'sortable' => true,
    ])->and(data_get($field, 'rules.creation'))->toBe(['nullable', 'integer', 'min:0']);

    $schema = getJson('/api/mosaic/openapi.json')->json('components.schemas.PostCreate.properties.price');

    expect($schema)->toMatchArray([
        'type' => ['integer', 'null'],
        'minimum' => 0,
        'description' => 'Amount in minor units of EUR (2 decimal places).',
    ]);
});

it('rejects invalid currency codes and decimal places', function (callable $configure): void {
    $configure(Money::make('price'));
})->with([
    'lowercase currency' => [fn (Money $field) => $field->currency('eur')],
    'long currency' => [fn (Money $field) => $field->currency('EURO')],
    'negative decimals' => [fn (Money $field) => $field->decimals(-1)],
    'too many decimals' => [fn (Money $field) => $field->decimals(5)],
])->throws(InvalidArgumentException::class);
