<?php

namespace Mosaic\Tests\Fixtures;

use Mosaic\Fields\Id;
use Mosaic\Fields\MorphTo;
use Mosaic\Fields\Text;
use Mosaic\Resource;

final class ReactionResource extends Resource
{
    public static string $model = Reaction::class;

    public static bool $tenantScoped = false;

    public function fields(): array
    {
        return [
            Id::make(),
            MorphTo::make('reactable')->types([PostResource::class, CommentResource::class])->required(),
            Text::make('emoji')->required()->max(8)->sortable(),
        ];
    }
}
