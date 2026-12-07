<?php

namespace Mosaic\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Mosaic\Fields\BelongsTo;
use Mosaic\Fields\Boolean;
use Mosaic\Fields\Id;
use Mosaic\Fields\MorphMany;
use Mosaic\Fields\Text;
use Mosaic\Resource;

final class CommentResource extends Resource
{
    public static string $model = Comment::class;

    public static string $title = 'body';

    public function fields(): array
    {
        return [
            Id::make(),
            BelongsTo::make('post', PostResource::class)->required()->filterable(),
            Text::make('body')->required()->searchable()->sortable(),
            Boolean::make('approved')->filterable(),
            MorphMany::make('reactions', ReactionResource::class),
        ];
    }

    public function scopeTenant(Builder $query, Model $tenant): void
    {
        $query->whereHas('post', fn (Builder $post): Builder => $post->where('team_id', $tenant->getKey()));
    }

    public function query(Builder $query, Request $request): Builder
    {
        return $query->where('approved', true);
    }
}
