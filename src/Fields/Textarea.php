<?php

namespace Mosaic\Fields;

use Illuminate\Database\Eloquent\Model;
use Mosaic\Query\FilterOperator;

final class Textarea extends Field
{
    use Makeable;

    public function type(): string
    {
        return 'textarea';
    }

    public function filterOperators(): array
    {
        return [...FilterOperator::equality(), FilterOperator::Like];
    }

    protected function typeRules(Model $model): array
    {
        return ['string'];
    }
}
