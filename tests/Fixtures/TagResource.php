<?php

namespace Mosaic\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Mosaic\Fields\Id;
use Mosaic\Fields\Text;
use Mosaic\Resource;

final class TagResource extends Resource
{
    public static string $model = Tag::class;

    public static bool $tenantScoped = false;

    public static string $title = 'name';

    public function fields(): array
    {
        return [
            Id::make(),
            Text::make('name')->required()->searchable()->sortable(),
        ];
    }

    public function query(Builder $query, Request $request): Builder
    {
        return $query->where('name', '!=', 'secret');
    }
}
