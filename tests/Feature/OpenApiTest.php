<?php

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Mosaic\Routing\RouteRegistrar;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

/**
 * @return array<mixed>
 */
function openApi(): array
{
    actingAs(user());

    /** @var TestResponse<Response> $response */
    $response = getJson('/api/mosaic/openapi.json')->assertOk();
    $document = $response->json();

    return is_array($document) ? $document : [];
}

it('serves an openapi 3.1 document behind authentication', function (): void {
    getJson('/api/mosaic/openapi.json')->assertUnauthorized();

    $document = openApi();

    expect($document['openapi'] ?? null)->toBe('3.1.0')
        ->and($document['info'] ?? null)->toBe(['title' => 'Laravel API', 'version' => '1.0.0'])
        ->and($document['servers'] ?? null)->toBe([['url' => 'http://localhost/api']]);
});

it('describes every endpoint of a resource', function (): void {
    $paths = openApi()['paths'] ?? [];

    expect(array_keys(is_array($paths) ? $paths : []))->toContain(
        '/mosaic/health',
        '/mosaic/schema',
        '/posts',
        '/posts/export.csv',
        '/posts/actions/publish-posts',
        '/posts/actions/archive-posts',
        '/posts/{id}',
        '/posts/{id}/restore',
        '/posts/{id}/force',
        '/posts/{id}/actions/feature-post',
        '/posts/{id}/tags',
        '/posts/{id}/comments',
        '/posts/{id}/reactions',
    );
    expect(array_keys(is_array($paths) ? $paths : []))->not->toContain('/posts/{id}/actions/archive-posts', '/posts/actions/feature-post', '/users/{id}/restore', '/notes');

    expect(data_get($paths, '/posts.get.operationId'))->toBe('listPosts')
        ->and(data_get($paths, '/posts.post.operationId'))->toBe('createPost')
        ->and(data_get($paths, '/posts/{id}/tags.put.operationId'))->toBe('syncPostTags')
        ->and(data_get($paths, '/posts/{id}/comments.post'))->toBeNull()
        ->and(data_get($paths, '/posts.post.requestBody.content'))->toHaveKeys(['application/json', 'multipart/form-data'])
        ->and(array_keys(arrayAt($paths, '/users.post.requestBody.content')))->toBe(['application/json'])
        ->and(data_get($paths, '/posts/{id}.patch.responses.422'))->toBe(['$ref' => '#/components/responses/ValidationError']);
});

it('describes record, create and update schemas', function (): void {
    $schemas = data_get(openApi(), 'components.schemas');

    expect(data_get($schemas, 'Post.required'))->toBe(['id', 'title', 'status', 'views', 'rating', 'price', 'is_featured', 'publish_on', 'published_at', 'author', 'cover_path'])
        ->and(data_get($schemas, 'Post.properties.status'))->toBe(['title' => 'Status', 'enum' => ['draft', 'published', 'archived']])
        ->and(data_get($schemas, 'Post.properties.rating'))->toBe(['title' => 'Rating', 'type' => ['number', 'null'], 'minimum' => 0, 'maximum' => 10])
        ->and(data_get($schemas, 'Post.properties.author'))->toBe(['title' => 'Author', 'oneOf' => [['type' => 'integer'], ['$ref' => '#/components/schemas/User']]])
        ->and(data_get($schemas, 'Post.properties.cover_path'))->toBe(['title' => 'Cover', 'oneOf' => [['$ref' => '#/components/schemas/FileValue'], ['type' => 'null']]])
        ->and(data_get($schemas, 'Post.properties.internal_note'))->toBeArray()
        ->and(data_get($schemas, 'Post.properties.tags'))->toBeNull()
        ->and(data_get($schemas, 'Post.properties._abilities'))->toBe(['$ref' => '#/components/schemas/RecordAbilities'])
        ->and(data_get($schemas, 'RecordAbilities.required'))->toBe(['view', 'update', 'delete', 'restore', 'force_delete'])
        ->and(data_get($schemas, 'PostCreate.required'))->toBe(['title', 'author'])
        ->and(data_get($schemas, 'PostCreate.properties.title'))->toBe(['title' => 'Title', 'type' => 'string', 'maxLength' => 200])
        ->and(data_get($schemas, 'PostCreate.properties.author'))->toBe(['title' => 'Author', 'type' => 'integer'])
        ->and(data_get($schemas, 'PostCreate.properties.cover_path'))->toBe(['title' => 'Cover', 'type' => ['string', 'null'], 'format' => 'binary'])
        ->and(data_get($schemas, 'PostCreate.properties.id'))->toBeNull()
        ->and(data_get($schemas, 'PostUpdate.required'))->toBeNull()
        ->and(data_get($schemas, 'Reaction.properties.reactable'))->toBe(['title' => 'Reactable', 'oneOf' => [['$ref' => '#/components/schemas/MorphReference'], ['type' => 'null']]])
        ->and(data_get($schemas, 'ReactionCreate.properties.reactable.properties.type'))->toBe(['enum' => ['posts', 'comments']]);
});

