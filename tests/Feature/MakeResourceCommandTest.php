<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

afterEach(function (): void {
    File::deleteDirectory(app_path('Mosaic'));
});

it('generates a resource class for a model', function (): void {
    expect(Artisan::call('make:mosaic-resource', ['name' => 'Post']))->toBe(0);

    $contents = File::get(app_path('Mosaic/PostResource.php'));

    expect($contents)
        ->toContain('namespace App\Mosaic;')
        ->toContain('use App\Models\Post;')
        ->toContain('class PostResource extends Resource')
        ->toContain('public static string $model = Post::class;')
        ->toContain('Id::make(),');
});

it('accepts an explicit model class', function (): void {
    expect(Artisan::call('make:mosaic-resource', ['name' => 'AuthorResource', '--model' => 'Mosaic\\Tests\\Fixtures\\User']))->toBe(0);

    expect(File::get(app_path('Mosaic/AuthorResource.php')))
        ->toContain('use Mosaic\Tests\Fixtures\User;')
        ->toContain('public static string $model = User::class;');
});
