<?php

use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * @param  TestResponse<Response>  $response
 * @return list<list<string>>
 */
function csvRows(TestResponse $response): array
{
    $rows = [];

    foreach (array_filter(explode("\n", (string) $response->streamedContent())) as $line) {
        $rows[] = array_map(fn (?string $value): string => (string) $value, str_getcsv($line, ',', '"', ''));
    }

    return $rows;
}

beforeEach(function (): void {
    actingAs(user());
});

it('streams a csv with the index fields, filters and sorting', function (): void {
    $author = user(['name' => 'Ada']);
    post(['title' => 'Beta', 'views' => 1, 'author_id' => $author->id]);
    post(['title' => 'Alpha', 'views' => 2, 'author_id' => $author->id, 'published_at' => '2026-01-02 03:04:05']);
    post(['title' => 'Hidden', 'views' => 0]);

    $response = get('/api/posts/export.csv?filter[views][gte]=1&sort=title&include=author&fields[posts]=title,views,published_at,author')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    expect($response->headers->get('Content-Disposition'))->toMatch('/attachment; filename="posts-\d{4}-\d{2}-\d{2}-\d{6}\.csv"/')
        ->and(csvRows($response))->toBe([
            ['Title', 'Views', 'Published at', 'Author'],
            ['Alpha', '2', '2026-01-02T03:04:05Z', 'Ada'],
            ['Beta', '1', '', 'Ada'],
        ]);
});

it('exports keys of relations that are not included and excludes hidden fields', function (): void {
    $post = post(['internal_note' => 'secret']);

    $rows = csvRows(get('/api/posts/export.csv'));

    $record = array_combine($rows[0], $rows[1]);

    expect($rows[0])->not->toContain('Internal note')
        ->and($record['Author'] ?? null)->toBe((string) $post->author_id);
});

it('neutralises spreadsheet formulas', function (): void {
    post(['title' => '=HYPERLINK("http://evil")', 'views' => 5]);
    post(['title' => '-10', 'views' => 6]);

    $rows = csvRows(get('/api/posts/export.csv?fields[posts]=title&sort=views'));

    expect($rows[1])->toBe(["'=HYPERLINK(\"http://evil\")"])
        ->and($rows[2])->toBe(['-10']);
});

it('limits the number of exported records', function (): void {
    config(['mosaic.export.max_records' => 2]);
    post();
    post();
    post();

    expect(csvRows(get('/api/posts/export.csv')))->toHaveCount(3);
});

it('requires the export ability when the policy defines it', function (): void {
    get('/api/comments/export.csv')->assertForbidden();
});

it('validates query parameters', function (): void {
    get('/api/posts/export.csv?sort=body', ['Accept' => 'application/json'])->assertStatus(400);
});

it('exports amounts in major units', function (): void {
    post(['title' => 'A', 'price' => 12_999]);
    post(['title' => 'B', 'price' => 5]);
    post(['title' => 'C', 'price' => -250]);
    post(['title' => 'D', 'price' => null]);

    expect(csvRows(get('/api/posts/export.csv?sort=title&fields[posts]=title,price')))->toBe([
        ['Title', 'Price'],
        ['A', '129.99'],
        ['B', '0.05'],
        ['C', '-2.50'],
        ['D', ''],
    ]);
});
