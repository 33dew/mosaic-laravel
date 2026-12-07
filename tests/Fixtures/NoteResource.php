<?php

namespace Mosaic\Tests\Fixtures;

use Mosaic\Fields\Id;
use Mosaic\Fields\Text;
use Mosaic\Resource;

final class NoteResource extends Resource
{
    public static string $model = Note::class;

    public static bool $tenantScoped = false;

    public function fields(): array
    {
        return [
            Id::make(),
            Text::make('body')->required(),
        ];
    }
}
