<?php

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

it('omits record abilities unless they are requested', function (): void {
    actingAs(admin());
    $post = post();

    getJson('/api/posts')->assertOk()->assertJsonMissingPath('data.0._abilities');
    getJson("/api/posts/{$post->id}")->assertOk()->assertJsonMissingPath('data._abilities');
    getJson('/api/posts?abilities=0')->assertOk()->assertJsonMissingPath('data.0._abilities');
});

it('returns the abilities of each listed record for the current user', function (): void {
    $author = user();
    $own = post(['author_id' => $author->id]);
    $foreign = post();
    actingAs($author);

    getJson('/api/posts?abilities=1&sort=id')
        ->assertOk()
        ->assertJsonPath('data.0.id', $own->id)
        ->assertJsonPath('data.0._abilities', ['view' => true, 'update' => true, 'delete' => false, 'restore' => false, 'force_delete' => false])
        ->assertJsonPath('data.1.id', $foreign->id)
        ->assertJsonPath('data.1._abilities', ['view' => true, 'update' => false, 'delete' => false, 'restore' => false, 'force_delete' => false]);
});

it('returns abilities with a single record and after writes', function (): void {
    actingAs(admin());
    $post = post();

    getJson("/api/posts/{$post->id}?abilities=true")
        ->assertOk()
        ->assertJsonPath('data._abilities', ['view' => true, 'update' => true, 'delete' => true, 'restore' => false, 'force_delete' => true]);

    patchJson("/api/posts/{$post->id}?abilities=1", ['title' => 'Changed'])
        ->assertOk()
        ->assertJsonPath('data._abilities.update', true);

    postJson('/api/posts?abilities=1', ['title' => 'New', 'status' => 'published', 'author' => user()->id])
        ->assertCreated()
        ->assertJsonPath('data._abilities.delete', true);
});

it('offers restore instead of update and delete for trashed records', function (): void {
    actingAs(admin());
    $post = post();
    $post->delete();

    getJson("/api/posts/{$post->id}?abilities=1")
        ->assertOk()
        ->assertJsonPath('data._abilities', ['view' => true, 'update' => false, 'delete' => false, 'restore' => true, 'force_delete' => true]);
});

it('never offers restore or force delete on resources without soft deletes', function (): void {
    $admin = admin();
    actingAs($admin);

    getJson("/api/users/{$admin->id}?abilities=1")
        ->assertOk()
        ->assertJsonPath('data._abilities.restore', false)
        ->assertJsonPath('data._abilities.force_delete', false);
});

it('returns abilities of related records but not of included ones', function (): void {
    actingAs(admin());
    $post = post();
    $post->tags()->attach(tag('php'));

    getJson("/api/posts/{$post->id}/tags?abilities=1")
        ->assertOk()
        ->assertJsonPath('data.0._abilities.view', true)
        ->assertJsonPath('data.0._abilities.update', false);

    getJson("/api/posts/{$post->id}?abilities=1&include=author")
        ->assertOk()
        ->assertJsonPath('data._abilities.view', true)
        ->assertJsonMissingPath('data.author._abilities');
});

it('rejects invalid abilities values', function (): void {
    actingAs(admin());
    $post = post();

    getJson('/api/posts?abilities=yes')->assertStatus(400)->assertJsonValidationErrorFor('abilities', 'errors');
    getJson("/api/posts/{$post->id}?abilities[]=1")->assertStatus(400)->assertJsonValidationErrorFor('abilities', 'errors');
});

it('checks authorization before the abilities parameter', function (): void {
    actingAs(user());
    $post = post();

    postJson('/api/posts?abilities=yes', ['title' => 'x'])->assertForbidden();
    getJson("/api/posts/{$post->id}?abilities=1")->assertOk();
});
