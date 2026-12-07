<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Mosaic\Tests\Fixtures\Post;
use Mosaic\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    actingAs(admin());
});

it('creates a record and returns it with a location header', function (): void {
    $author = user();

    $response = postJson('/api/posts', [
        'title' => 'New post',
        'excerpt' => 'Intro',
        'status' => 'published',
        'views' => 7,
        'rating' => 8.5,
        'is_featured' => true,
        'publish_on' => '2026-05-01',
        'published_at' => '2026-05-01T12:30:00+02:00',
        'author' => $author->id,
    ])->assertCreated();

    $post = Post::query()->sole();

    $response->assertHeader('Location', url("/api/posts/{$post->id}"))
        ->assertJsonPath('data', [
            'id' => $post->id,
            'title' => 'New post',
            'excerpt' => 'Intro',
            'body' => null,
            'status' => 'published',
            'views' => 7,
            'rating' => 8.5,
            'price' => null,
            'is_featured' => true,
            'publish_on' => '2026-05-01',
            'published_at' => '2026-05-01T10:30:00Z',
            'author' => $author->id,
            'internal_note' => null,
            'cover_path' => null,
            'attachment_path' => null,
        ]);

    expect($post->author_id)->toBe($author->id)
        ->and($post->getRawOriginal('published_at'))->toBe('2026-05-01 10:30:00');
});

it('applies default values for missing fields', function (): void {
    postJson('/api/posts', ['title' => 'Defaults', 'author' => user()->id])
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.views', 0)
        ->assertJsonPath('data.is_featured', false);
});

it('returns standard validation errors', function (): void {
    postJson('/api/posts', [
        'title' => str_repeat('a', 201),
        'status' => 'deleted',
        'views' => -1,
        'rating' => 'high',
        'is_featured' => 'maybe',
        'publish_on' => '01.05.2026',
        'published_at' => 'not a date',
        'author' => 999,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'status', 'views', 'rating', 'is_featured', 'publish_on', 'published_at', 'author'])
        ->assertJsonPath('errors.title.0', 'The title field must not be greater than 200 characters.');
});

it('requires required fields', function (): void {
    postJson('/api/posts', [])->assertUnprocessable()->assertJsonValidationErrors(['title', 'author']);
});

it('only assigns declared and writable fields', function (): void {
    postJson('/api/posts', [
        'title' => 'Safe',
        'author' => user()->id,
        'id' => 999,
        'created_at' => '2000-01-01',
        'author_id' => 12345,
    ])->assertCreated();

    $post = Post::query()->sole();

    expect($post->id)->not->toBe(999)
        ->and($post->created_at?->year)->not->toBe(2000);
});

it('ignores fields the user cannot see', function (): void {
    actingAs(user());
    Gate::before(fn ($user, string $ability): ?bool => $ability === 'create' ? true : null);

    postJson('/api/posts', ['title' => 'Note', 'author' => user()->id, 'internal_note' => 'sneaky'])->assertCreated();

    expect(Post::query()->sole()->internal_note)->toBeNull();
});

it('authorizes creation', function (): void {
    actingAs(user());

    postJson('/api/posts', ['title' => 'Nope', 'author' => user()->id])->assertForbidden();

    expect(Post::query()->count())->toBe(0);
});

it('hashes passwords and enforces unique emails', function (): void {
    user(['email' => 'taken@example.com']);

    postJson('/api/users', ['name' => 'Ann', 'email' => 'taken@example.com', 'password' => 'short'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);

    $response = postJson('/api/users', ['name' => 'Ann', 'email' => 'ann@example.com', 'password' => 'long-enough', 'is_admin' => true])
        ->assertCreated()
        ->assertJsonMissingPath('data.password');

    $user = User::query()->findOrFail(jsonInt($response, 'data.id'));

    expect(Hash::check('long-enough', $user->password))->toBeTrue()
        ->and($user->is_admin)->toBeTrue();
});

it('requires the password when creating a user', function (): void {
    postJson('/api/users', ['name' => 'Ann', 'email' => 'ann@example.com'])->assertJsonValidationErrors(['password']);
});
