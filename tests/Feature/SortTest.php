<?php

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    actingAs(user());
});

it('sorts by multiple fields with direction', function (): void {
    $a = post(['title' => 'B', 'views' => 1]);
    $b = post(['title' => 'A', 'views' => 2]);
    $c = post(['title' => 'A', 'views' => 3]);

    getJson('/api/posts?sort=title,-views')->assertOk()->assertJsonPath('data.*.id', [$c->id, $b->id, $a->id]);
    getJson('/api/posts?sort=-title')->assertJsonPath('data.*.id', [$a->id, $b->id, $c->id]);
});

it('rejects sorting by fields that are not sortable or not visible', function (): void {
    getJson('/api/posts?sort=body,-internal_note,author')
        ->assertStatus(400)
        ->assertJsonPath('errors.sort', [
            'Sorting by [body] is not allowed. Allowed: id, title, views, price, publish_on, published_at.',
            'Sorting by [internal_note] is not allowed. Allowed: id, title, views, price, publish_on, published_at.',
            'Sorting by [author] is not allowed. Allowed: id, title, views, price, publish_on, published_at.',
        ]);
});

it('allows admins to sort by admin only fields', function (): void {
    actingAs(admin());

    getJson('/api/posts?sort=internal_note')->assertOk();
});

it('rejects a sort parameter that is not a string', function (): void {
    getJson('/api/posts?sort[]=title')->assertStatus(400)->assertJsonValidationErrorFor('sort', 'errors');
});
