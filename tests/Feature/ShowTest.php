<?php

use Illuminate\Support\Facades\Gate;
use Mosaic\Tests\Fixtures\PostStatus;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    actingAs(user());
});

it('shows a record with detail fields', function (): void {
    $post = post(['excerpt' => 'Short', 'body' => '# Body']);

    getJson("/api/posts/{$post->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $post->id)
        ->assertJsonPath('data.excerpt', 'Short')
        ->assertJsonPath('data.body', '# Body')
        ->assertJsonMissingPath('data.internal_note');
});

it('shows admin only fields to admins', function (): void {
    actingAs(admin());
    $post = post(['internal_note' => 'psst']);

    getJson("/api/posts/{$post->id}")->assertJsonPath('data.internal_note', 'psst');
});

it('returns 404 for missing records and records outside the query scope', function (): void {
    $archived = post(['status' => PostStatus::Archived]);

    getJson('/api/posts/999')->assertNotFound();
    getJson("/api/posts/{$archived->id}")->assertNotFound();
});

it('authorizes viewing the record', function (): void {
    Gate::before(fn ($user, string $ability): ?bool => $ability === 'view' ? false : null);

    getJson('/api/posts/'.post()->id)->assertForbidden();
});

it('authorizes before validating query parameters', function (): void {
    Gate::before(fn ($user, string $ability): ?bool => $ability === 'view' ? false : null);

    getJson('/api/posts/'.post()->id.'?include=title')->assertForbidden();
});

it('validates query parameters', function (): void {
    getJson('/api/posts/'.post()->id.'?include=title')->assertStatus(400);
});
