<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Mosaic\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    actingAs(user());
});

it('includes belongs to relations as nested records', function (): void {
    $author = user(['name' => 'Ada']);
    $post = post(['author_id' => $author->id]);

    getJson('/api/posts?include=author')
        ->assertOk()
        ->assertJsonPath('data.0.id', $post->id)
        ->assertJsonPath('data.0.author', ['id' => $author->id, 'name' => 'Ada', 'is_admin' => false]);
});

it('includes relations on a single record', function (): void {
    $post = post();

    getJson("/api/posts/{$post->id}?include=author")
        ->assertOk()
        ->assertJsonPath('data.author.id', $post->author_id);
});

it('loads included relations without n+1 queries', function (): void {
    foreach (range(1, 10) as $i) {
        post();
    }

    DB::enableQueryLog();

    getJson('/api/posts?include=author')->assertOk()->assertJsonCount(10, 'data');

    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (mixed $sql): bool => is_string($sql));

    expect($queries)->toHaveCount(3);
});

it('applies the related resource scope to included records', function (): void {
    $post = post(['author_id' => user(['email' => 'gone@banned.test'])->id]);

    getJson("/api/posts/{$post->id}?include=author")->assertOk()->assertJsonPath('data.author', null);
});

it('rejects includes that are not relations', function (): void {
    getJson('/api/posts?include=title,comments')
        ->assertStatus(400)
        ->assertJsonPath('errors.include', [
            'Including [title] is not allowed. Allowed: author.',
            'Including [comments] is not allowed. Allowed: author.',
        ]);
});

it('requires permission to view the included resource', function (): void {
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && ($arguments[0] ?? null) === User::class ? false : null);

    post();

    getJson('/api/posts?include=author')->assertForbidden();
});

it('selects fields of the resource and included resources', function (): void {
    $post = post(['title' => 'Hi']);

    getJson('/api/posts?fields[posts]=title&fields[users]=name&include=author')
        ->assertOk()
        ->assertJsonPath('data', [[
            'id' => $post->id,
            'title' => 'Hi',
            'author' => ['id' => $post->author_id, 'name' => $post->author()->value('name')],
        ]]);
});

it('accepts a plain field list for the main resource', function (): void {
    $post = post();

    getJson("/api/posts/{$post->id}?fields=title")->assertExactJson(['data' => ['id' => $post->id, 'title' => $post->title]]);
});

it('rejects unknown fields and resources in the field selection', function (): void {
    getJson('/api/posts?fields[posts]=title,secret&fields[users]=name')
        ->assertStatus(400)
        ->assertJsonValidationErrors(['fields.posts', 'fields.users'], 'errors');
});
