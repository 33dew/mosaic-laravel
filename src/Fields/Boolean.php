<?php

namespace Mosaic\Fields;

use Illuminate\Database\Eloquent\Model;
use Mosaic\Query\FilterOperator;

final class Boolean extends Field
{
    use Makeable;

    public function type(): string
    {
        return 'boolean';
    }

    public function filterOperators(): array
    {
        return [FilterOperator::Eq, FilterOperator::Null];
    }

    public function parseFilterValue(string $value): bool
    {
        return self::parseBoolean($value);
    }

    public function fill(Model $model, mixed $value): void
    {
        $model->setAttribute($this->attribute, $value === null ? null : filter_var($value, FILTER_VALIDATE_BOOLEAN));
    }

    protected function serialize(mixed $value): ?bool
    {
        return $value === null ? null : (bool) $value;
    }

    protected function typeRules(Model $model): array
    {
        return ['boolean'];
    }
}
