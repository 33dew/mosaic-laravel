<?php

use Mosaic\Tests\Fixtures\PostResource;
use Mosaic\Tests\Fixtures\PostStatus;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

it('searches every searchable resource the user can list', function (): void {
    actingAs(user(['name' => 'Laravel Fan']));
    $post = post(['title' => 'Learning Laravel']);
    post(['title' => 'Old Laravel', 'status' => PostStatus::Archived]);
    post(['title' => 'Something else']);

    $response = getJson('/api/mosaic/search?search=laravel')->assertOk();

    expect(collect(arrayAt($response->json(), 'data'))->where('resource', 'posts')->values()->all())->toBe([
        ['resource' => 'posts', 'id' => $post->id, 'title' => 'Learning Laravel'],
    ]);
});

it('limits results per resource', function (): void {
    config(['mosaic.search.global_limit' => 2]);
    actingAs(user());
    foreach (range(1, 4) as $number) {
        post(['title' => "Mosaic {$number}"]);
    }

    getJson('/api/mosaic/search?search=mosaic')->assertOk()->assertJsonCount(2, 'data');
});

it('skips resources that opt out of the global search', function (): void {
    actingAs(user());
    post(['title' => 'Hidden from search']);
    PostResource::$globallySearchable = false;

    try {
        getJson('/api/mosaic/search?search=hidden')->assertOk()->assertJsonCount(0, 'data');
    } finally {
        PostResource::$globallySearchable = true;
    }
});

it('returns nothing for an empty term and rejects invalid terms', function (): void {
    actingAs(user());

    getJson('/api/mosaic/search')->assertOk()->assertExactJson(['data' => []]);
    getJson('/api/mosaic/search?search=%20')->assertOk()->assertExactJson(['data' => []]);
    getJson('/api/mosaic/search?search[]=x')->assertStatus(400)->assertJsonValidationErrorFor('search', 'errors');
    getJson('/api/mosaic/search?search='.str_repeat('a', 101))->assertStatus(400)->assertJsonValidationErrorFor('search', 'errors');
});

it('requires authentication', function (): void {
    getJson('/api/mosaic/search?search=x')->assertUnauthorized();
});

it('marks globally searchable resources in the schema', function (): void {
    actingAs(user());

    $flag = fn (): mixed => data_get(collect(arrayAt(getJson('/api/mosaic/schema')->json(), 'data.resources'))->firstWhere('key', 'posts'), 'globally_searchable');

    expect($flag())->toBeTrue();

    PostResource::$globallySearchable = false;

    try {
        expect($flag())->toBeFalse();
    } finally {
        PostResource::$globallySearchable = true;
    }
});
