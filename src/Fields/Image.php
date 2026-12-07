<?php

namespace Mosaic\Fields;

use Illuminate\Database\Eloquent\Model;

final class Image extends FileField
{
    use Makeable;

    public function type(): string
    {
        return 'image';
    }

    protected function typeRules(Model $model): array
    {
        return ['image'];
    }
}
