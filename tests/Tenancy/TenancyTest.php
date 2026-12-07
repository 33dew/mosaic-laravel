<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Mosaic\Mosaic;
use Mosaic\Tenancy\Tenancy;
use Mosaic\Tests\Fixtures\Post;
use Mosaic\Tests\Fixtures\PostResource;
use Mosaic\Tests\Fixtures\Team;
use Mosaic\Tests\Fixtures\User;
use Mosaic\Validation\ExistsInResource;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

function team(string $slug): Team
{
    return Team::query()->create(['slug' => $slug]);
}

function member(Team $team, bool $admin = true): User
{
    return user(['team_id' => $team->id, 'is_admin' => $admin]);
}

/**
 * @return array{acme: Team, globex: Team, member: User, ours: Post, theirs: Post}
 */
function tenants(): array
{
    $acme = team('acme');
    $globex = team('globex');
    $member = member($acme);

    return [
        'acme' => $acme,
        'globex' => $globex,
        'member' => $member,
        'ours' => post(['team_id' => $acme->id, 'title' => 'Ours', 'author_id' => $member->id]),
        'theirs' => post(['team_id' => $globex->id, 'title' => 'Theirs']),
    ];
}

it('serves resources under the tenant route parameter and keeps health global', function (): void {
    $t = tenants();
    actingAs($t['member']);

    getJson('/api/mosaic/health')->assertOk();
    getJson('/api/posts')->assertNotFound();
    getJson('/api/acme/posts')->assertOk()->assertJsonPath('data.*.title', ['Ours']);
    getJson('/api/acme/mosaic/schema')->assertOk();
});

it('rejects unknown tenants and tenants the user cannot view', function (): void {
    $t = tenants();
    actingAs($t['member']);

    getJson('/api/initech/posts')->assertNotFound();
    getJson('/api/globex/posts')->assertForbidden();
});

it('hides records of other tenants from every record endpoint', function (): void {
    $t = tenants();
    actingAs($t['member']);
    $id = $t['theirs']->id;

    getJson("/api/acme/posts/{$id}")->assertNotFound();
    patchJson("/api/acme/posts/{$id}", ['title' => 'Hijacked'])->assertNotFound();
    deleteJson("/api/acme/posts/{$id}")->assertNotFound();
    postJson('/api/acme/posts/actions/publish-posts', ['ids' => [$id]])->assertUnprocessable();

    expect($t['theirs']->fresh()?->title)->toBe('Theirs');
});

it('assigns the tenant to created records and links them under the tenant', function (): void {
    $t = tenants();
    actingAs($t['member']);

    $response = postJson('/api/acme/posts', ['title' => 'Fresh', 'author' => $t['member']->id, 'team_id' => $t['globex']->id])->assertCreated();
    $id = jsonInt($response, 'data.id');

    $response->assertHeader('Location', url("/api/acme/posts/{$id}"));
    expect(Post::query()->findOrFail($id)->team_id)->toBe($t['acme']->id);
});

it('scopes resources through a relation when they override the tenant scope', function (): void {
    $t = tenants();
    actingAs($t['member']);
    comment($t['ours'], ['body' => 'Visible', 'approved' => true]);
    comment($t['theirs'], ['body' => 'Hidden', 'approved' => true]);

    getJson('/api/acme/comments')->assertOk()->assertJsonPath('data.*.body', ['Visible']);
    getJson("/api/acme/posts/{$t['ours']->id}/comments")->assertOk()->assertJsonCount(1, 'data');
});

it('scopes search, metrics and filters', function (): void {
    $t = tenants();
    actingAs($t['member']);

    $posts = fn (string $term): array => collect(arrayAt(getJson("/api/acme/mosaic/search?search={$term}")->assertOk()->json(), 'data'))
        ->where('resource', 'posts')
        ->pluck('title')
        ->all();

    expect($posts('Ou'))->toBe(['Ours'])
        ->and($posts('Their'))->toBe([]);

    getJson('/api/acme/posts/metrics/new-posts')->assertOk()->assertJsonPath('data.value', 1);
    $foreign = comment($t['theirs'], ['approved' => true]);
    getJson("/api/acme/posts?filter[comments]={$foreign->id}")->assertOk()->assertJsonCount(0, 'data');
    getJson("/api/acme/posts?filter[id]={$t['theirs']->id}")->assertOk()->assertJsonCount(0, 'data');
});

it('validates related keys against the scoped resource query', function (): void {
    $t = tenants();
    $request = Request::create('/api/acme/posts');
    app(Tenancy::class)->set($request, $t['acme']);
    app()->instance('request', $request);

    $rule = new ExistsInResource(new PostResource, 'id');

    expect(Validator::make(['post' => $t['ours']->id], ['post' => [$rule]])->passes())->toBeTrue()
        ->and(Validator::make(['post' => $t['theirs']->id], ['post' => [$rule]])->passes())->toBeFalse()
        ->and(Validator::make(['post' => ['x']], ['post' => [$rule]])->passes())->toBeFalse()
        ->and(Mosaic::tenant($request)?->is($t['acme']))->toBeTrue();
});

it('resolves tenants with a custom resolver', function (): void {
    $t = tenants();
    Mosaic::resolveTenantUsing(fn (Request $request): ?Team => Team::query()->where('slug', $request->header('X-Team'))->first());

    $request = Request::create('/');
    $request->headers->set('X-Team', 'globex');

    expect(app(Tenancy::class)->resolve($request)?->is($t['globex']))->toBeTrue();
});

it('describes the tenant as a server variable in OpenAPI', function (): void {
    $t = tenants();
    actingAs($t['member']);

    getJson('/api/acme/mosaic/openapi.json')
        ->assertOk()
        ->assertJsonPath('servers.0.url', url('/api').'/{team}')
        ->assertJsonPath('servers.0.variables.team.default', 'acme')
        ->assertJsonPath('paths./mosaic/health.servers.0.url', url('/api'));
});
