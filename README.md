# mosaickit/laravel

Declarative REST API, OpenAPI contract and admin panel for Laravel, generated from a single resource definition.

```sh
composer require mosaickit/laravel
```

```php
use Mosaic\Fields\{BelongsTo, DateTime, Enum, Id, Text};
use Mosaic\Resource;

class PostResource extends Resource
{
    public static string $model = Post::class;

    public function fields(): array
    {
        return [
            Id::make(),
            Text::make('title')->required()->max(200)->searchable()->sortable(),
            Enum::make('status', PostStatus::class)->filterable(),
            BelongsTo::make('author', UserResource::class)->filterable(),
            DateTime::make('published_at')->sortable()->filterable(),
        ];
    }
}
```

The resource gets CRUD endpoints with pagination, filters, sorting, search, includes, actions and CSV export, validation from the fields, authorization through Laravel Policies, a schema endpoint and an OpenAPI 3.1 document.

Requirements: PHP 8.5 and Laravel 13.

- Documentation: https://33dew.github.io/mosaic
- TypeScript client: [`@mosaickit/client`](https://www.npmjs.com/package/@mosaickit/client)
- React panel: [`@mosaickit/react`](https://www.npmjs.com/package/@mosaickit/react)

This repository is a read-only split of [33dew/mosaic](https://github.com/33dew/mosaic). Issues and pull requests go there.

## License

MIT
