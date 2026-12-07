<?php

namespace Mosaic\Fields;

use Illuminate\Database\Eloquent\Model;

final class File extends FileField
{
    use Makeable;

    public function type(): string
    {
        return 'file';
    }

    protected function typeRules(Model $model): array
    {
        return ['file'];
    }
}
