<?php

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    actingAs(user());
});

it('searches searchable fields and relations', function (): void {
    $byTitle = post(['title' => 'Laravel tips']);
    $byExcerpt = post(['excerpt' => 'All about laravel']);
    $byAuthor = post(['author_id' => user(['name' => 'Taylor Laravelson'])->id]);
    post(['title' => 'Unrelated', 'body' => 'laravel in body is not searchable']);

    getJson('/api/posts?search=LARAVEL')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$byTitle->id, $byExcerpt->id, $byAuthor->id]);
});

it('applies the related resource scope when searching through relations', function (): void {
    post(['author_id' => user(['name' => 'Scoped Person', 'email' => 'scoped@banned.test'])->id]);
    $visible = post(['author_id' => user(['name' => 'Scoped Visible'])->id]);

    getJson('/api/posts?search=scoped')->assertJsonPath('data.*.id', [$visible->id]);
});

it('combines search with filters', function (): void {
    $match = post(['title' => 'Laravel', 'views' => 10]);
    post(['title' => 'Laravel', 'views' => 1]);

    getJson('/api/posts?search=laravel&filter[views][gte]=5')->assertJsonPath('data.*.id', [$match->id]);
});

it('ignores an empty search term', function (): void {
    post();

    getJson('/api/posts?search=%20')->assertOk()->assertJsonCount(1, 'data');
});

it('treats wildcards in the term literally', function (): void {
    post(['title' => 'Plain']);

    getJson('/api/posts?search=%25')->assertOk()->assertJsonCount(0, 'data');
});

it('does not search fields hidden from the user', function (): void {
    post(['author_id' => user(['email' => 'secret@hidden.test'])->id]);

    getJson('/api/users?search=hidden.test')->assertOk()->assertJsonCount(0, 'data');

    actingAs(admin());

    getJson('/api/users?search=hidden.test')->assertOk()->assertJsonCount(1, 'data');
});

it('rejects terms that are too long', function (): void {
    getJson('/api/posts?search='.str_repeat('a', 101))
        ->assertStatus(400)
        ->assertJsonValidationErrorFor('search', 'errors');
});

it('rejects search on resources without searchable fields', function (): void {
    config(['mosaic.authorization.require_policy' => false]);

    getJson('/api/notes?search=x')->assertStatus(400)->assertJsonPath('errors.search', ['This resource is not searchable.']);
});
