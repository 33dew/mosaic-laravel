<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mosaic\Tests\Fixtures\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post as postRequest;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local', ['serve' => true]);
    actingAs(admin());
});

function cover(): string
{
    $path = Post::query()->sole()->cover_path;

    return is_string($path) ? $path : '';
}

it('uploads files with multipart requests', function (): void {
    $response = postRequest('/api/posts', [
        'title' => 'With cover',
        'author' => user()->id,
        'cover_path' => UploadedFile::fake()->image('cover.jpg', 20, 20),
        'attachment_path' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertCreated();

    $post = Post::query()->sole();

    expect($post->cover_path)->toStartWith('covers/');
    Storage::disk('public')->assertExists(cover());
    Storage::disk('local')->assertExists((string) $post->attachment_path);

    $response->assertJsonPath('data.cover_path', ['path' => cover(), 'url' => Storage::disk('public')->url(cover())]);
    expect($response->json('data.attachment_path.url'))->toContain('expiration=');
});

it('replaces and removes files', function (): void {
    postRequest('/api/posts', ['title' => 'x', 'author' => user()->id, 'cover_path' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertCreated();
    $id = Post::query()->sole()->id;
    $old = cover();

    postRequest("/api/posts/{$id}", ['_method' => 'PATCH', 'cover_path' => UploadedFile::fake()->image('b.jpg')], ['Accept' => 'application/json'])->assertOk();

    Storage::disk('public')->assertMissing($old);
    Storage::disk('public')->assertExists(cover());
    $current = cover();

    patchJson("/api/posts/{$id}", ['cover_path' => null])->assertOk()->assertJsonPath('data.cover_path', null);

    Storage::disk('public')->assertMissing($current);
});

it('validates uploaded files and ignores plain paths', function (): void {
    $post = post(['cover_path' => 'covers/existing.jpg']);

    postRequest("/api/posts/{$post->id}", ['_method' => 'PATCH', 'cover_path' => UploadedFile::fake()->create('doc.pdf', 10)], ['Accept' => 'application/json'])
        ->assertJsonValidationErrors(['cover_path']);
    postRequest("/api/posts/{$post->id}", ['_method' => 'PATCH', 'cover_path' => UploadedFile::fake()->image('huge.jpg')->size(2048)], ['Accept' => 'application/json'])
        ->assertJsonValidationErrors(['cover_path']);
    patchJson("/api/posts/{$post->id}", ['cover_path' => '../../etc/passwd'])->assertJsonValidationErrors(['cover_path']);

    expect($post->fresh()?->cover_path)->toBe('covers/existing.jpg');
});

it('keeps files on soft delete and removes them on force delete', function (): void {
    postRequest('/api/posts', ['title' => 'x', 'author' => user()->id, 'cover_path' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertCreated();
    $id = Post::query()->sole()->id;
    $path = cover();

    deleteJson("/api/posts/{$id}")->assertNoContent();
    Storage::disk('public')->assertExists($path);

    deleteJson("/api/posts/{$id}/force")->assertNoContent();
    Storage::disk('public')->assertMissing($path);
});

it('filters by file presence', function (): void {
    $with = post(['cover_path' => 'covers/a.jpg']);
    $without = post();

    getJson('/api/posts?filter[cover_path][null]=false')->assertJsonPath('data.*.id', [$with->id]);
    getJson('/api/posts?filter[cover_path][null]=true')->assertJsonPath('data.*.id', [$without->id]);
    getJson('/api/posts?filter[cover_path]=a.jpg')->assertStatus(400);
});