it('describes list parameters, pivots and actions', function (): void {
    $paths = openApi()['paths'] ?? [];
    $parameters = collect(arrayAt($paths, '/posts.get.parameters'))->keyBy('name');
    $export = is_array($paths) ? $paths['/posts/export.csv'] ?? null : null;

    expect($parameters->keys()->all())->toBe(['filter', 'sort', 'include', 'fields', 'abilities', 'page', 'search'])
        ->and(collect(arrayAt($export, 'get.parameters'))->pluck('name')->all())->toBe(['filter', 'sort', 'include', 'fields', 'search'])
        ->and(data_get($parameters->get('filter'), 'schema.properties.trashed'))->toBe(['enum' => ['with', 'only', 'without']])
        ->and(data_get($parameters->get('filter'), 'schema.properties.views.oneOf.1.properties'))->toHaveKeys(['eq', 'gte', 'in', 'null'])
        ->and(data_get($parameters->get('sort'), 'description'))->toContain('Allowed: id, title, views, price, publish_on, published_at, internal_note.')
        ->and(data_get($parameters->get('include'), 'description'))->toBe('Comma separated relations. Allowed: author.');

    expect(data_get($paths, '/posts/{id}/tags.get.responses.200.content.application/json.schema.properties.data.items.allOf.1.properties.pivot.required'))->toBe(['position', 'featured'])
        ->and(data_get($paths, '/posts/{id}/tags.post.requestBody.content.application/json.schema.properties.pivot.properties'))->toHaveKeys(['position', 'featured'])
        ->and(data_get($paths, '/posts/{id}/actions/feature-post.post.requestBody.content.application/json.schema'))->toMatchArray(['required' => ['fields']])
        ->and(data_get($paths, '/posts/actions/archive-posts.post.description'))->toBe('Archive the selected posts?')
        ->and(data_get($paths, '/posts/actions/publish-posts.post.requestBody.content.application/json.schema.required'))->toBe(['ids']);
});

it('describes metrics and the global search', function (): void {
    $document = openApi();
    $paths = arrayAt($document, 'paths');

    expect(data_get($paths, '/posts/metrics/new-posts.get.parameters.0.schema.enum'))->toBe([7, 30])
        ->and(data_get($paths, '/posts/metrics/total-views.get.parameters'))->toBe([])
        ->and(data_get($paths, '/posts/metrics/posts-per-day.get.responses.200.content.application/json.schema.properties.data'))->toBe(['$ref' => '#/components/schemas/MetricTrend'])
        ->and(data_get($paths, '/posts/metrics/admin-only.get.summary'))->toBe('Admin Only')
        ->and(data_get($paths, '/mosaic/search.get.responses.200.content.application/json.schema.properties.data.items'))->toBe(['$ref' => '#/components/schemas/SearchResult'])
        ->and(data_get($document, 'components.schemas.MetricPartition.required'))->toBe(['type', 'range', 'items']);
});

it('can disable the openapi endpoint', function (): void {
    config(['mosaic.openapi.enabled' => false]);
    Route::setRoutes(new RouteCollection);
    app(RouteRegistrar::class)->register();

    expect(Route::has('mosaic.openapi'))->toBeFalse()
        ->and(Route::has('mosaic.schema'))->toBeTrue();
});

it('exports the schema and the specification with artisan', function (): void {
    $directory = sys_get_temp_dir().'/mosaic-'.uniqid();

    expect(Artisan::call('mosaic:schema', ['--output' => "{$directory}/schema.json"]))->toBe(0)
        ->and(Artisan::call('mosaic:openapi', ['--output' => "{$directory}/openapi.json", '--server' => 'https://shop.test/api']))->toBe(0);

    $schema = json_decode(File::get("{$directory}/schema.json"), true);
    $openapi = json_decode(File::get("{$directory}/openapi.json"), true);

    expect(data_get($schema, 'resources.*.key'))->toBe(['posts', 'users', 'notes', 'tags', 'comments', 'reactions'])
        ->and(data_get($schema, 'resources.0.abilities'))->toBeNull()
        ->and(collect(arrayAt($schema, 'resources.0.fields'))->pluck('attribute'))->toContain('internal_note')
        ->and(data_get($openapi, 'servers.0.url'))->toBe('https://shop.test/api');

    File::deleteDirectory($directory);
});
