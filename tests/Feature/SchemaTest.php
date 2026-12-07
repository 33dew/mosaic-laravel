<?php

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

it('requires authentication', function (): void {
    getJson('/api/mosaic/schema')->assertUnauthorized();
});

it('lists resources the user may view', function (): void {
    actingAs(user());

    expect(getJson('/api/mosaic/schema')->assertOk()->json('data.resources.*.key'))
        ->toBe(['posts', 'users', 'tags', 'comments', 'reactions']);
});

it('describes a resource', function (): void {
    actingAs(user());

    $posts = schemaResource(getJson('/api/mosaic/schema'), 'posts');

    expect($posts)->toMatchArray([
        'key' => 'posts',
        'type_name' => 'Post',
        'label' => 'Posts',
        'singular_label' => 'Post',
        'title' => 'title',
        'key_type' => 'integer',
        'default_sort' => null,
        'per_page' => 25,
        'soft_deletes' => true,
        'searchable' => true,
        'abilities' => ['view_any' => true, 'create' => false, 'export' => true],
    ]);
});

it('describes fields with rules, filters and visibility', function (): void {
    actingAs(user());

    $posts = schemaResource(getJson('/api/mosaic/schema'), 'posts');

    expect(schemaField($posts, 'title'))->toBe([
        'attribute' => 'title',
        'type' => 'text',
        'label' => 'Title',
        'required' => true,
        'nullable' => false,
        'readonly' => false,
        'conditional' => false,
        'sortable' => true,
        'searchable' => true,
        'filters' => ['eq', 'neq', 'in', 'nin', 'null', 'like'],
        'visibility' => ['index' => true, 'detail' => true, 'creation' => true, 'update' => true],
        'rules' => [
            'creation' => ['required', 'string', 'max:200'],
            'update' => ['sometimes', 'required', 'string', 'max:200'],
        ],
    ]);

    expect(schemaField($posts, 'id'))->toMatchArray(['type' => 'id', 'readonly' => true, 'visibility' => ['index' => true, 'detail' => true, 'creation' => false, 'update' => false]])
        ->and(schemaField($posts, 'body'))->toMatchArray(['nullable' => true, 'filters' => [], 'visibility' => ['index' => false, 'detail' => true, 'creation' => true, 'update' => true]])
        ->and(schemaField($posts, 'views'))->toMatchArray(['type' => 'integer', 'required' => false, 'default' => 0, 'rules' => ['creation' => ['sometimes', 'integer', 'min:0'], 'update' => ['sometimes', 'integer', 'min:0']]])
        ->and(schemaField($posts, 'attachment_path'))->toMatchArray(['type' => 'file', 'label' => 'Attachment', 'rules' => ['creation' => ['nullable', 'file', 'extensions:pdf,txt', 'mimes:pdf,txt'], 'update' => ['sometimes', 'nullable', 'file', 'extensions:pdf,txt', 'mimes:pdf,txt']]]);
});

it('describes enum options, relations and morph types', function (): void {
    actingAs(user());

    $schema = getJson('/api/mosaic/schema');
    $posts = schemaResource($schema, 'posts');

    expect(schemaField($posts, 'status'))->toMatchArray([
        'type' => 'enum',
        'default' => 'draft',
        'options' => [
            ['value' => 'draft', 'label' => 'Draft'],
            ['value' => 'published', 'label' => 'Published'],
            ['value' => 'archived', 'label' => 'Archived (hidden)'],
        ],
        'rules' => ['creation' => ['required', 'enum'], 'update' => ['sometimes', 'required', 'enum']],
    ])
        ->and(schemaField($posts, 'author'))->toMatchArray(['type' => 'belongsTo', 'resource' => 'users', 'rules' => ['creation' => ['required', 'exists'], 'update' => ['sometimes', 'required', 'exists']]])
        ->and(schemaField($posts, 'comments'))->toMatchArray(['type' => 'hasMany', 'resource' => 'comments', 'readonly' => true, 'filters' => ['eq', 'in', 'nin', 'null']])
        ->and(schemaField(schemaResource($schema, 'reactions'), 'reactable'))->toMatchArray(['type' => 'morphTo', 'types' => ['posts', 'comments']]);

    $tags = schemaField($posts, 'tags');

    expect($tags['pivot_fields'] ?? null)->toBeArray()->toHaveCount(2)
        ->and(schemaField(['fields' => $tags['pivot_fields'] ?? []], 'position'))->toMatchArray(['type' => 'integer', 'nullable' => true]);
});

it('never reveals table names from unique and exists rules', function (): void {
    actingAs(user());

    $json = (string) json_encode(getJson('/api/mosaic/schema')->json());

    expect($json)->not->toContain('unique:');
    expect($json)->not->toContain('exists:');
});

it('describes the actions visible to the user', function (): void {
    actingAs(user());

    $actions = schemaResource(getJson('/api/mosaic/schema'), 'posts')['actions'] ?? [];

    expect(is_array($actions) ? array_column($actions, 'key') : [])->toBe(['publish-posts', 'feature-post', 'archive-posts', 'download-post'])
        ->and(is_array($actions) ? $actions[2] : null)->toMatchArray(['bulk' => true, 'single' => false, 'confirmation' => 'Archive the selected posts?', 'conditional' => false, 'fields' => []])
        ->and(is_array($actions) ? $actions[3] : null)->toMatchArray(['conditional' => true]);

    $feature = is_array($actions) && is_array($actions[1]) ? $actions[1] : [];

    expect($feature)->toMatchArray(['name' => 'Feature post', 'bulk' => false, 'single' => true, 'confirmation' => null])
        ->and(array_column(is_array($feature['fields'] ?? null) ? $feature['fields'] : [], 'attribute'))->toBe(['note', 'boost']);
});

it('applies field visibility and abilities of the current user', function (): void {
    actingAs(user());
    $userSchema = getJson('/api/mosaic/schema');

    actingAs(admin());
    $adminSchema = getJson('/api/mosaic/schema');

    $userFields = schemaResource($userSchema, 'posts')['fields'] ?? [];

    expect(array_column(is_array($userFields) ? $userFields : [], 'attribute'))->not->toContain('internal_note');
    expect(schemaField(schemaResource($adminSchema, 'posts'), 'internal_note'))->toMatchArray(['conditional' => true])
        ->and(schemaResource($adminSchema, 'posts')['abilities'] ?? null)->toBe(['view_any' => true, 'create' => true, 'export' => true])
        ->and(schemaResource($userSchema, 'comments')['abilities'] ?? null)->toBe(['view_any' => true, 'create' => false, 'export' => false]);
});
