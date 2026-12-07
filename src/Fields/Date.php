<?php

namespace Mosaic\Fields;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date as DateFactory;
use Mosaic\Exceptions\InvalidFilterValue;
use Mosaic\Query\FilterOperator;

final class Date extends Field
{
    use Makeable;

    public function type(): string
    {
        return 'date';
    }

    public function filterOperators(): array
    {
        return [FilterOperator::Eq, FilterOperator::Neq, FilterOperator::Gt, FilterOperator::Gte, FilterOperator::Lt, FilterOperator::Lte, FilterOperator::Null];
    }

    public function parseFilterValue(string $value): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidFilterValue(__('mosaic::messages.expected_date'));
        }

        return $value;
    }

    public function applyFilter(Builder $query, FilterOperator $operator, mixed $value): void
    {
        if ($operator === FilterOperator::Null || ! is_string($value)) {
            parent::applyFilter($query, $operator, $value);

            return;
        }

        $query->whereDate($this->qualifiedColumn($query), $operator->sqlOperator(), $value);
    }

    public function fill(Model $model, mixed $value): void
    {
        $model->setAttribute($this->attribute, is_string($value) ? DateFactory::parse($value)->startOfDay() : $value);
    }

    protected function serialize(mixed $value): mixed
    {
        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : $value;
    }

    protected function typeRules(Model $model): array
    {
        return ['date_format:Y-m-d'];
    }
}
