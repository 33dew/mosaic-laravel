<?php

namespace Mosaic\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Mosaic\Fields\Boolean;
use Mosaic\Fields\Email;
use Mosaic\Fields\Id;
use Mosaic\Fields\Password;
use Mosaic\Fields\Text;
use Mosaic\Resource;

final class UserResource extends Resource
{
    public static string $model = User::class;

    public static bool $tenantScoped = false;

    public static string $title = 'name';

    public function fields(): array
    {
        return [
            Id::make(),
            Text::make('name')->required()->max(100)->searchable()->sortable(),
            Email::make('email')->required()->unique()->searchable()->canSee(fn (Request $request): bool => (bool) $request->user()?->getAttribute('is_admin')),
            Password::make('password')->required()->min(8),
            Boolean::make('is_admin')->readonly(fn (Request $request): bool => ! $request->user()?->getAttribute('is_admin')),
        ];
    }

    public function query(Builder $query, Request $request): Builder
    {
        return $query->where('email', 'not like', '%@banned.test');
    }
}
