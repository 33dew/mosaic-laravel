<?php

use Illuminate\Support\Facades\DB;
use Mosaic\Tests\Fixtures\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/**
 * @return array<int, array{position: mixed, featured: mixed}>
 */
function pivots(Post $post): array
{
    $rows = [];

    foreach (DB::table('post_tag')->where('post_id', $post->id)->get() as $row) {
        if (is_int($row->tag_id)) {
            $rows[$row->tag_id] = ['position' => $row->position, 'featured' => (bool) $row->featured];
        }
    }

    ksort($rows);

    return $rows;
}

beforeEach(function (): void {
    actingAs(admin());
});

it('attaches records with pivot values', function (): void {
    $post = post();
    $php = tag('php');
    $laravel = tag('laravel');

    postJson("/api/posts/{$post->id}/tags", ['ids' => [$php->id, $laravel->id], 'pivot' => ['position' => 3, 'featured' => true]])
        ->assertOk()
        ->assertExactJson(['data' => ['attached' => [$php->id, $laravel->id], 'detached' => [], 'updated' => []]]);

    expect(pivots($post))->toBe([
        $php->id => ['position' => 3, 'featured' => true],
        $laravel->id => ['position' => 3, 'featured' => true],
    ]);
});

it('updates pivot values instead of duplicating attached records', function (): void {
    $post = post();
    $php = tag('php');
    $post->tags()->attach($php, ['position' => 1]);

    postJson("/api/posts/{$post->id}/tags", ['ids' => [$php->id], 'pivot' => ['position' => 5]])
        ->assertOk()
        ->assertJsonPath('data.updated', [$php->id]);

    expect(pivots($post))->toBe([$php->id => ['position' => 5, 'featured' => false]]);
});

it('validates ids and pivot values', function (): void {
    $post = post();
    $secret = tag('secret');

    postJson("/api/posts/{$post->id}/tags", [])->assertJsonValidationErrors(['ids']);
    postJson("/api/posts/{$post->id}/tags", ['ids' => [tag('php')->id], 'pivot' => ['position' => 0]])->assertJsonValidationErrors(['pivot.position']);
    postJson("/api/posts/{$post->id}/tags", ['ids' => [999, $secret->id]])
        ->assertJsonValidationErrors(['ids'])
        ->assertJsonPath('errors.ids.0', "Some of the selected records do not exist: 999, {$secret->id}.");
    postJson("/api/posts/{$post->id}/tags", ['ids' => [['nested']]])->assertJsonValidationErrors(['ids.0']);

    expect($post->tags()->count())->toBe(0);
});

it('detaches records', function (): void {
    $post = post();
    $php = tag('php');
    $laravel = tag('laravel');
    $post->tags()->attach([$php->id, $laravel->id]);

    deleteJson("/api/posts/{$post->id}/tags", ['ids' => [$php->id]])
        ->assertOk()
        ->assertExactJson(['data' => ['attached' => [], 'detached' => [$php->id], 'updated' => []]]);

    expect(array_keys(pivots($post)))->toBe([$laravel->id]);
});

it('syncs only records visible through the related scope', function (): void {
    $post = post();
    $php = tag('php');
    $laravel = tag('laravel');
    $vue = tag('vue');
    $secret = tag('secret');
    $post->tags()->attach([$php->id, $laravel->id, $secret->id]);

    putJson("/api/posts/{$post->id}/tags", ['ids' => [$laravel->id, $vue->id], 'pivot' => ['position' => 1]])
        ->assertOk()
        ->assertExactJson(['data' => ['attached' => [$vue->id], 'detached' => [$php->id], 'updated' => [$laravel->id]]]);

    expect(array_keys(pivots($post)))->toBe([$laravel->id, $vue->id, $secret->id]);

    putJson("/api/posts/{$post->id}/tags", ['ids' => []])->assertOk()->assertJsonPath('data.detached', [$laravel->id, $vue->id]);

    expect(array_keys(pivots($post)))->toBe([$secret->id]);
});

it('falls back to the update ability and honours specific policy methods', function (): void {
    $author = user();
    $post = post(['author_id' => $author->id]);
    $php = tag('php');
    actingAs($author);

    postJson("/api/posts/{$post->id}/tags", ['ids' => [$php->id]])->assertOk();
    deleteJson("/api/posts/{$post->id}/tags", ['ids' => [$php->id]])->assertForbidden();
    putJson("/api/posts/{$post->id}/tags", ['ids' => []])->assertForbidden();

    actingAs(user());

    postJson("/api/posts/{$post->id}/tags", ['ids' => [$php->id]])->assertForbidden();
});

it('only supports pivot operations on belongs to many relations', function (): void {
    $post = post();

    postJson("/api/posts/{$post->id}/comments", ['ids' => [1]])->assertNotFound();
    putJson("/api/posts/{$post->id}/reactions", ['ids' => [1]])->assertNotFound();
});
