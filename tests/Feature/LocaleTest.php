<?php

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    actingAs(user());
    config()->set('mosaic.locales', ['en', 'pl']);
});

it('answers in the locale from the Accept-Language header', function (): void {
    getJson('/api/posts?sort=body', ['Accept-Language' => 'pl-PL,pl;q=0.9,en;q=0.5'])
        ->assertStatus(400)
        ->assertJsonPath('message', 'Parametry zapytania są nieprawidłowe.')
        ->assertJsonPath('errors.sort', ['Sortowanie po [body] jest niedozwolone. Dozwolone: id, title, views, price, publish_on, published_at.']);

    expect(app()->getLocale())->toBe('pl');
});

it('keeps the application locale for unsupported languages', function (): void {
    app()->setLocale('pl');

    getJson('/api/posts?sort=body', ['Accept-Language' => 'de-DE,fr;q=0.8'])
        ->assertStatus(400)
        ->assertJsonPath('message', 'Parametry zapytania są nieprawidłowe.');
});

it('picks the first supported language by quality', function (): void {
    getJson('/api/posts?sort=body', ['Accept-Language' => 'de;q=1.0, en-GB;q=0.5, pl;q=0.8'])
        ->assertStatus(400)
        ->assertJsonPath('message', 'Parametry zapytania są nieprawidłowe.');
});

it('ignores the Accept-Language header when no locales are configured', function (): void {
    config()->set('mosaic.locales', []);

    getJson('/api/posts?page[size]=0', ['Accept-Language' => 'pl'])
        ->assertStatus(400)
        ->assertJsonPath('errors', ['page.size' => ['The page size must be an integer between 1 and 100.']]);
});

it('translates schema labels with the application translations', function (): void {
    app('translator')->addLines([
        '*.Posts' => 'Wpisy',
        '*.Post' => 'Wpis',
        '*.Title' => 'Tytuł',
        '*.Published' => 'Opublikowany',
        '*.Total Views' => 'Wyświetlenia',
        '*.Archive posts' => 'Archiwizuj wpisy',
    ], 'pl', '*');

    $resource = schemaResource(getJson('/api/mosaic/schema', ['Accept-Language' => 'pl'])->assertOk(), 'posts');

    expect($resource['label'])->toBe('Wpisy')
        ->and($resource['singular_label'])->toBe('Wpis')
        ->and(schemaField($resource, 'title')['label'])->toBe('Tytuł')
        ->and(arrayAt($resource, 'metrics.0')['name'])->toBe('Wyświetlenia')
        ->and(array_column(arrayAt($resource, 'actions'), 'name'))->toContain('Archiwizuj wpisy')
        ->and(array_column(arrayAt(schemaField($resource, 'status'), 'options'), 'label'))->toContain('Opublikowany');
});

it('translates partition labels of enum groups', function (): void {
    app('translator')->addLines(['*.Published' => 'Opublikowany'], 'pl', '*');
    post(['status' => 'published']);

    getJson('/api/posts/metrics/posts-by-status', ['Accept-Language' => 'pl'])
        ->assertOk()
        ->assertJsonPath('data.items.0.label', 'Opublikowany');
});
