<?php

use Illuminate\Support\Facades\Hash;
use Mosaic\Tests\Fixtures\PostStatus;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\patchJson;

it('updates only the given fields', function (): void {
    actingAs(admin());
    $post = post(['title' => 'Old', 'views' => 5]);

    patchJson("/api/posts/{$post->id}", ['title' => 'New'])
        ->assertOk()
        ->assertJsonPath('data.title', 'New')
        ->assertJsonPath('data.views', 5);

    expect($post->fresh()?->title)->toBe('New');
});

it('keeps required fields required when they are present', function (): void {
    actingAs(admin());
    $post = post();

    patchJson("/api/posts/{$post->id}", ['title' => '', 'author' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'author']);
});

it('allows clearing nullable fields', function (): void {
    actingAs(admin());
    $post = post(['rating' => 5, 'publish_on' => '2026-01-01']);

    patchJson("/api/posts/{$post->id}", ['rating' => null, 'publish_on' => null])->assertOk();

    expect($post->fresh()?->rating)->toBeNull()
        ->and($post->fresh()?->publish_on)->toBeNull();
});

it('lets the policy decide per record', function (): void {
    $author = user();
    $own = post(['author_id' => $author->id]);
    $foreign = post();

    actingAs($author);

    patchJson("/api/posts/{$own->id}", ['title' => 'Mine'])->assertOk();
    patchJson("/api/posts/{$foreign->id}", ['title' => 'Theirs'])->assertForbidden();
});

it('returns 404 for records outside the query scope', function (): void {
    actingAs(admin());
    $archived = post(['status' => PostStatus::Archived]);

    patchJson("/api/posts/{$archived->id}", ['title' => 'x'])->assertNotFound();
});

it('ignores unique conflicts with the record itself', function (): void {
    $user = user(['email' => 'me@example.com']);
    actingAs(admin());

    patchJson("/api/users/{$user->id}", ['email' => 'me@example.com'])->assertOk();

    user(['email' => 'other@example.com']);

    patchJson("/api/users/{$user->id}", ['email' => 'other@example.com'])->assertJsonValidationErrors(['email']);
});

it('keeps the password when it is left blank', function (): void {
    $user = user();
    actingAs($user);
    $hash = $user->password;

    patchJson("/api/users/{$user->id}", ['name' => 'Renamed', 'password' => ''])->assertOk();

    expect($user->fresh()?->password)->toBe($hash);

    patchJson("/api/users/{$user->id}", ['password' => 'brand-new-password'])->assertOk();

    expect(Hash::check('brand-new-password', (string) $user->fresh()?->password))->toBeTrue();
});

it('does not write readonly fields', function (): void {
    $user = user();
    actingAs($user);

    patchJson("/api/users/{$user->id}", ['is_admin' => true])->assertOk()->assertJsonPath('data.is_admin', false);

    expect($user->fresh()?->is_admin)->toBeFalse();
});
