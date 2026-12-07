<?php

use Mosaic\Tests\Fixtures\Note;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    actingAs(admin());
});

it('denies every endpoint of a model without a policy', function (): void {
    $note = Note::query()->create(['body' => 'Hi']);

    getJson('/api/notes')->assertForbidden();
    getJson("/api/notes/{$note->id}")->assertForbidden();
    postJson('/api/notes', ['body' => 'x'])->assertForbidden();
    patchJson("/api/notes/{$note->id}", ['body' => 'x'])->assertForbidden();
    deleteJson("/api/notes/{$note->id}")->assertForbidden();
});

it('allows models without a policy when policies are optional', function (): void {
    config(['mosaic.authorization.require_policy' => false]);

    $id = jsonInt(postJson('/api/notes', ['body' => 'Hi'])->assertCreated(), 'data.id');

    getJson('/api/notes')->assertOk()->assertJsonCount(1, 'data');
    patchJson("/api/notes/{$id}", ['body' => 'Changed'])->assertOk()->assertJsonPath('data.body', 'Changed');
    deleteJson("/api/notes/{$id}")->assertNoContent();
});

it('checks authorization before validating query parameters', function (): void {
    getJson('/api/notes?sort=nope')->assertForbidden();
});
